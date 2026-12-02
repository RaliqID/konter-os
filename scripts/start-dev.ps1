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

$BackendPort = Find-FreePort -StartPort 4242
$FrontendPort = Find-FreePort -StartPort 4243 -Exclude @($BackendPort)

if ($DryRun) {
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

$BackendOrigin = "http://127.0.0.1:$BackendPort"
$FrontendOrigin = "http://127.0.0.1:$FrontendPort"
$StatefulDomains = "localhost,localhost:$FrontendPort,127.0.0.1,127.0.0.1:$BackendPort,127.0.0.1:$FrontendPort,::1"

Write-Step "Menjalankan Backend Laravel di $BackendOrigin..."
$backendProc = Start-Process -FilePath 'cmd.exe' `
    -ArgumentList "/c set SANCTUM_STATEFUL_DOMAINS=$StatefulDomains&& set APP_URL=$FrontendOrigin&& set FRONTEND_URL=$FrontendOrigin&& php artisan serve --host=127.0.0.1 --port=$BackendPort" `
    -WorkingDirectory $BackendDir `
    -PassThru `
    -NoNewWindow

Write-Step "Menjalankan Frontend Next.js di $FrontendOrigin (proxy -> $BackendOrigin)..."
$frontendProc = Start-Process -FilePath 'cmd.exe' `
    -ArgumentList "/c set BACKEND_ORIGIN=$BackendOrigin&& npm run dev -- -H 127.0.0.1 -p $FrontendPort" `
    -WorkingDirectory $FrontendDir `
    -PassThru `
    -NoNewWindow

try {
    Write-Step "Menunggu server siap di $FrontendOrigin/api/v1/health..."
    $ready = $false
    $appDeadline = (Get-Date).AddSeconds(60)
    while ((Get-Date) -lt $appDeadline) {
        if ($backendProc.HasExited) { throw "Server backend berhenti mendadak (exit $($backendProc.ExitCode))." }
        if ($frontendProc.HasExited) { throw "Server frontend berhenti mendadak (exit $($frontendProc.ExitCode))." }
        try {
            $resp = Invoke-RestMethod -Uri "$FrontendOrigin/api/v1/health" -TimeoutSec 2
            if ($resp.status -eq 'ok') {
                $ready = $true
                break
            }
        } catch {
            Start-Sleep -Seconds 1
        }
    }

    if (-not $ready) {
        throw "Aplikasi tidak merespons healthcheck dalam 60 detik."
    }

    Write-Host ""
    Write-Host "==================================================" -ForegroundColor Green
    Write-Host "  KONTER OS SIAP DIGUNAKAN" -ForegroundColor Green
    Write-Host "  Frontend : $FrontendOrigin" -ForegroundColor Green
    Write-Host "  Backend  : $BackendOrigin" -ForegroundColor Green
    Write-Host "  Tekan Ctrl+C di jendela ini untuk menghentikan." -ForegroundColor Yellow
    Write-Host "==================================================" -ForegroundColor Green
    Write-Host ""

    if (-not $NoBrowser) {
        Start-Process "$FrontendOrigin/login" | Out-Null
    }

    while (-not $backendProc.HasExited -and -not $frontendProc.HasExited) {
        Start-Sleep -Seconds 2
    }
} finally {
    Write-Step "Menghentikan server KONTER OS..."
    foreach ($proc in @($frontendProc, $backendProc)) {
        if ($null -ne $proc -and -not $proc.HasExited) {
            & taskkill /PID $proc.Id /T /F *> $null
        }
    }
}
