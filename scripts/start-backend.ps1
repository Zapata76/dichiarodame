# Purpose: Starts the frameworkless PHP API on an explicit loopback address.
# Boundaries:
# - Rejects public binds and does not start MySQL or persist application data.

[CmdletBinding()]
param(
    [string]$HostAddress = "127.0.0.1",
    [int]$Port = 8188,
    [string]$PhpBinary = "C:\tools\php7433\php.exe"
)

$allowedHosts = @("127.0.0.1", "localhost", "::1", "[::1]")
if ($HostAddress -notin $allowedHosts) {
    throw "Community Local can bind only to loopback."
}
if ($Port -lt 1 -or $Port -gt 65535) {
    throw "Port must be between 1 and 65535."
}
if (-not (Test-Path -LiteralPath $PhpBinary)) {
    throw "PHP 7.4.33 binary not found: $PhpBinary"
}

$projectRoot = Split-Path -Parent $PSScriptRoot
$env:DDM_BIND_HOST = $HostAddress
& $PhpBinary -d display_errors=Off -d log_errors=On `
    -d xdebug.mode=off -d xdebug.start_with_request=no `
    -S "${HostAddress}:${Port}" `
    -t "$projectRoot\backend\public" "$projectRoot\backend\public\index.php"
