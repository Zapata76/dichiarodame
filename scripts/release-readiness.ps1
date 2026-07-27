# Purpose: Executes the reproducible local quality gate with the PHP 7.4.33 floor.
# Boundaries:
# - Does not start public listeners, use real fixtures, or mutate user-owned data.

[CmdletBinding()]
param(
    [string]$PhpBinary = "C:\tools\php7433\php.exe",
    [string]$ComposerPhar = "C:\tools\php7433\composer.phar"
)

$ErrorActionPreference = "Stop"
$projectRoot = Split-Path -Parent $PSScriptRoot

if (-not (Test-Path -LiteralPath $PhpBinary)) {
    throw "PHP 7.4.33 binary not found: $PhpBinary"
}
if (-not (Test-Path -LiteralPath $ComposerPhar)) {
    throw "Composer PHAR not found: $ComposerPhar"
}

Push-Location $projectRoot
try {
    & $PhpBinary $ComposerPhar validate --strict
    if ($LASTEXITCODE -ne 0) { throw "composer validate failed" }
    & $PhpBinary "vendor/bin/phpcs" "--standard=$projectRoot\phpcs.xml"
    if ($LASTEXITCODE -ne 0) { throw "phpcs failed" }
    & $PhpBinary "vendor/bin/phpstan" analyse `
        "--configuration=$projectRoot\phpstan.neon" `
        "--memory-limit=512M"
    if ($LASTEXITCODE -ne 0) { throw "phpstan failed" }
    & $PhpBinary "vendor/bin/phpunit" "--configuration=$projectRoot\phpunit.xml"
    if ($LASTEXITCODE -ne 0) { throw "phpunit failed" }
    & npm run lint
    if ($LASTEXITCODE -ne 0) { throw "frontend lint failed" }
    & npm run test
    if ($LASTEXITCODE -ne 0) { throw "frontend tests failed" }
    & npm run benchmark:intake
    if ($LASTEXITCODE -ne 0) { throw "frontend intake benchmark failed" }
    & npm run build
    if ($LASTEXITCODE -ne 0) { throw "frontend build failed" }
    & npm run contracts:check
    if ($LASTEXITCODE -ne 0) { throw "shared JSON contract check failed" }
    & npm run e2e
    if ($LASTEXITCODE -ne 0) { throw "frontend e2e failed" }
    & npm run i18n:check
    if ($LASTEXITCODE -ne 0) { throw "i18n check failed" }
    & npm run accessibility:check
    if ($LASTEXITCODE -ne 0) { throw "accessibility check failed" }
    & npm run security:runtime
    if ($LASTEXITCODE -ne 0) { throw "runtime security check failed" }
    & npm run security:corpus
    if ($LASTEXITCODE -ne 0) { throw "malicious corpus check failed" }
    & npm run privacy:browser-storage
    if ($LASTEXITCODE -ne 0) { throw "browser storage check failed" }
    & npm run privacy:network
    if ($LASTEXITCODE -ne 0) { throw "network privacy check failed" }
    & npm run privacy:cookies
    if ($LASTEXITCODE -ne 0) { throw "cookie privacy check failed" }
    & "$PSScriptRoot\test-local-api.ps1" -PhpBinary $PhpBinary
    if ($LASTEXITCODE -ne 0) { throw "local API integration failed" }
    & $PhpBinary "scripts/quality.php" all
    if ($LASTEXITCODE -ne 0) { throw "repository quality checks failed" }
    & $PhpBinary "scripts/build_sbom.php"
    if ($LASTEXITCODE -ne 0) { throw "SBOM generation failed" }
    & $PhpBinary "scripts/build_checksums.php"
    if ($LASTEXITCODE -ne 0) { throw "checksum generation failed" }
    & $PhpBinary "scripts/verify_release_artifacts.php"
    if ($LASTEXITCODE -ne 0) { throw "release artifact verification failed" }
    Write-Output "Release readiness: PASS"
}
finally {
    Pop-Location
}
