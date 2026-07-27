# Purpose: Verifies migrations against an isolated MySQL 8 instance on loopback.
# Boundaries:
# - Uses synthetic credentials/data and removes the temporary container on exit.

[CmdletBinding()]
param(
    [string]$DockerContext = "desktop-linux",
    [string]$Image = "mysql:8.0",
    [string]$PhpBinary = "C:\tools\php7433\php.exe"
)

$containerName = "dichiarodame-schema-$PID-$(Get-Random -Minimum 1000 -Maximum 9999)"
$password = "synthetic-local-test"
$projectRoot = Split-Path -Parent $PSScriptRoot
$started = $false
$previousDsn = $env:DDM_DB_DSN
$previousUser = $env:DDM_DB_USER
$previousPassword = $env:DDM_DB_PASSWORD

Push-Location $projectRoot
try {
    & docker --context $DockerContext run --rm -d --name $containerName `
        -e "MYSQL_ROOT_PASSWORD=$password" `
        -e "MYSQL_ROOT_HOST=%" `
        -e "MYSQL_DATABASE=dichiarodame" `
        -p "127.0.0.1::3306" $Image `
        --default-authentication-plugin=mysql_native_password | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Unable to start MySQL test container." }
    $started = $true

    $ready = $false
    foreach ($attempt in 1..45) {
        & docker --context $DockerContext exec -e "MYSQL_PWD=$password" `
            $containerName mysqladmin ping --host=127.0.0.1 --user=root `
            --silent 2>$null
        if ($LASTEXITCODE -eq 0) {
            $ready = $true
            break
        }
        Start-Sleep -Seconds 1
    }
    if (-not $ready) { throw "MySQL test container did not become ready." }

    $mapping = & docker --context $DockerContext port $containerName "3306/tcp"
    $hostPort = [int](($mapping -split ":")[-1])
    $env:DDM_DB_DSN = "mysql:host=127.0.0.1;port=$hostPort;dbname=dichiarodame;charset=utf8mb4"
    $env:DDM_DB_USER = "root"
    $env:DDM_DB_PASSWORD = $password

    $first = & $PhpBinary "scripts/migrate.php"
    if ($LASTEXITCODE -ne 0 -or $first -notcontains "Applied 2 public-reference migration(s).") {
        throw "Initial migration assertion failed."
    }
    $second = & $PhpBinary "scripts/migrate.php"
    if ($LASTEXITCODE -ne 0 -or $second -notcontains "Applied 0 public-reference migration(s).") {
        throw "Migration idempotency assertion failed."
    }

    $query = "SELECT CONCAT(TABLE_NAME,'|',ENGINE,'|',TABLE_COLLATION) " +
        "FROM information_schema.tables WHERE TABLE_SCHEMA='dichiarodame' " +
        "ORDER BY TABLE_NAME;"
    $schema = & docker --context $DockerContext exec -e "MYSQL_PWD=$password" `
        $containerName mysql --skip-column-names --user=root --execute $query
    $expected = @(
        "ddm_exchange_rates|MyISAM|utf8mb4_unicode_ci",
        "ddm_rule_releases|MyISAM|utf8mb4_unicode_ci",
        "ddm_schema_versions|MyISAM|utf8mb4_unicode_ci"
    )
    if (Compare-Object $expected $schema) {
        throw "MyISAM/utf8mb4 schema assertion failed."
    }
    $releaseQuery = "SELECT CONCAT(tax_year,'|',form_year,'|',rule_set_version,'|',status,'|',manifest_sha256) " +
        "FROM ddm_rule_releases ORDER BY tax_year, form_year, rule_set_version;"
    $release = & docker --context $DockerContext exec -e "MYSQL_PWD=$password" `
        $containerName mysql --skip-column-names --user=root `
        --database=dichiarodame --execute $releaseQuery
    $expectedRelease = "2025|2026|it-2025-pf2026.0.1.0|validated|" +
        "18996f57344d760d4c9288421075c78d705306ef0171f3b00e25e26324dc01a1"
    if ($release -ne $expectedRelease) {
        throw "Public rule-release seed assertion failed."
    }
    $repositoryResult = & $PhpBinary "scripts/test-reference-repository.php"
    if (
        $LASTEXITCODE -ne 0 -or
        $repositoryResult -notcontains "PDO public exchange-rate repository: PASS"
    ) {
        throw "Public PDO reference repository assertion failed."
    }
    Write-Output "MySQL 8 MyISAM schema integration: PASS"
}
finally {
    if ($started) {
        & docker --context $DockerContext stop $containerName | Out-Null
    }
    $env:DDM_DB_DSN = $previousDsn
    $env:DDM_DB_USER = $previousUser
    $env:DDM_DB_PASSWORD = $previousPassword
    Pop-Location
}
