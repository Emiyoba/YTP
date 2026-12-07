<#
.SYNOPSIS
  Runs the Playwright end-to-end suite against the disposable database
  ytp_e2e, never against the development database ytp (checkpoint 4.3 P8;
  D-081 item 12, D-082).
.DESCRIPTION
  1. Creates the database ytp_e2e if it does not exist (creation only; this
     script never drops, resets or wipes any database).
  2. Recreates api, queue and scheduler with infrastructure/docker/compose.e2e.yml
     so they use ytp_e2e, restarts nginx, and confirms the connected database.
  3. Applies migrations and the insert-only reference seeders to ytp_e2e.
  4. Restarts the web dev server so the current code is served, then runs
     `npm run e2e` in apps/web.
  5. Always switches api, queue and scheduler back to the normal configuration
     and confirms the connected database is ytp again.
  The web container is unchanged; it reaches the API through nginx.
.EXAMPLE
  powershell -NoProfile -ExecutionPolicy Bypass -File infrastructure\scripts\run-e2e-isolated.ps1
#>
param([string]$Grep)
$ErrorActionPreference = 'Stop'
$root = Join-Path $PSScriptRoot '..\..' | Resolve-Path
$override = 'infrastructure/docker/compose.e2e.yml'
$e2eDb = 'ytp_e2e'

# SQL and PHP go to the containers on standard input: Windows PowerShell 5.1
# strips embedded double quotes from native command arguments.
function Invoke-Psql([string]$database, [string]$sql) {
    $sql | docker compose exec -T postgres sh -c "psql -U `$POSTGRES_USER -d $database -At -v ON_ERROR_STOP=1"
    if ($LASTEXITCODE -ne 0) { throw "psql failed on $database" }
}

function Get-ConnectedDatabase {
    $out = "echo 'db='.DB::connection()->getDatabaseName().PHP_EOL;" | docker compose exec -T api php artisan tinker 2>&1 | Out-String
    if ($out -match 'db=([a-z0-9_]+)') { return $Matches[1] }
    throw "Could not read the connected database: $out"
}

function Wait-Healthy([string[]]$names) {
    $deadline = (Get-Date).AddMinutes(6)
    while ((Get-Date) -lt $deadline) {
        $lines = docker compose ps --format '{{.Service}}|{{.Health}}'
        $pending = $names | Where-Object { -not ($lines -contains "$_|healthy") }
        if (-not $pending) { return }
        Start-Sleep -Seconds 5
    }
    throw "Services not healthy in time: $($pending -join ', ')"
}

function Use-Configuration([bool]$isolated) {
    if ($isolated) { docker compose -f docker-compose.yml -f $override up -d api queue scheduler }
    else { docker compose up -d api queue scheduler }
    if ($LASTEXITCODE -ne 0) { throw 'docker compose up failed' }
    Wait-Healthy @('api', 'queue', 'scheduler')
    # nginx resolves the api container once; restart it after the container is recreated.
    docker compose restart nginx | Out-Null
    Wait-Healthy @('nginx', 'web')
}

Push-Location $root
$switched = $false
$failed = $false
try {
    Write-Host "==> Database $e2eDb"
    $exists = (Invoke-Psql 'postgres' "select count(*) from pg_database where datname = '$e2eDb';" | Out-String).Trim()
    if ($exists -eq '0') {
        Invoke-Psql 'postgres' "create database $e2eDb;" | Out-Null
        Write-Host "    created"
    } elseif ($exists -eq '1') { Write-Host "    exists" }
    else { throw "Could not check whether $e2eDb exists: $exists" }

    Write-Host "==> Switching api, queue and scheduler to $e2eDb"
    $switched = $true
    Use-Configuration $true
    $db = Get-ConnectedDatabase
    if ($db -ne $e2eDb) { throw "The API is connected to '$db', expected '$e2eDb'. Stopping before any test runs." }
    Write-Host "    connected database: $db"

    # The dev server does not always pick up changed or new files; restart it so
    # the browser tests exercise the current code (it holds no data).
    Write-Host '==> Restarting the web dev server (current code)'
    docker compose restart web | Out-Null
    Wait-Healthy @('web')

    Write-Host "==> Migrations and reference data on $e2eDb"
    docker compose exec -T api php artisan migrate --force
    if ($LASTEXITCODE -ne 0) { throw 'Migrations failed' }
    docker compose exec -T api php artisan db:seed --force
    if ($LASTEXITCODE -ne 0) { throw 'Seeding failed' }
    # M4.6 (D-122): test credit packages with test prices (refused outside local and testing).
    docker compose exec -T api php artisan ytp:credit-packages-test
    if ($LASTEXITCODE -ne 0) { throw 'Test credit packages failed' }

    Write-Host '==> End-to-end tests (Playwright)'
    Push-Location (Join-Path $root 'apps\web')
    try {
        $env:E2E_EXPECT_DATABASE = $e2eDb
        if ($Grep) { npx playwright test --grep $Grep } else { npm run e2e }
        if ($LASTEXITCODE -ne 0) { throw 'End-to-end tests failed' }
    }
    finally {
        Remove-Item Env:\E2E_EXPECT_DATABASE -ErrorAction SilentlyContinue
        Pop-Location
    }
    Write-Host 'End-to-end tests passed.' -ForegroundColor Green
}
catch {
    $failed = $true
    Write-Host "FAILED: $_" -ForegroundColor Red
}
finally {
    if ($switched) {
        Write-Host '==> Switching api, queue and scheduler back to the development configuration'
        Use-Configuration $false
        $db = Get-ConnectedDatabase
        Write-Host "    connected database: $db"
        if ($db -eq $e2eDb) { Write-Host 'WARNING: the API is still connected to the E2E database.' -ForegroundColor Red }
    }
    Pop-Location
}
if ($failed) { exit 1 }
