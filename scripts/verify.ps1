<#
  scripts/verify.ps1 - gerbang mekanis KONTER OS.
  Kontrak: AGENTS.md -4 - docs/07_REVIEW/04-ops-critique.md -5.6.
  Keluaran: setiap langkah mencetak PASS / SKIP / FAIL beserta perintah aslinya.
  Exit code 0 = tidak ada FAIL. Exit code 1 = ada minimal satu FAIL.
  Langkah yang tidak bisa dijalankan karena tool/dependency belum ada dicetak SKIP
  dengan alasan - BUKAN PASS, dan tidak mengarang hasil.

  Pemakaian:
    powershell -ExecutionPolicy Bypass -File scripts\verify.ps1
    powershell -ExecutionPolicy Bypass -File scripts\verify.ps1 -SkipDb
#>
[CmdletBinding()]
param(
    [switch]$SkipDb
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Continue'

$script:RepoRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $script:RepoRoot

$script:PassCount = 0
$script:SkipCount = 0
$script:FailCount = 0
$script:Failures = New-Object System.Collections.Generic.List[string]

function Write-Result {
    param(
        [Parameter(Mandatory)][ValidateSet('PASS', 'SKIP', 'FAIL')][string]$Status,
        [Parameter(Mandatory)][string]$Name,
        [string]$Command = '',
        [string]$Detail = ''
    )
    Write-Host ("[{0}] {1}" -f $Status, $Name)
    if ($Command) { Write-Host ("        perintah: {0}" -f $Command) }
    if ($Detail) { Write-Host ("        catatan : {0}" -f $Detail) }
    switch ($Status) {
        'PASS' { $script:PassCount++ }
        'SKIP' { $script:SkipCount++ }
        'FAIL' { $script:FailCount++; $script:Failures.Add($Name) }
    }
}

function Invoke-Native {
    param(
        [Parameter(Mandatory)][string]$File,
        [string[]]$Arguments = @(),
        [string]$WorkDir = ''
    )
    $previous = Get-Location
    if ($WorkDir) { Set-Location -LiteralPath $WorkDir }
    try {
        $output = & $File @Arguments 2>&1
        $code = $LASTEXITCODE
        if ($null -eq $code) { $code = if ($?) { 0 } else { 1 } }
    }
    catch {
        $output = $_.Exception.Message
        $code = 1
    }
    finally {
        Set-Location -LiteralPath $previous
    }
    return [pscustomobject]@{ ExitCode = [int]$code; Output = ($output | Out-String).Trim() }
}

function Get-EnvFileMap {
    param([string]$Path)
    $map = [ordered]@{}
    if (-not (Test-Path -LiteralPath $Path)) { return $map }
    foreach ($line in (Get-Content -LiteralPath $Path)) {
        if ($line -match '^\s*#' -or $line -match '^\s*$') { continue }
        if ($line -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$') {
            $map[$Matches[1]] = $Matches[2].Trim()
        }
    }
    return $map
}

function Test-DockerReady {
    try {
        $out = & docker version --format '{{.Server.Version}}' 2>$null
        return ($LASTEXITCODE -eq 0 -and $out)
    }
    catch { return $false }
}

function Test-PortOpen {
    param([string]$ComputerName, [int]$Port, [int]$TimeoutMs = 1500)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect($ComputerName, $Port, $null, $null)
        if (-not $async.AsyncWaitHandle.WaitOne($TimeoutMs, $false)) { return $false }
        $client.EndConnect($async)
        return $true
    }
    catch { return $false }
    finally { $client.Close() }
}

Write-Host '=== KONTER OS - scripts/verify.ps1 ==='
Write-Host ("repo: {0}" -f $script:RepoRoot)
Write-Host ''

# ---------------------------------------------------------------------------
# LANGKAH 1 - berkas konfigurasi wajib ada
# ---------------------------------------------------------------------------
$requiredFiles = @(
    'infrastructure/docker-compose.yml',
    'infrastructure/.env.example',
    'infrastructure/postgres/init/01-roles.sql',
    '.github/workflows/ci.yml',
    'scripts/verify.ps1',
    'scripts/restore-drill.ps1',
    'docs/06_DEPLOYMENT/deployment-guide.md',
    'docs/06_DEPLOYMENT/backup-strategy.md'
)
$missing = @($requiredFiles | Where-Object { -not (Test-Path -LiteralPath $_) })
if ($missing.Count -eq 0) {
    Write-Result -Status PASS -Name 'Berkas konfigurasi wajib ada' -Command "Test-Path <$($requiredFiles.Count) berkas>"
}
else {
    Write-Result -Status FAIL -Name 'Berkas konfigurasi wajib ada' -Command "Test-Path <$($requiredFiles.Count) berkas>" -Detail ("hilang: " + ($missing -join ', '))
}

# ---------------------------------------------------------------------------
# LANGKAH 2 - validitas sintaks docker compose (client-side, tidak butuh daemon)
# ---------------------------------------------------------------------------
if (Get-Command docker -ErrorAction SilentlyContinue) {
    $composeArgs = @('compose', '-f', 'infrastructure/docker-compose.yml', '--env-file', 'infrastructure/.env.example', 'config', '--quiet')
    $compose = Invoke-Native -File 'docker' -Arguments $composeArgs
    if ($compose.ExitCode -eq 0) {
        Write-Result -Status PASS -Name 'docker compose config valid' -Command ("docker " + ($composeArgs -join ' '))
    }
    else {
        Write-Result -Status FAIL -Name 'docker compose config valid' -Command ("docker " + ($composeArgs -join ' ')) -Detail $compose.Output
    }
}
else {
    Write-Result -Status SKIP -Name 'docker compose config valid' -Detail 'perintah `docker` tidak ada di PATH'
}

# ---------------------------------------------------------------------------
# LANGKAH 3 - larangan port hardcode 3000 / 8080 / 5000 pada kode aplikasi
#
# Deteksi memakai KONTEKS port, bukan angka telanjang. Alasan: angka 5000 juga
# sah sebagai data domain (kode akun COA "5000 HPP Barang" dari
# database-design.md 6C). Menandai angka telanjang memaksa domain memutar balik
# mengikuti aturan lint, bukan sebaliknya.
# ---------------------------------------------------------------------------
$forbiddenPorts = @(3000, 8080, 5000)
$scanRoots = @('backend', 'frontend') | Where-Object { Test-Path -LiteralPath $_ }
$codeExtensions = @('.php', '.ts', '.tsx', '.js', '.jsx', '.mjs', '.cjs', '.vue', '.html', '.css', '.json', '.yaml', '.yml')
$excludePattern = '\\(vendor|node_modules|\.next|out|dist|build|coverage|storage[\\/](framework|logs)|bootstrap[\\/]cache|\.git|\.phpunit\.cache)\\'
$portHits = New-Object System.Collections.Generic.List[string]
if ($scanRoots.Count -eq 0) {
    Write-Result -Status SKIP -Name 'Tidak ada port terlarang 3000/8080/5000 di kode' -Detail 'belum ada backend/ maupun frontend/'
}
else {
    foreach ($root in $scanRoots) {
        $files = Get-ChildItem -LiteralPath $root -Recurse -File -ErrorAction SilentlyContinue |
            Where-Object { $codeExtensions -contains $_.Extension.ToLowerInvariant() } |
            Where-Object { $_.FullName -notmatch $excludePattern }
        foreach ($file in $files) {
            $lineNo = 0
            foreach ($line in (Get-Content -LiteralPath $file.FullName -ErrorAction SilentlyContinue)) {
                $lineNo++
                foreach ($port in $forbiddenPorts) {
                    # (a) dipakai sebagai port setelah titik dua: ":5000", "localhost:5000"
                    # (b) ditulis sebagai konfigurasi port: "PORT=5000", "'port' => 5000", "port: 5000"
                    $looksLikePort = ($line -match ":\s*$port\b") -or ($line -match "(?i)\bport\b[^0-9]{0,12}$port\b")
                    if ($looksLikePort) {
                        $relative = $file.FullName.Substring($script:RepoRoot.Length).TrimStart('\', '/')
                        $portHits.Add(("{0}:{1} -> {2}" -f $relative, $lineNo, $line.Trim()))
                    }
                }
            }
        }
    }
    if ($portHits.Count -eq 0) {
        Write-Result -Status PASS -Name 'Tidak ada port terlarang 3000/8080/5000 di kode' -Command ("pindai konteks port: " + ($scanRoots -join ', '))
    }
    else {
        Write-Result -Status FAIL -Name 'Tidak ada port terlarang 3000/8080/5000 di kode' -Command ("pindai konteks port: " + ($scanRoots -join ', ')) -Detail (($portHits | Select-Object -First 10) -join ' | ')
    }
}

# ---------------------------------------------------------------------------
# LANGKAH 4 - kelengkapan infrastructure/.env.example
# ---------------------------------------------------------------------------
$requiredKeys = @(
    'POSTGRES_BIND', 'POSTGRES_PORT', 'POSTGRES_DB', 'POSTGRES_USER', 'POSTGRES_PASSWORD',
    'POSTGRES_APP_USER', 'POSTGRES_APP_PASSWORD',
    'REDIS_BIND', 'REDIS_PORT', 'REDIS_DB',
    'APP_ENV', 'APP_KEY', 'BACKEND_BIND', 'BACKEND_PORT', 'FRONTEND_BIND', 'FRONTEND_PORT',
    'SESSION_DRIVER', 'QUEUE_CONNECTION', 'CACHE_STORE', 'LOG_LEVEL',
    'BACKUP_S3_ENDPOINT', 'BACKUP_S3_BUCKET', 'BACKUP_S3_ACCESS_KEY_ID',
    'BACKUP_S3_SECRET_ACCESS_KEY', 'BACKUP_AGE_RECIPIENT'
)
$envExamplePath = 'infrastructure/.env.example'
$envMap = Get-EnvFileMap -Path $envExamplePath
if ($envMap.Count -eq 0) {
    Write-Result -Status FAIL -Name 'infrastructure/.env.example lengkap' -Detail 'berkas tidak ada atau tidak memuat satu variabel pun'
}
else {
    $missingKeys = @($requiredKeys | Where-Object { -not $envMap.Contains($_) })
    $secretLooking = @()
    foreach ($key in $envMap.Keys) {
        if ($key -notmatch '(PASSWORD|SECRET|_KEY$|APP_KEY)') { continue }
        $value = [string]$envMap[$key]
        if ($value -eq '') { continue }
        if ($value -notmatch '(change-me|example|placeholder|localhost)') { $secretLooking += $key }
    }
    if ($missingKeys.Count -gt 0) {
        Write-Result -Status FAIL -Name 'infrastructure/.env.example lengkap' -Detail ('kunci hilang: ' + ($missingKeys -join ', '))
    }
    elseif ($secretLooking.Count -gt 0) {
        Write-Result -Status FAIL -Name 'infrastructure/.env.example lengkap' -Detail ('nilai mencurigakan rahasia nyata: ' + ($secretLooking -join ', '))
    }
    else {
        Write-Result -Status PASS -Name 'infrastructure/.env.example lengkap' -Command ("{0} kunci wajib diperiksa" -f $requiredKeys.Count)
    }
}

# ---------------------------------------------------------------------------
# LANGKAH 5 - backend: lint + typecheck + test (hanya bila backend/ sudah ada)
# ---------------------------------------------------------------------------
$backendDir = 'backend'
if (-not (Test-Path -LiteralPath (Join-Path $backendDir 'composer.json'))) {
    Write-Result -Status SKIP -Name 'Backend lint/typecheck/test' -Command 'composer run lint | analys | test' -Detail 'SKIP (belum ada backend/ - lane T12a belum mendarat)'
}
elseif (-not (Test-Path -LiteralPath (Join-Path $backendDir 'vendor'))) {
    Write-Result -Status SKIP -Name 'Backend lint/typecheck/test' -Command 'composer install' -Detail 'SKIP (backend/vendor/ belum ada - jalankan composer install lebih dulu)'
}
else {
    $composerJson = Get-Content -LiteralPath (Join-Path $backendDir 'composer.json') -Raw | ConvertFrom-Json
    $composerScripts = @()
    if ($composerJson.PSObject.Properties.Name -contains 'scripts' -and $composerJson.scripts) {
        $composerScripts = @($composerJson.scripts.PSObject.Properties.Name)
    }

    $checks = @(
        [pscustomobject]@{
            Label    = 'Backend lint (Pint)'
            Composer = @('lint') | Where-Object { $composerScripts -contains $_ } | Select-Object -First 1
            Fallback = @{ File = 'php'; Args = @('vendor/bin/pint', '--test'); Probe = 'vendor/bin/pint' }
        },
        [pscustomobject]@{
            Label    = 'Backend typecheck (Larastan/PHPStan)'
            Composer = @('analyse', 'analyze', 'phpstan', 'typecheck') | Where-Object { $composerScripts -contains $_ } | Select-Object -First 1
            Fallback = @{ File = 'php'; Args = @('vendor/bin/phpstan', 'analyse', '--no-progress'); Probe = 'vendor/bin/phpstan' }
        },
        [pscustomobject]@{
            Label    = 'Backend test (Pest/PHPUnit)'
            Composer = @('test') | Where-Object { $composerScripts -contains $_ } | Select-Object -First 1
            Fallback = @{ File = 'php'; Args = @('vendor/bin/pest'); Probe = 'vendor/bin/pest' }
        }
    )

    foreach ($check in $checks) {
        if ($check.Composer) {
            $args = @('run', $check.Composer)
            $result = Invoke-Native -File 'composer' -Arguments $args -WorkDir $backendDir
            $shown = "composer $($args -join ' ')"
        }
        elseif (Test-Path -LiteralPath (Join-Path $backendDir $check.Fallback.Probe)) {
            $result = Invoke-Native -File $check.Fallback.File -Arguments $check.Fallback.Args -WorkDir $backendDir
            $shown = "$($check.Fallback.File) $($check.Fallback.Args -join ' ')"
        }
        else {
            Write-Result -Status SKIP -Name $check.Label -Detail ('SKIP (tool belum terpasang: {0})' -f $check.Fallback.Probe)
            continue
        }
        if ($result.ExitCode -eq 0) {
            Write-Result -Status PASS -Name $check.Label -Command $shown
        }
        else {
            Write-Result -Status FAIL -Name $check.Label -Command $shown -Detail (($result.Output -split "`n" | Select-Object -Last 12) -join ' | ')
        }
    }
}

# ---------------------------------------------------------------------------
# LANGKAH 6 - frontend: tsc --noEmit + build (hanya bila frontend/ sudah ada)
# ---------------------------------------------------------------------------
$frontendDir = 'frontend'
if (-not (Test-Path -LiteralPath (Join-Path $frontendDir 'package.json'))) {
    Write-Result -Status SKIP -Name 'Frontend tsc --noEmit + build' -Detail 'SKIP (belum ada frontend/ - lane T12b belum mendarat)'
}
elseif (-not (Test-Path -LiteralPath (Join-Path $frontendDir 'node_modules'))) {
    Write-Result -Status SKIP -Name 'Frontend tsc --noEmit + build' -Command 'npm ci' -Detail 'SKIP (frontend/node_modules/ belum ada - jalankan npm ci lebih dulu)'
}
else {
    $pkg = Get-Content -LiteralPath (Join-Path $frontendDir 'package.json') -Raw | ConvertFrom-Json
    $npmScripts = @()
    if ($pkg.PSObject.Properties.Name -contains 'scripts' -and $pkg.scripts) {
        $npmScripts = @($pkg.scripts.PSObject.Properties.Name)
    }

    if ($npmScripts -contains 'typecheck') {
        $result = Invoke-Native -File 'npm' -Arguments @('run', 'typecheck') -WorkDir $frontendDir
        $shown = 'npm run typecheck'
    }
    else {
        $result = Invoke-Native -File 'npx' -Arguments @('--no-install', 'tsc', '--noEmit') -WorkDir $frontendDir
        $shown = 'npx --no-install tsc --noEmit'
    }
    if ($result.ExitCode -eq 0) {
        Write-Result -Status PASS -Name 'Frontend typecheck (tsc --noEmit)' -Command $shown
    }
    else {
        Write-Result -Status FAIL -Name 'Frontend typecheck (tsc --noEmit)' -Command $shown -Detail (($result.Output -split "`n" | Select-Object -Last 12) -join ' | ')
    }

    if ($npmScripts -contains 'build') {
        $result = Invoke-Native -File 'npm' -Arguments @('run', 'build') -WorkDir $frontendDir
        if ($result.ExitCode -eq 0) {
            Write-Result -Status PASS -Name 'Frontend build' -Command 'npm run build'
        }
        else {
            Write-Result -Status FAIL -Name 'Frontend build' -Command 'npm run build' -Detail (($result.Output -split "`n" | Select-Object -Last 12) -join ' | ')
        }
    }
    else {
        Write-Result -Status SKIP -Name 'Frontend build' -Detail 'SKIP (package.json tanpa script "build")'
    }
}

# ---------------------------------------------------------------------------
# LANGKAH 7 - migrasi naik-turun pada database SEMENTARA (hanya bila DB terjangkau)
# ---------------------------------------------------------------------------
$migrationLabel = 'Migrasi naik-turun (migrate + migrate:rollback) di DB sementara'
$migrationsDir = 'backend/database/migrations'
$composeEnvFile = if (Test-Path -LiteralPath 'infrastructure/.env') { 'infrastructure/.env' } else { 'infrastructure/.env.example' }
$envFileMap = Get-EnvFileMap -Path 'infrastructure/.env'
$exampleMap = Get-EnvFileMap -Path 'infrastructure/.env.example'
$dbPort = 5433
if ($envFileMap.Contains('POSTGRES_PORT')) { $dbPort = [int]$envFileMap['POSTGRES_PORT'] }
elseif ($exampleMap.Contains('POSTGRES_PORT')) { $dbPort = [int]$exampleMap['POSTGRES_PORT'] }
$dbUser = if ($envFileMap.Contains('POSTGRES_USER')) { [string]$envFileMap['POSTGRES_USER'] }
    elseif ($exampleMap.Contains('POSTGRES_USER')) { [string]$exampleMap['POSTGRES_USER'] }
    else { 'konter_migrator' }
$dbPassword = if ($envFileMap.Contains('POSTGRES_PASSWORD')) { [string]$envFileMap['POSTGRES_PASSWORD'] }
    elseif ($exampleMap.Contains('POSTGRES_PASSWORD')) { [string]$exampleMap['POSTGRES_PASSWORD'] }
    else { 'change-me-migrator-local' }

if ($SkipDb) {
    Write-Result -Status SKIP -Name $migrationLabel -Detail 'SKIP (-SkipDb diminta operator)'
}
elseif (-not (Test-Path -LiteralPath $migrationsDir)) {
    Write-Result -Status SKIP -Name $migrationLabel -Detail 'SKIP (belum ada backend/database/migrations/)'
}
elseif (-not (Test-Path -LiteralPath (Join-Path $backendDir 'vendor'))) {
    Write-Result -Status SKIP -Name $migrationLabel -Detail 'SKIP (backend/vendor/ belum ada)'
}
elseif (-not (Test-PortOpen -ComputerName '127.0.0.1' -Port $dbPort)) {
    Write-Result -Status SKIP -Name $migrationLabel -Detail ("SKIP (DB tidak terjangkau di 127.0.0.1:{0} - jalankan: docker compose -f infrastructure/docker-compose.yml --env-file {1} up -d postgres)" -f $dbPort, $composeEnvFile)
}
else {
    $psqlMode = $null
    $composeFile = 'infrastructure/docker-compose.yml'
    if ((Test-DockerReady) -and ((& docker ps --filter 'name=^/konter-postgres$' --format '{{.Names}}' 2>$null) -eq 'konter-postgres')) {
        $psqlMode = 'docker'
    }
    elseif (Get-Command psql -ErrorAction SilentlyContinue) {
        $psqlMode = 'host'
    }

    if (-not $psqlMode) {
        Write-Result -Status SKIP -Name $migrationLabel -Detail 'SKIP (tidak ada psql: container konter-postgres tidak jalan dan psql host tidak terpasang)'
    }
    else {
        $tempDb = 'konter_verify_' + ([guid]::NewGuid().ToString('N').Substring(0, 8))
        if ($tempDb -notmatch '^konter_verify_[a-f0-9]{8}$') {
            throw ("Nama DB sementara tidak valid: {0}" -f $tempDb)
        }

        function Invoke-Sql {
            param([string]$Database, [string]$Sql)
            if ($psqlMode -eq 'docker') {
                $a = @('compose', '-f', $composeFile, '--env-file', $composeEnvFile, 'exec', '-T', 'postgres',
                    'psql', '-U', $dbUser, '-d', $Database, '-v', 'ON_ERROR_STOP=1', '-tAc', $Sql)
                return Invoke-Native -File 'docker' -Arguments $a
            }
            $env:PGPASSWORD = $dbPassword
            try {
                $a = @('-h', '127.0.0.1', '-p', "$dbPort", '-U', $dbUser, '-d', $Database, '-v', 'ON_ERROR_STOP=1', '-tAc', $Sql)
                return Invoke-Native -File 'psql' -Arguments $a
            }
            finally { Remove-Item Env:\PGPASSWORD -ErrorAction SilentlyContinue }
        }

        $create = Invoke-Sql -Database 'postgres' -Sql "CREATE DATABASE $tempDb"
        if ($create.ExitCode -ne 0) {
            Write-Result -Status FAIL -Name $migrationLabel -Command "CREATE DATABASE $tempDb" -Detail $create.Output
        }
        else {
            $previousConnection = $env:DB_CONNECTION
            $previousDb = $env:DB_DATABASE
            $previousHost = $env:DB_HOST
            $previousPort = $env:DB_PORT
            $previousUser = $env:DB_USERNAME
            $previousPassword = $env:DB_PASSWORD
            try {
                $env:DB_CONNECTION = 'pgsql'
                $env:DB_DATABASE = $tempDb
                $env:DB_HOST = '127.0.0.1'
                $env:DB_PORT = "$dbPort"
                $env:DB_USERNAME = $dbUser
                $env:DB_PASSWORD = $dbPassword
                $up = Invoke-Native -File 'php' -Arguments @('artisan', 'migrate', '--force', '--no-interaction') -WorkDir $backendDir
                if ($up.ExitCode -ne 0) {
                    Write-Result -Status FAIL -Name 'Migrasi naik (migrate)' -Command 'php artisan migrate --force' -Detail (($up.Output -split "`n" | Select-Object -Last 12) -join ' | ')
                }
                else {
                    Write-Result -Status PASS -Name 'Migrasi naik (migrate)' -Command 'php artisan migrate --force'
                    $down = Invoke-Native -File 'php' -Arguments @('artisan', 'migrate:rollback', '--force', '--no-interaction') -WorkDir $backendDir
                    if ($down.ExitCode -ne 0) {
                        Write-Result -Status FAIL -Name 'Migrasi turun (migrate:rollback)' -Command 'php artisan migrate:rollback --force' -Detail (($down.Output -split "`n" | Select-Object -Last 12) -join ' | ')
                    }
                    else {
                        Write-Result -Status PASS -Name 'Migrasi turun (migrate:rollback)' -Command 'php artisan migrate:rollback --force'
                    }
                }
            }
            finally {
                $env:DB_CONNECTION = $previousConnection
                $env:DB_DATABASE = $previousDb
                $env:DB_HOST = $previousHost
                $env:DB_PORT = $previousPort
                $env:DB_USERNAME = $previousUser
                $env:DB_PASSWORD = $previousPassword
                $cleanup = Invoke-Sql -Database 'postgres' -Sql "DROP DATABASE IF EXISTS $tempDb WITH (FORCE)"
                if ($cleanup.ExitCode -ne 0) {
                    Write-Host ("        peringatan: gagal drop DB sementara {0} - {1}" -f $tempDb, $cleanup.Output)
                }
            }
        }
    }
}

# ---------------------------------------------------------------------------
# Ringkasan
# ---------------------------------------------------------------------------
Write-Host ''
Write-Host ("=== Ringkasan: PASS={0} SKIP={1} FAIL={2} ===" -f $script:PassCount, $script:SkipCount, $script:FailCount)
if ($script:FailCount -gt 0) {
    Write-Host ('GAGAL: ' + ($script:Failures -join ' | '))
    exit 1
}
exit 0
