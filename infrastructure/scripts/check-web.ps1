<#
.SYNOPSIS
  Runs lint, type-check, tests and production build for apps/web.
  Windows equivalent of `make web-check`.
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File infrastructure\scripts\check-web.ps1
#>
$ErrorActionPreference = 'Stop'
$webDir = Join-Path $PSScriptRoot '..\..\apps\web' | Resolve-Path

Push-Location $webDir
try {
    if (-not (Test-Path 'node_modules')) {
        Write-Host '==> npm ci'
        npm ci
        if ($LASTEXITCODE -ne 0) { throw 'npm ci failed' }
    }
    foreach ($step in 'lint', 'typecheck', 'test', 'build') {
        Write-Host "==> npm run $step"
        npm run $step
        if ($LASTEXITCODE -ne 0) { throw "npm run $step failed" }
    }
    Write-Host 'All web checks passed.' -ForegroundColor Green
}
finally {
    Pop-Location
}
