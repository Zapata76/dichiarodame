# Purpose: Proves a clean local clone installs, passes the full gate, and starts both loopback runtimes.
# Boundaries:
# - Uses only a verified temporary clone and stops/removes only processes and paths it creates.

[CmdletBinding()]
param(
    [string]$PhpBinary = "C:\tools\php7433\php.exe",
    [string]$ComposerPhar = "C:\tools\php7433\composer.phar"
)

$ErrorActionPreference = "Stop"

function Wait-LocalUrl {
    param(
        [string]$Url,
        [int]$Attempts,
        [System.Diagnostics.Process]$Process
    )
    foreach ($attempt in 1..$Attempts) {
        if ($null -ne $Process -and $Process.HasExited) {
            throw "Process exited with code $($Process.ExitCode) while waiting for: $Url"
        }
        try {
            return Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec 2
        }
        catch {
            Start-Sleep -Seconds 1
        }
    }
    throw "Timed out waiting for local URL: $Url"
}

$projectRoot = (Resolve-Path (Split-Path -Parent $PSScriptRoot)).Path
$status = & git -C $projectRoot status --porcelain
if ($LASTEXITCODE -ne 0 -or $status) {
    throw "Clean-clone verification requires a committed clean source tree."
}
if (-not (Test-Path -LiteralPath $PhpBinary) -or -not (Test-Path -LiteralPath $ComposerPhar)) {
    throw "Pinned PHP/Composer toolchain is unavailable."
}

$temporaryRoot = [System.IO.Path]::GetFullPath([System.IO.Path]::GetTempPath())
$clonePath = Join-Path $temporaryRoot "dichiarodame-clean-$PID-$(Get-Random -Minimum 1000 -Maximum 9999)"
$clonePath = [System.IO.Path]::GetFullPath($clonePath)
if (-not $clonePath.StartsWith($temporaryRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
    throw "Resolved clone path is outside the system temporary directory."
}
$apiPort = Get-Random -Minimum 18100 -Maximum 18900
$uiPort = Get-Random -Minimum 14100 -Maximum 14900
$backendProcess = $null
$frontendProcess = $null
$backendOutput = Join-Path $clonePath "backend-start.stdout.log"
$backendError = Join-Path $clonePath "backend-start.stderr.log"
$frontendOutput = Join-Path $clonePath "frontend-start.stdout.log"
$frontendError = Join-Path $clonePath "frontend-start.stderr.log"

try {
    & git clone --quiet --local --no-hardlinks $projectRoot $clonePath
    if ($LASTEXITCODE -ne 0) { throw "Local clean clone failed." }
    Push-Location $clonePath
    try {
        & npm ci --no-audit --no-fund
        if ($LASTEXITCODE -ne 0) { throw "npm ci failed in clean clone." }
        & $PhpBinary $ComposerPhar install --no-interaction --prefer-dist
        if ($LASTEXITCODE -ne 0) { throw "composer install failed in clean clone." }
        & "$clonePath\scripts\release-readiness.ps1" `
            -PhpBinary $PhpBinary `
            -ComposerPhar $ComposerPhar
        if ($LASTEXITCODE -ne 0) { throw "full release gate failed in clean clone." }
        $nodeBinary = (Get-Command node.exe -ErrorAction Stop).Source
        $angularCli = Join-Path $clonePath "node_modules\@angular\cli\bin\ng.js"
        if (-not (Test-Path -LiteralPath $angularCli)) {
            throw "Installed Angular CLI entry point is unavailable."
        }

        $backendProcess = Start-Process -FilePath $PhpBinary -ArgumentList @(
            "-d", "display_errors=Off",
            "-d", "log_errors=On",
            "-d", "xdebug.mode=off",
            "-d", "xdebug.start_with_request=no",
            "-S", "127.0.0.1:$apiPort",
            "-t", "$clonePath\backend\public",
            "$clonePath\backend\public\index.php"
        ) -WorkingDirectory $clonePath -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput $backendOutput `
            -RedirectStandardError $backendError
        $frontendProcess = Start-Process -FilePath $nodeBinary -ArgumentList @(
            $angularCli,
            "serve",
            "--host", "127.0.0.1",
            "--proxy-config", "$clonePath\frontend\proxy.conf.json",
            "--port", "$uiPort"
        ) -WorkingDirectory "$clonePath\frontend" -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput $frontendOutput `
            -RedirectStandardError $frontendError

        $api = Wait-LocalUrl "http://127.0.0.1:$apiPort/api/v1/health" 60 $backendProcess
        $ui = Wait-LocalUrl "http://127.0.0.1:$uiPort/" 90 $frontendProcess
        if ($api.Content -notmatch '"status":"ok"') {
            throw "Clean-clone API health response is invalid."
        }
        if ($ui.Content -notmatch "<ddm-root" -or $ui.Content -notmatch "Content-Security-Policy") {
            throw "Clean-clone Angular shell response is invalid."
        }
        Write-Output "Clean clone install/full-gate/start: PASS"
    }
    catch {
        foreach ($logPath in @($backendOutput, $backendError, $frontendOutput, $frontendError)) {
            if (Test-Path -LiteralPath $logPath) {
                Write-Output "Log tail: $([System.IO.Path]::GetFileName($logPath))"
                Get-Content -LiteralPath $logPath -Tail 80
            }
        }
        throw
    }
    finally {
        Pop-Location
    }
}
finally {
    foreach ($process in @($frontendProcess, $backendProcess)) {
        if ($null -ne $process -and -not $process.HasExited) {
            Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue
        }
    }
    if (Test-Path -LiteralPath $clonePath) {
        $resolvedClone = [System.IO.Path]::GetFullPath($clonePath)
        if (
            $resolvedClone.StartsWith($temporaryRoot, [System.StringComparison]::OrdinalIgnoreCase) -and
            $resolvedClone -ne $temporaryRoot
        ) {
            Remove-Item -LiteralPath $resolvedClone -Recurse -Force
        }
    }
}
