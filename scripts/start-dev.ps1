param(
    [switch]$NoBrowser,
    [switch]$DryRun,
    [switch]$WithDemo
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$Root = Split-Path -Parent $PSScriptRoot
$BackendDir = Join-Path $Root 'backend'
$FrontendDir = Join-Path $Root 'frontend'
$InfraDir = Join-Path $Root 'infrastructure'
$ComposeFile = Join-Path $InfraDir 'docker-compose.yml'

function Write-Step([string]$Message) {
    Write-Host "[KONTER OS] $Message" -ForegroundColor Cyan
}

function Test-CommandExists([string]$Name) {
    return $null -ne (Get-Command $Name -ErrorAction SilentlyContinue)
}

function Test-PortFree([int]$Port) {
    try {
        $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $Port)
        $listener.Start()
        $listener.Stop()
        return $true
    } catch {
        return $false
    }
}

function Find-FreePort([int]$StartPort, [int[]]$Exclude = @()) {
    $port = $StartPort
    while ($port -lt ($StartPort + 200)) {
        if (($Exclude -notcontains $port) -and (Test-PortFree $port)) {
            return $port
        }
        $port++
    }
    throw "Tidak ditemukan port bebas mulai dari $StartPort."
}

# ---------------------------------------------------------------------------
# Deteksi proses dev milik proyek ini (idempotensi & pencegahan server ganda).
# Hanya proses yang command line-nya menyebut path proyek ini yang dianggap
# milik proyek ini - tidak pernah menyentuh proses tak dikenal.
# ---------------------------------------------------------------------------
function Get-ProcessInfo([int]$ProcessId) {
    if ($ProcessId -le 0) { return $null }
    try {
        return Get-CimInstance Win32_Process -Filter "ProcessId=$ProcessId" -ErrorAction SilentlyContinue
    } catch {
        return $null
    }
}

function Get-ListeningPortForProcess([int]$ProcessId) {
    try {
        $connection = Get-NetTCPConnection -State Listen -OwningProcess $ProcessId -ErrorAction SilentlyContinue |
            Sort-Object LocalPort | Select-Object -First 1
        if ($null -ne $connection) { return [int]$connection.LocalPort }
    } catch {
    }
    return 0
}

function Get-ProjectFrontendServer {
    $frontendPattern = [regex]::Escape($FrontendDir)
    $candidates = Get-CimInstance Win32_Process -ErrorAction SilentlyContinue | Where-Object {
        $_.Name -ieq 'node.exe' -and $_.CommandLine -and
        ($_.CommandLine -match $frontendPattern) -and
        ($_.CommandLine -match '(?i)next')
    }
    foreach ($candidate in $candidates) {
        $port = Get-ListeningPortForProcess ([int]$candidate.ProcessId)
        if ($port -ge 4200 -and $port -le 4600) {
            return [pscustomobject]@{ Pid = [int]$candidate.ProcessId; Port = $port }
        }
    }

    # Fallback: lockfile Next memuat pid + port server aktif (dev: .next\dev\lock).
    foreach ($lockPath in @((Join-Path $FrontendDir '.next\dev\lock'), (Join-Path $FrontendDir '.next\lock'))) {
        if (-not (Test-Path -LiteralPath $lockPath)) { continue }
        try {
            $lock = Get-Content -LiteralPath $lockPath -Raw | ConvertFrom-Json
            $lockPid = [int]$lock.pid
            $lockPort = [int]$lock.port
            if ($lockPid -gt 0 -and $lockPort -gt 0 -and $null -ne (Get-ProcessInfo $lockPid)) {
                return [pscustomobject]@{ Pid = $lockPid; Port = $lockPort }
            }
        } catch {
        }
    }
    return $null
}

function Get-ProjectBackendServer {
    $backendPattern = [regex]::Escape($BackendDir)
    $candidates = Get-CimInstance Win32_Process -ErrorAction SilentlyContinue | Where-Object {
        $_.Name -ieq 'php.exe' -and $_.CommandLine -and
        ($_.CommandLine -match $backendPattern) -and
        ($_.CommandLine -match '(?i)(^|\s)-S(\s|$)')
    }
    foreach ($candidate in $candidates) {
        $port = Get-ListeningPortForProcess ([int]$candidate.ProcessId)
        if ($port -gt 0) {
            return [pscustomobject]@{ Pid = [int]$candidate.ProcessId; Port = $port }
        }
    }
    return $null
}

function Get-ProjectProcessRoot([int]$ProcessId) {
    $rootPid = $ProcessId
    $info = Get-ProcessInfo $ProcessId
    $guard = 0
    $rootPattern = [regex]::Escape($Root)
    while ($null -ne $info -and $guard -lt 50) {
        $guard++
        $parent = Get-ProcessInfo ([int]$info.ParentProcessId)
        if ($null -eq $parent -or -not $parent.CommandLine) { break }
        $name = [string]$parent.Name
        $commandLine = [string]$parent.CommandLine
        $looksLikeProjectService = $false
        if ($name -in @('php.exe', 'node.exe')) {
            $looksLikeProjectService = ($commandLine -match $rootPattern) -or
                ($commandLine -match '(?i)artisan\s+serve') -or
                ($commandLine -match '(?i)next')
        } elseif ($name -ieq 'cmd.exe') {
            $looksLikeProjectService = ($commandLine -match '(?i)artisan\s+serve') -or
                ($commandLine -match '(?i)npm(\.cmd)?\s+run\s+dev') -or
                ($commandLine -match '(?i)npm-cli\.js') -or
                ($commandLine -match '(?i)next\s+dev')
        }
        if (-not $looksLikeProjectService) { break }
        $rootPid = [int]$parent.ProcessId
        $info = $parent
    }
    return $rootPid
}

function Stop-ProjectService([string]$Label, [int]$ListenerPid) {
    $rootPid = Get-ProjectProcessRoot $ListenerPid
    Write-Step "Menghentikan $Label milik proyek ini (PID $rootPid)..."
    & taskkill /PID $rootPid /T /F *> $null
    return $rootPid
}

function Wait-PortFree([int]$Port, [int]$TimeoutSeconds = 15) {
    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    while ((Get-Date) -lt $deadline) {
        if (Test-PortFree $Port) { return $true }
        Start-Sleep -Milliseconds 400
    }
    return (Test-PortFree $Port)
}

function Test-HttpHealth([string]$Url, [int]$TimeoutSeconds = 3) {
    try {
        $response = Invoke-RestMethod -Uri $Url -TimeoutSec $TimeoutSeconds -ErrorAction Stop
        return ($response.status -eq 'ok')
    } catch {
        return $false
    }
}

# Baca log frontend untuk pesan Next "Another next dev server is already running"
# dan ambil port instance yang sudah ada (agar diperlakukan sebagai kondisi
# yang DITANGANI, bukan crash).
function Get-NextServerFromLog([string]$LogPath) {
    if (-not (Test-Path -LiteralPath $LogPath)) { return $null }
    try {
        $text = Get-Content -LiteralPath $LogPath -Raw -ErrorAction Stop
        if ($text -notmatch 'Another next dev server is already running') { return $null }
        $foundPort = 0
        if ($text -match '(?m)(?:Local|appUrl|https?://)[^\d]*(?:127\.0\.0\.1|localhost):(\d+)') {
            $foundPort = [int]$Matches[1]
        }
        $foundPid = 0
        if ($text -match '(?m)^\s*-\s*PID:\s*(\d+)') {
            $foundPid = [int]$Matches[1]
        }
        if ($foundPort -gt 0) {
            return [pscustomobject]@{ Pid = $foundPid; Port = $foundPort }
        }
    } catch {
    }
    return $null
}

function Ensure-DockerRunning {
    & docker info *> $null
    if ($LASTEXITCODE -eq 0) {
        return
    }

    Write-Step "Daemon Docker belum aktif. Mencoba menyalakan Docker Desktop..."
    $desktopExe = Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe'
    $backendExe = Join-Path $env:ProgramFiles 'Docker\Docker\resources\com.docker.backend.exe'

    if (Test-Path $desktopExe) {
        Start-Process -FilePath $desktopExe | Out-Null
    } elseif (Test-Path $backendExe) {
        Start-Process -FilePath $backendExe -WindowStyle Minimized | Out-Null
    } else {
        throw "Docker daemon mati dan executable Docker Desktop tidak ditemukan. Jalankan Docker terlebih dahulu."
    }

    $deadline = (Get-Date).AddSeconds(75)
    while ((Get-Date) -lt $deadline) {
        Start-Sleep -Seconds 3
        & docker info *> $null
        if ($LASTEXITCODE -eq 0) {
            Write-Step "Docker daemon aktif."
            return
        }
    }

    throw "Docker daemon tidak merespons dalam 75 detik. Buka Docker Desktop lalu jalankan ulang launcher ini."
}

function Ensure-EnvFiles {
    $infraEnv = Join-Path $InfraDir '.env'
    $infraExample = Join-Path $InfraDir '.env.example'
    if (-not (Test-Path $infraEnv) -and (Test-Path $infraExample)) {
        Copy-Item $infraExample $infraEnv
        Write-Step "Membuat infrastructure/.env dari template."
    }

    $backendEnv = Join-Path $BackendDir '.env'
    $backendExample = Join-Path $BackendDir '.env.example'
    if (-not (Test-Path $backendEnv) -and (Test-Path $backendExample)) {
        Copy-Item $backendExample $backendEnv
        Write-Step "Membuat backend/.env dari template."
    }

    if (Test-Path $backendEnv) {
        $envText = Get-Content $backendEnv -Raw
        if ($envText -match '(?m)^APP_KEY=\s*$') {
            Write-Step "Menghasilkan APP_KEY Laravel..."
            Push-Location $BackendDir
            try {
                & php artisan key:generate --force
                if ($LASTEXITCODE -ne 0) {
                    throw "Gagal menjalankan php artisan key:generate."
                }
            } finally {
                Pop-Location
            }
        }
    }
}

Write-Step "Memeriksa perkakas sistem (PHP, Composer, Node, npm, Docker)..."
foreach ($tool in @('php', 'composer', 'node', 'npm', 'docker')) {
    if (-not (Test-CommandExists $tool)) {
        throw "Perintah '$tool' tidak ditemukan di PATH. Pasang terlebih dahulu."
    }
}

if ($DryRun) {
    $BackendPort = Find-FreePort -StartPort 4242
    $FrontendPort = Find-FreePort -StartPort 4243 -Exclude @($BackendPort)
    Write-Step "DryRun OK. Port terpilih: backend=127.0.0.1:$BackendPort, frontend=127.0.0.1:$FrontendPort"
    exit 0
}

Ensure-DockerRunning
Ensure-EnvFiles

$infraEnvPath = if (Test-Path (Join-Path $InfraDir '.env')) {
    Join-Path $InfraDir '.env'
} else {
    Join-Path $InfraDir '.env.example'
}

Write-Step "Menyalakan PostgreSQL 18 dan Redis 7..."
& docker compose -f $ComposeFile --env-file $infraEnvPath up -d postgres redis
if ($LASTEXITCODE -ne 0) {
    throw "Gagal menyalakan kontainer postgres/redis."
}

$dbDeadline = (Get-Date).AddSeconds(45)
$dbReady = $false
while ((Get-Date) -lt $dbDeadline) {
    $pgStatus = & docker inspect --format "{{.State.Health.Status}}" konter-postgres 2>$null
    $rdStatus = & docker inspect --format "{{.State.Health.Status}}" konter-redis 2>$null
    if ($pgStatus -eq 'healthy' -and $rdStatus -eq 'healthy') {
        $dbReady = $true
        break
    }
    Start-Sleep -Seconds 2
}
if (-not $dbReady) {
    throw "Kontainer konter-postgres/konter-redis belum healthy dalam 45 detik."
}

if (-not (Test-Path (Join-Path $BackendDir 'vendor\autoload.php'))) {
    Write-Step "Memasang dependensi PHP (composer install)..."
    Push-Location $BackendDir
    try {
        & composer install --no-interaction
        if ($LASTEXITCODE -ne 0) { throw "composer install gagal." }
    } finally {
        Pop-Location
    }
}

if (-not (Test-Path (Join-Path $FrontendDir 'node_modules'))) {
    Write-Step "Memasang dependensi Frontend (npm install)..."
    Push-Location $FrontendDir
    try {
        & npm install --no-audit --no-fund
        if ($LASTEXITCODE -ne 0) { throw "npm install gagal." }
    } finally {
        Pop-Location
    }
}

Write-Step "Menjalankan migrasi database & seeder dasar..."
Push-Location $BackendDir
try {
    & php artisan migrate --force
    if ($LASTEXITCODE -ne 0) { throw "php artisan migrate gagal." }
    & php artisan db:seed --force
    if ($LASTEXITCODE -ne 0) { throw "php artisan db:seed gagal." }
    if ($WithDemo) {
        Write-Step "Mengisi data demo (tenant Konter Demo, terpisah dari data pilot)..."
        & php artisan db:seed --class=DemoDataSeeder --force
        if ($LASTEXITCODE -ne 0) { throw "Seeder data demo gagal." }
    }
} finally {
    Pop-Location
}

# ---------------------------------------------------------------------------
# Deteksi dev server yang sudah berjalan untuk PROYEK INI, lalu putuskan
# port dan proses mana yang perlu dijalankan (idempoten: aman dijalankan ulang).
# ---------------------------------------------------------------------------
Write-Step "Memeriksa dev server yang sudah berjalan untuk proyek ini..."
$existingBackend = Get-ProjectBackendServer
$existingFrontend = Get-ProjectFrontendServer

$backendReused = $false
$frontendReused = $false
$BackendPort = 0
$FrontendPort = 0

if ($null -ne $existingBackend) {
    if (Test-HttpHealth "http://127.0.0.1:$($existingBackend.Port)/api/v1/health") {
        $BackendPort = [int]$existingBackend.Port
        $backendReused = $true
        Write-Step "Backend KONTER OS sudah berjalan (PID $($existingBackend.Pid), port $BackendPort) - dipakai ulang."
    } else {
        Write-Step "Backend lama milik proyek ini tidak sehat (PID $($existingBackend.Pid), port $($existingBackend.Port)) - dihentikan."
        Stop-ProjectService -Label 'backend lama' -ListenerPid $existingBackend.Pid | Out-Null
        Wait-PortFree -Port $existingBackend.Port | Out-Null
    }
}
if (-not $backendReused) {
    $BackendPort = Find-FreePort -StartPort 4242
}

if ($null -ne $existingFrontend) {
    if ($backendReused -and (Test-HttpHealth "http://127.0.0.1:$($existingFrontend.Port)/api/v1/health")) {
        $FrontendPort = [int]$existingFrontend.Port
        $frontendReused = $true
        Write-Step "Frontend KONTER OS sudah berjalan (PID $($existingFrontend.Pid), port $FrontendPort) - dipakai ulang."
    } else {
        Write-Step "Frontend lama milik proyek ini tidak sehat/tidak sinkron (PID $($existingFrontend.Pid), port $($existingFrontend.Port)) - dihentikan."
        Stop-ProjectService -Label 'frontend lama' -ListenerPid $existingFrontend.Pid | Out-Null
        Wait-PortFree -Port $existingFrontend.Port | Out-Null
    }
}
if (-not $frontendReused) {
    $FrontendPort = Find-FreePort -StartPort 4243 -Exclude @($BackendPort)
}

$BackendOrigin = "http://127.0.0.1:$BackendPort"
$FrontendOrigin = "http://127.0.0.1:$FrontendPort"
$StatefulDomains = "localhost,localhost:$FrontendPort,127.0.0.1,127.0.0.1:$BackendPort,127.0.0.1:$FrontendPort,::1"

$logDir = Join-Path $Root 'artifacts\logs'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null
$backendLog = Join-Path $logDir 'backend-dev.log'
$frontendLog = Join-Path $logDir 'frontend-dev.log'

$backendProc = $null
$frontendProc = $null

# ---------------------------------------------------------------------------
# Jalankan hanya layanan yang belum berjalan. Dijalankan detached (cmd.exe
# tersembunyi + redirection log) agar TETAP HIDUP setelah launcher selesai.
# ---------------------------------------------------------------------------
if (-not $backendReused) {
    Write-Step "Menjalankan Backend Laravel di $BackendOrigin (log: $backendLog)..."
    $env:SANCTUM_STATEFUL_DOMAINS = $StatefulDomains
    $env:APP_URL = $FrontendOrigin
    $env:FRONTEND_URL = $FrontendOrigin
    try {
        $backendProc = Start-Process -FilePath 'cmd.exe' `
            -ArgumentList "/c php artisan serve --host=127.0.0.1 --port=$BackendPort > $backendLog 2>&1" `
            -WorkingDirectory $BackendDir `
            -PassThru `
            -WindowStyle Hidden
    } finally {
        Remove-Item Env:\SANCTUM_STATEFUL_DOMAINS -ErrorAction SilentlyContinue
        Remove-Item Env:\APP_URL -ErrorAction SilentlyContinue
        Remove-Item Env:\FRONTEND_URL -ErrorAction SilentlyContinue
    }
}

if (-not $frontendReused) {
    Write-Step "Menjalankan Frontend Next.js di $FrontendOrigin (proxy -> $BackendOrigin, log: $frontendLog)..."
    $env:BACKEND_ORIGIN = $BackendOrigin
    try {
        $frontendProc = Start-Process -FilePath 'cmd.exe' `
            -ArgumentList "/c npm run dev -- -H 127.0.0.1 -p $FrontendPort > $frontendLog 2>&1" `
            -WorkingDirectory $FrontendDir `
            -PassThru `
            -WindowStyle Hidden
    } finally {
        Remove-Item Env:\BACKEND_ORIGIN -ErrorAction SilentlyContinue
    }
}

$ready = ($backendReused -and $frontendReused)
$failure = $null

if (-not $ready) {
    Write-Step "Menunggu server siap di $FrontendOrigin/api/v1/health..."
    $deadline = (Get-Date).AddSeconds(120)
    while ((Get-Date) -lt $deadline) {
        try {
            if ($null -ne $backendProc -and $backendProc.HasExited) {
                if (Test-HttpHealth "$FrontendOrigin/api/v1/health") { $ready = $true; break }
                $failure = "Server backend berhenti mendadak (exit $($backendProc.ExitCode)). Lihat log: $backendLog"
                break
            }
            if ($null -ne $frontendProc -and $frontendProc.HasExited) {
                # Next menolak start karena instance proyek ini sudah berjalan:
                # ini kondisi yang DITANGANI (pakai instance yang ada), bukan crash.
                $existingNext = Get-NextServerFromLog $frontendLog
                if ($null -ne $existingNext -and (Test-HttpHealth "http://127.0.0.1:$($existingNext.Port)/api/v1/health")) {
                    $FrontendPort = [int]$existingNext.Port
                    $FrontendOrigin = "http://127.0.0.1:$FrontendPort"
                    Write-Step "Next dev menolak start (instance proyek ini sudah ada di $FrontendOrigin) - instance tersebut dipakai ulang."
                    $ready = $true
                    break
                }
                if (Test-HttpHealth "$FrontendOrigin/api/v1/health") { $ready = $true; break }
                $failure = "Server frontend berhenti mendadak (exit $($frontendProc.ExitCode)). Lihat log: $frontendLog"
                break
            }
            if (Test-HttpHealth "$FrontendOrigin/api/v1/health") {
                $ready = $true
                break
            }
        } catch {
            $failure = $_.Exception.Message
            break
        }
        Start-Sleep -Seconds 2
    }
}

if (-not $ready) {
    if (-not $failure) {
        $failure = "Aplikasi tidak merespons healthcheck dalam 120 detik di $FrontendOrigin/api/v1/health."
    }
    Write-Host "[GAGAL] $failure" -ForegroundColor Red
    foreach ($proc in @($frontendProc, $backendProc)) {
        if ($null -ne $proc -and -not $proc.HasExited) {
            & taskkill /PID $proc.Id /T /F *> $null
        }
    }
    exit 1
}

Write-Host ""
Write-Host "==================================================" -ForegroundColor Green
Write-Host "  KONTER OS SIAP DIGUNAKAN" -ForegroundColor Green
Write-Host "  Frontend : $FrontendOrigin" -ForegroundColor Green
Write-Host "  Backend  : $BackendOrigin" -ForegroundColor Green
Write-Host "  Log      : $logDir" -ForegroundColor Green
Write-Host "  Berjalan di latar belakang. Launcher selesai." -ForegroundColor Yellow
Write-Host "==================================================" -ForegroundColor Green
Write-Host ""

if (-not $NoBrowser) {
    Start-Process "$FrontendOrigin/login" | Out-Null
}

exit 0
