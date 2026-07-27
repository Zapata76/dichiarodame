# Purpose: Verifies the real PHP 7.4 local API boundary over loopback HTTP.
# Boundaries:
# - Starts a temporary loopback listener and sends only repository-owned synthetic canonical data.

[CmdletBinding()]
param(
    [int]$Port = 18188,
    [string]$PhpBinary = "C:\tools\php7433\php.exe"
)

$ErrorActionPreference = "Stop"
$projectRoot = Split-Path -Parent $PSScriptRoot
$previousBind = $env:DDM_BIND_HOST
$previousDsn = $env:DDM_DB_DSN
$previousDbUser = $env:DDM_DB_USER
$previousDbPassword = $env:DDM_DB_PASSWORD
$env:DDM_BIND_HOST = "127.0.0.1"
$env:DDM_DB_DSN = $null
$env:DDM_DB_USER = $null
$env:DDM_DB_PASSWORD = $null
$arguments = @(
    "-d", "display_errors=Off",
    "-S", "127.0.0.1:$Port",
    "-t", "backend/public",
    "backend/public/index.php"
)
$server = Start-Process -FilePath $PhpBinary -ArgumentList $arguments `
    -WorkingDirectory $projectRoot -PassThru -WindowStyle Hidden

try {
    $health = $null
    foreach ($attempt in 1..20) {
        if ($server.HasExited) {
            throw "PHP local server exited before becoming ready."
        }
        try {
            $health = Invoke-WebRequest -Uri "http://127.0.0.1:$Port/api/v1/health" `
                -Headers @{ Origin = "http://127.0.0.1:4200" } `
                -SkipHttpErrorCheck -NoProxy
        }
        catch {
            $health = $null
        }
        if ($health.StatusCode -eq 200) { break }
        Start-Sleep -Milliseconds 250
    }
    if ($null -eq $health -or $health.StatusCode -ne 200) {
        throw "Health endpoint did not become ready."
    }
    $runtime = Invoke-WebRequest -Uri "http://127.0.0.1:$Port/api/v1/runtime" `
        -SkipHttpErrorCheck -NoProxy
    $badOrigin = Invoke-WebRequest -Uri "http://127.0.0.1:$Port/api/v1/health" `
        -Headers @{ Origin = "https://example.invalid" } `
        -SkipHttpErrorCheck -NoProxy
    $badHost = Invoke-WebRequest -Uri "http://127.0.0.1:$Port/api/v1/health" `
        -Headers @{ Host = "rebinding.invalid" } `
        -SkipHttpErrorCheck -NoProxy

    if ($runtime.StatusCode -ne 200 -or $badOrigin.StatusCode -ne 403) {
        throw "Runtime or Origin boundary assertion failed."
    }
    if ($badHost.StatusCode -ne 403) {
        throw "Host boundary assertion failed."
    }
    if ($health.Headers["Set-Cookie"] -or $health.Headers["Access-Control-Allow-Origin"]) {
        throw "Cookie or permissive CORS header detected."
    }
    if ($health.Headers["Cache-Control"] -notcontains "no-store, private") {
        throw "No-store response header missing."
    }
    $canonicalBody = @{
        schemaVersion = "1.0.0"
        events = @()
        openingLots = @()
        adjustments = @()
        openingQuantities = @()
        closingQuantities = @()
        openingCash = @()
        closingCash = @()
        tolerances = @{ quantity = "0"; cash = "0.01" }
        lotStrategy = @{
            strategyId = "synthetic.explicit-order"
            version = "1.0.0"
            order = "oldest_first"
            costScale = "8"
            rounding = "half_up"
        }
    } | ConvertTo-Json -Depth 8 -Compress
    $fiscalHeaders = @{
        Origin = "http://127.0.0.1:4200"
        "X-Dichiaro-Request" = "local-browser"
    }
    foreach ($path in @(
        "/api/v1/workspace/validate",
        "/api/v1/reconciliation/run",
        "/api/v1/lots/build"
    )) {
        $response = Invoke-WebRequest -Uri "http://127.0.0.1:$Port$path" `
            -Method Post -ContentType "application/json" -Headers $fiscalHeaders `
            -Body $canonicalBody -SkipHttpErrorCheck -NoProxy
        if ($response.StatusCode -ne 200) {
            throw "Stateless endpoint failed: $path"
        }
        if ($response.Headers["Set-Cookie"]) {
            throw "Stateless endpoint set a cookie: $path"
        }
        if ($response.Headers["Cache-Control"] -notcontains "no-store, private") {
            throw "Stateless endpoint omitted no-store: $path"
        }
        $payload = $response.Content | ConvertFrom-Json
        if ($payload.status -ne "complete") {
            throw "Unexpected synthetic stateless outcome: $path"
        }
    }
    $catalogResponse = Invoke-WebRequest `
        -Uri "http://127.0.0.1:$Port/api/v1/reference/rule-sets" `
        -Headers @{ Origin = "http://127.0.0.1:4200" } `
        -SkipHttpErrorCheck -NoProxy
    $catalog = $catalogResponse.Content | ConvertFrom-Json
    if (
        $catalogResponse.StatusCode -ne 200 -or
        $catalog.ruleSets.Count -ne 4 -or
        $catalog.ruleSets[0].version -ne "it-2025-pf2026.0.1.0" -or
        $catalog.ruleSets[1].version -ne "it-2025-pf2026.0.2.0" -or
        $catalog.ruleSets[2].version -ne "it-2025-pf2026.0.3.0" -or
        $catalog.ruleSets[3].version -ne "it-2025-pf2026.0.4.0" -or
        $catalog.futureRuleSets -ne "unavailable_until_official_sources"
    ) {
        throw "Governed rule-set catalog assertion failed."
    }
    $rateBody = @{
        schemaVersion = "1.0.0"
        taxYear = "2025"
        formYear = "2026"
        ruleSetVersion = "it-2025-pf2026.0.1.0"
        requests = @(@{
            requestId = "rate.synthetic.http"
            date = "2025-01-04"
            baseCurrency = "EUR"
            quoteCurrency = "USD"
            manualAdjustment = $null
        })
    } | ConvertTo-Json -Depth 8 -Compress
    $rateResponse = Invoke-WebRequest `
        -Uri "http://127.0.0.1:$Port/api/v1/reference/exchange-rates/resolve" `
        -Method Post -ContentType "application/json" -Headers $fiscalHeaders `
        -Body $rateBody -SkipHttpErrorCheck -NoProxy
    $rate = $rateResponse.Content | ConvertFrom-Json
    if (
        $rateResponse.StatusCode -ne 200 -or
        $rate.status -ne "complete" -or
        $rate.results[0].snapshot.effectiveDate -ne "2025-01-03" -or
        -not $rate.results[0].snapshot.fallbackApplied -or
        $rateResponse.Headers["Set-Cookie"]
    ) {
        throw "Stateless governed exchange-rate endpoint assertion failed."
    }
    $rtBody = @{
        schemaVersion = "1.0.0"
        taxYear = "2025"
        formYear = "2026"
        ruleSetVersion = "it-2025-pf2026.0.2.0"
        scenario = @{
            schemaVersion = "1.0.0"
            scenarioId = "scenario.rt.standard"
            kind = "rt_ordinary_equity"
            label = "Synthetic empty HTTP scenario"
            options = @{
                costMethod = "newest_first"
                proceedsDate = "trade_date"
                costDate = "acquisition_date"
            }
            selected = $true
        }
        events = @()
        openingLots = @()
        adjustments = @()
        instruments = @()
        exchangeRates = @()
        instrumentClassifications = @()
        priorLosses = @()
        realizedComparisons = @()
    } | ConvertTo-Json -Depth 8 -Compress
    $rtResponse = Invoke-WebRequest `
        -Uri "http://127.0.0.1:$Port/api/v1/tax/rt/calculate" `
        -Method Post -ContentType "application/json" -Headers $fiscalHeaders `
        -Body $rtBody -SkipHttpErrorCheck -NoProxy
    $rt = $rtResponse.Content | ConvertFrom-Json
    if (
        $rtResponse.StatusCode -ne 200 -or
        $rt.status -ne "complete" -or
        $rt.ruleSetVersion -ne "it-2025-pf2026.0.2.0" -or
        $rt.formMapping.mappingVersion -ne "redditi-pf-2026.rt.1.0.0" -or
        $rtResponse.Headers["Set-Cookie"]
    ) {
        throw "Stateless governed Quadro RT endpoint assertion failed."
    }
    $rmBody = @{
        schemaVersion = "1.0.0"
        taxYear = "2025"
        formYear = "2026"
        ruleSetVersion = "it-2025-pf2026.0.3.0"
        scenario = @{
            schemaVersion = "1.0.0"
            scenarioId = "scenario.rm.standard"
            kind = "rm_foreign_capital_income"
            label = "Synthetic empty HTTP scenario"
            options = @{
                temporalCriterion = "payment_date"
                taxableBase = "gross_foreign_withholding"
                aggregation = "type_and_state"
                foreignTaxCredit = "out_of_scope"
            }
            selected = $true
        }
        events = @()
        exchangeRates = @()
        incomeClassifications = @()
        withholdingLinks = @()
        controlReports = @()
    } | ConvertTo-Json -Depth 8 -Compress
    $rmResponse = Invoke-WebRequest `
        -Uri "http://127.0.0.1:$Port/api/v1/tax/rm/calculate" `
        -Method Post -ContentType "application/json" -Headers $fiscalHeaders `
        -Body $rmBody -SkipHttpErrorCheck -NoProxy
    $rm = $rmResponse.Content | ConvertFrom-Json
    if (
        $rmResponse.StatusCode -ne 200 -or
        $rm.status -ne "complete" -or
        $rm.ruleSetVersion -ne "it-2025-pf2026.0.3.0" -or
        $rm.formMapping.mappingVersion -ne "redditi-pf-2026.rm.1.0.0" -or
        $rmResponse.Headers["Set-Cookie"]
    ) {
        throw "Stateless governed Quadro RM endpoint assertion failed."
    }
    $rwBody = @{
        schemaVersion = "1.0.0"
        taxYear = "2025"
        formYear = "2026"
        ruleSetVersion = "it-2025-pf2026.0.4.0"
        holdingPeriods = @(@{
            holdingId = "holding.synthetic.http"
            relationshipId = "relationship.synthetic.http"
            intermediaryGroupId = "intermediary.synthetic.http"
            assetId = "asset.synthetic.http"
            category = "listed_equity"
            stateCode = "069"
            ownershipPercent = "100"
            valueCriterion = "market_value"
            periodStart = "2025-01-01"
            periodEnd = "2025-12-31"
            initialValue = @{ amount = "1000"; currency = "EUR" }
            finalValue = @{ amount = "1200"; currency = "EUR" }
            averageValue = $null
            maximumValue = $null
            preferentialJurisdiction = $false
            sourceDocumentHash = "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"
            sourceLocator = "synthetic:http:holding"
        })
        relationshipValuations = @()
        scenarioSelection = @{
            scenarioId = "scenario.rw.analytical"
            confirmed = $true
            rationale = "Synthetic explicit HTTP scenario confirmation."
            sourceDocumentHash = "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb"
            sourceLocator = "synthetic:http:selection"
        }
    } | ConvertTo-Json -Depth 8 -Compress
    $rwResponse = Invoke-WebRequest `
        -Uri "http://127.0.0.1:$Port/api/v1/tax/rw/calculate" `
        -Method Post -ContentType "application/json" -Headers $fiscalHeaders `
        -Body $rwBody -SkipHttpErrorCheck -NoProxy
    $rw = $rwResponse.Content | ConvertFrom-Json
    if (
        $rwResponse.StatusCode -ne 200 -or
        $rw.status -ne "complete" -or
        $rw.ruleSetVersion -ne "it-2025-pf2026.0.4.0" -or
        $rw.formMapping.mappingVersion -ne "redditi-pf-2026.rw.1.0.0" -or
        $rw.formMapping.scenarioId -ne "scenario.rw.analytical" -or
        $rwResponse.Headers["Set-Cookie"]
    ) {
        throw "Stateless governed Quadro RW endpoint assertion failed."
    }
    Write-Output "Local API HTTP integration: PASS"
}
finally {
    Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue
    $env:DDM_BIND_HOST = $previousBind
    $env:DDM_DB_DSN = $previousDsn
    $env:DDM_DB_USER = $previousDbUser
    $env:DDM_DB_PASSWORD = $previousDbPassword
}
