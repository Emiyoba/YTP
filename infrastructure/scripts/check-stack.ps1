<#
.SYNOPSIS
  Verifies the local Docker stack: service health, API health endpoint,
  web -> API connection, API test suite (incl. integration) and Pint style.
  Windows equivalent of `make check`.
.DESCRIPTION
  Assumes the stack is running (`docker compose up -d --build`).
  Read-only apart from the API test suite (ytp_test database only) and, with
  -E2E, the end-to-end suite (creates and then deletes @e2e.ytp.test accounts).
.PARAMETER E2E
  Also run the Playwright end-to-end suite (apps/web: npm run e2e).
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File infrastructure\scripts\check-stack.ps1
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File infrastructure\scripts\check-stack.ps1 -E2E
#>
param([switch]$E2E)
$ErrorActionPreference = 'Stop'
$root = Join-Path $PSScriptRoot '..\..' | Resolve-Path
Push-Location $root
try {
    Write-Host '==> Service health'
    $services = docker compose ps --format '{{.Service}}|{{.Health}}'
    if ($LASTEXITCODE -ne 0) { throw 'docker compose ps failed (is Docker Desktop running?)' }
    $expected = 'postgres', 'redis', 'minio', 'mailpit', 'api', 'nginx', 'queue', 'scheduler', 'web'
    foreach ($name in $expected) {
        $line = $services | Where-Object { $_ -like "$name|*" }
        if (-not $line) { throw "Service '$name' is not running" }
        $health = ($line -split '\|')[1]
        if ($health -ne 'healthy') { throw "Service '$name' is '$health', expected 'healthy'" }
        Write-Host "    $name healthy"
    }

    Write-Host '==> Scheduler (checkpoint 4.3)'
    $schedule = docker compose exec -T api php artisan schedule:list 2>&1 | Out-String
    if ($schedule -notmatch 'ytp:release-overdue-identity-notices') { throw 'The identity-notice release task is not scheduled' }
    Write-Host '    ytp:release-overdue-identity-notices scheduled (every five minutes)'

    Write-Host '==> GET http://localhost:8000/api/v1/health'
    $health = Invoke-RestMethod -Uri 'http://localhost:8000/api/v1/health' -TimeoutSec 15
    if ($health.status -ne 'ok') { throw "API health is '$($health.status)'" }
    $health.checks.PSObject.Properties | ForEach-Object { Write-Host "    $($_.Name): $($_.Value.status)" }

    Write-Host '==> GET http://localhost:3000/status (web -> API)'
    $page = Invoke-WebRequest -Uri 'http://localhost:3000/status' -UseBasicParsing -TimeoutSec 60
    if ($page.Content -notmatch 'Operational') { throw 'Status page does not report the API as operational' }
    Write-Host '    Operational'

    Write-Host '==> API tests (Unit, Feature, Integration)'
    docker compose exec -T api php artisan test
    if ($LASTEXITCODE -ne 0) { throw 'API tests failed' }

    Write-Host '==> API code style (Pint)'
    docker compose exec -T api ./vendor/bin/pint --test
    if ($LASTEXITCODE -ne 0) { throw 'Pint reported style issues' }

    if ($E2E) {
        Write-Host '==> End-to-end tests (Playwright)'
        Push-Location (Join-Path $root 'apps\web')
        try {
            npm run e2e
            if ($LASTEXITCODE -ne 0) { throw 'End-to-end tests failed' }
        }
        finally { Pop-Location }
    }

    Write-Host 'All stack checks passed.' -ForegroundColor Green
}
finally {
    Pop-Location
}
