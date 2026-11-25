<#
  scripts/restore-drill.ps1 - Latihan pemulihan database PostgreSQL KONTER OS.
  Kontrak: DECISION_LOG.md D-012 ("backup dianggap tidak ada sampai restore drill lulus").

  Alur kerja (non-destruktif terhadap DB sumber):
    1. pg_dump format custom (-Fc) dari DB sumber di container konter-postgres ke file temp host.
    2. Buat DB sementara unik: konter_drill_<8-hex-guid>.
    3. pg_restore file dump temp host ke DB sementara tersebut (--exit-on-error).
    4. Jalankan query verifikasi pada DB hasil restore (identitas DB, uuidv7(), daftar tabel,
       dan jumlah baris sampel).
    5. Ukur dan cetak RTO total (detik) memakai System.Diagnostics.Stopwatch.
    6. Cleanup wajib di blok finally: DROP DATABASE sementara WITH (FORCE) + hapus file dump temp.

  Pemakaian:
    powershell -ExecutionPolicy Bypass -File scripts\restore-drill.ps1
#>
[CmdletBinding()]
param(
    [string]$ContainerName = 'konter-postgres',
    [string]$SourceDatabase = '',
    [string]$DbUser = '',
    [int]$SampleTableLimit = 10
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$script:RepoRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $script:RepoRoot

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

function Invoke-Native {
    param(
        [Parameter(Mandatory)][string]$File,
        [string[]]$Arguments = @()
    )
    $previousEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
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
        $ErrorActionPreference = $previousEap
    }
    return [pscustomobject]@{
        ExitCode = [int]$code
        Output   = ($output | Out-String).Trim()
    }
}

$envMap = Get-EnvFileMap -Path 'infrastructure/.env'
$exampleMap = Get-EnvFileMap -Path 'infrastructure/.env.example'

if ([string]::IsNullOrWhiteSpace($SourceDatabase)) {
    if ($envMap.Contains('POSTGRES_DB')) { $SourceDatabase = [string]$envMap['POSTGRES_DB'] }
    elseif ($exampleMap.Contains('POSTGRES_DB')) { $SourceDatabase = [string]$exampleMap['POSTGRES_DB'] }
    else { $SourceDatabase = 'konter' }
}

if ([string]::IsNullOrWhiteSpace($DbUser)) {
    if ($envMap.Contains('POSTGRES_USER')) { $DbUser = [string]$envMap['POSTGRES_USER'] }
    elseif ($exampleMap.Contains('POSTGRES_USER')) { $DbUser = [string]$exampleMap['POSTGRES_USER'] }
    else { $DbUser = 'konter_migrator' }
}

Write-Host '=== KONTER OS - scripts/restore-drill.ps1 ==='
Write-Host ("Container  : {0}" -f $ContainerName)
Write-Host ("DB Sumber  : {0}" -f $SourceDatabase)
Write-Host ("Role DB    : {0}" -f $DbUser)
Write-Host ''

# Preflight: pastikan docker & container PostgreSQL hidup
if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Write-Error 'Perintah docker tidak ditemukan di PATH.'
    exit 1
}

$dockerCheck = Invoke-Native -File 'docker' -Arguments @('version', '--format', '{{.Server.Version}}')
if ($dockerCheck.ExitCode -ne 0 -or [string]::IsNullOrWhiteSpace($dockerCheck.Output)) {
    Write-Error ("Docker daemon tidak siap: {0}" -f $dockerCheck.Output)
    exit 1
}

$containerCheck = Invoke-Native -File 'docker' -Arguments @('ps', '--filter', ("name=^/{0}$" -f $ContainerName), '--format', '{{.Names}}')
if ($containerCheck.ExitCode -ne 0 -or $containerCheck.Output -ne $ContainerName) {
    Write-Error ("Container {0} tidak berjalan. Nyalakan dulu: docker compose -f infrastructure/docker-compose.yml --env-file infrastructure/.env.example up -d postgres" -f $ContainerName)
    exit 1
}

$drillGuid = [guid]::NewGuid().ToString('N').Substring(0, 8)
$tempDb = "konter_drill_{0}" -f $drillGuid
if ($tempDb -notmatch '^konter_drill_[a-f0-9]{8}$') {
    Write-Error ("Nama DB sementara tidak valid: {0}" -f $tempDb)
    exit 1
}

$containerDumpPath = "/tmp/{0}.dump" -f $tempDb
$containerRestorePath = "/tmp/{0}_restore.dump" -f $tempDb
$hostDumpPath = Join-Path ([System.IO.Path]::GetTempPath()) ("{0}.dump" -f $tempDb)

$dbCreated = $false
$drillSucceeded = $false

$totalWatch = [System.Diagnostics.Stopwatch]::StartNew()
$dumpWatch = New-Object System.Diagnostics.Stopwatch
$restoreWatch = New-Object System.Diagnostics.Stopwatch
$verifyWatch = New-Object System.Diagnostics.Stopwatch

try {
    # -----------------------------------------------------------------------
    # LANGKAH 1 - pg_dump dari DB sumber ke file temp host
    # -----------------------------------------------------------------------
    Write-Host ("[1/4] Menjalankan pg_dump dari '{0}'..." -f $SourceDatabase)
    $dumpWatch.Start()
    $dumpRes = Invoke-Native -File 'docker' -Arguments @(
        'exec', $ContainerName,
        'pg_dump', '-U', $DbUser, '-d', $SourceDatabase,
        '--format=custom', '--no-password', '-f', $containerDumpPath
    )
    if ($dumpRes.ExitCode -ne 0) {
        throw ("pg_dump gagal (exit {0}): {1}" -f $dumpRes.ExitCode, $dumpRes.Output)
    }

    $cpOutRes = Invoke-Native -File 'docker' -Arguments @(
        'cp', ("{0}:{1}" -f $ContainerName, $containerDumpPath), $hostDumpPath
    )
    if ($cpOutRes.ExitCode -ne 0) {
        throw ("docker cp keluar gagal (exit {0}): {1}" -f $cpOutRes.ExitCode, $cpOutRes.Output)
    }

    # Hapus file dump sumber di dalam container agar restore diuji dari artefak host
    $null = Invoke-Native -File 'docker' -Arguments @('exec', $ContainerName, 'rm', '-f', $containerDumpPath)
    $dumpWatch.Stop()

    if (-not (Test-Path -LiteralPath $hostDumpPath)) {
        throw ("File dump host tidak ditemukan: {0}" -f $hostDumpPath)
    }
    $dumpInfo = Get-Item -LiteralPath $hostDumpPath
    if ($dumpInfo.Length -le 0) {
        throw ("File dump host kosong (0 byte): {0}" -f $hostDumpPath)
    }
    $dumpHash = (Get-FileHash -Algorithm SHA256 -LiteralPath $hostDumpPath).Hash
    Write-Host ("      Dump OK: {0} ({1} byte, SHA256={2}, {3:F3}s)" -f $hostDumpPath, $dumpInfo.Length, $dumpHash.Substring(0, 16), $dumpWatch.Elapsed.TotalSeconds)

    # -----------------------------------------------------------------------
    # LANGKAH 2 - Buat database sementara unik
    # -----------------------------------------------------------------------
    Write-Host ("[2/4] Membuat DB sementara '{0}'..." -f $tempDb)
    $createRes = Invoke-Native -File 'docker' -Arguments @(
        'exec', $ContainerName,
        'psql', '-U', $DbUser, '-d', 'postgres',
        '-v', 'ON_ERROR_STOP=1', '-tAc', ("CREATE DATABASE {0}" -f $tempDb)
    )
    if ($createRes.ExitCode -ne 0) {
        throw ("CREATE DATABASE {0} gagal (exit {1}): {2}" -f $tempDb, $createRes.ExitCode, $createRes.Output)
    }
    $dbCreated = $true
    Write-Host ("      DB sementara '{0}' berhasil dibuat." -f $tempDb)

    # -----------------------------------------------------------------------
    # LANGKAH 3 - Restore dump dari host ke DB sementara
    # -----------------------------------------------------------------------
    Write-Host ("[3/4] Menjalankan pg_restore ke '{0}'..." -f $tempDb)
    $restoreWatch.Start()
    $cpInRes = Invoke-Native -File 'docker' -Arguments @(
        'cp', $hostDumpPath, ("{0}:{1}" -f $ContainerName, $containerRestorePath)
    )
    if ($cpInRes.ExitCode -ne 0) {
        throw ("docker cp masuk gagal (exit {0}): {1}" -f $cpInRes.ExitCode, $cpInRes.Output)
    }

    $restoreRes = Invoke-Native -File 'docker' -Arguments @(
        'exec', $ContainerName,
        'pg_restore', '-U', $DbUser, '-d', $tempDb,
        '--exit-on-error', '--no-password', $containerRestorePath
    )
    $restoreWatch.Stop()
    if ($restoreRes.ExitCode -ne 0) {
        throw ("pg_restore gagal (exit {0}): {1}" -f $restoreRes.ExitCode, $restoreRes.Output)
    }
    Write-Host ("      Restore OK ({0:F3}s)." -f $restoreWatch.Elapsed.TotalSeconds)

    # -----------------------------------------------------------------------
    # LANGKAH 4 - Verifikasi DB hasil restore (daftar tabel + sampel baris)
    # -----------------------------------------------------------------------
    Write-Host ("[4/4] Memverifikasi isi DB hasil restore '{0}'..." -f $tempDb)
    $verifyWatch.Start()

    $healthRes = Invoke-Native -File 'docker' -Arguments @(
        'exec', $ContainerName,
        'psql', '-U', $DbUser, '-d', $tempDb,
        '-v', 'ON_ERROR_STOP=1', '-tAc', 'SELECT current_database(), uuidv7();'
    )
    if ($healthRes.ExitCode -ne 0) {
        throw ("Verifikasi koneksi/uuidv7() gagal (exit {0}): {1}" -f $healthRes.ExitCode, $healthRes.Output)
    }
    Write-Host ("      Identitas DB & uuidv7(): {0}" -f $healthRes.Output)

    $tablesRes = Invoke-Native -File 'docker' -Arguments @(
        'exec', $ContainerName,
        'psql', '-U', $DbUser, '-d', $tempDb,
        '-v', 'ON_ERROR_STOP=1', '-tAc', "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename;"
    )
    if ($tablesRes.ExitCode -ne 0) {
        throw ("Query daftar tabel gagal (exit {0}): {1}" -f $tablesRes.ExitCode, $tablesRes.Output)
    }

    $tables = @()
    if (-not [string]::IsNullOrWhiteSpace($tablesRes.Output)) {
        $tables = @($tablesRes.Output -split "`r?`n" | Where-Object { -not [string]::IsNullOrWhiteSpace($_) } | ForEach-Object { $_.Trim() })
    }

    Write-Host ("      Jumlah tabel di schema public: {0}" -f $tables.Count)
    if ($tables.Count -eq 0) {
        Write-Host '      Catatan: 0 tabel (database sumber belum dimigrasi; restore struktur & hak akses sukses).'
    }
    else {
        $sampleTables = @($tables | Select-Object -First $SampleTableLimit)
        Write-Host ("      Sampel jumlah baris ({0} dari {1} tabel):" -f $sampleTables.Count, $tables.Count)
        foreach ($tbl in $sampleTables) {
            $escapedTbl = $tbl.Replace('"', '""')
            $countSql = 'SELECT count(*) FROM public."{0}";' -f $escapedTbl
            $cntRes = Invoke-Native -File 'docker' -Arguments @(
                'exec', $ContainerName,
                'psql', '-U', $DbUser, '-d', $tempDb,
                '-v', 'ON_ERROR_STOP=1', '-tAc', $countSql
            )
            if ($cntRes.ExitCode -ne 0) {
                throw ("Query count(*) tabel {0} gagal (exit {1}): {2}" -f $tbl, $cntRes.ExitCode, $cntRes.Output)
            }
            Write-Host ("        - {0} -> {1} baris" -f $tbl, $cntRes.Output)
        }
    }

    $verifyWatch.Stop()
    $totalWatch.Stop()
    $drillSucceeded = $true

    Write-Host ''
    Write-Host '=== RINGKASAN RESTORE DRILL ==='
    Write-Host ("Status          : PASS")
    Write-Host ("DB Sumber       : {0}" -f $SourceDatabase)
    Write-Host ("DB Drill        : {0}" -f $tempDb)
    Write-Host ("Ukuran Dump     : {0} byte" -f $dumpInfo.Length)
    Write-Host ("Jumlah Tabel    : {0}" -f $tables.Count)
    Write-Host ("Durasi Dump     : {0:F3} detik" -f $dumpWatch.Elapsed.TotalSeconds)
    Write-Host ("Durasi Restore  : {0:F3} detik" -f $restoreWatch.Elapsed.TotalSeconds)
    Write-Host ("Durasi Verify   : {0:F3} detik" -f $verifyWatch.Elapsed.TotalSeconds)
    Write-Host ("RTO Total       : {0:F3} detik" -f $totalWatch.Elapsed.TotalSeconds)
}
catch {
    if ($totalWatch.IsRunning) { $totalWatch.Stop() }
    Write-Host ''
    Write-Host ("=== RESTORE DRILL GAGAL ({0:F3} detik) ===" -f $totalWatch.Elapsed.TotalSeconds)
    Write-Host ("Error: {0}" -f $_.Exception.Message)
}
finally {
    Write-Host ''
    Write-Host '[Cleanup] Membersihkan DB sementara dan file dump temp...'
    $cleanupFailed = $false

    if ($dbCreated) {
        $dropRes = Invoke-Native -File 'docker' -Arguments @(
            'exec', $ContainerName,
            'psql', '-U', $DbUser, '-d', 'postgres',
            '-v', 'ON_ERROR_STOP=1', '-tAc', ("DROP DATABASE IF EXISTS {0} WITH (FORCE)" -f $tempDb)
        )
        if ($dropRes.ExitCode -ne 0) {
            Write-Host ("      PERINGATAN: gagal DROP DATABASE {0} - {1}" -f $tempDb, $dropRes.Output)
            $cleanupFailed = $true
        }
        else {
            Write-Host ("      DROP DATABASE {0} selesai." -f $tempDb)
        }
    }

    $rmContainerRes = Invoke-Native -File 'docker' -Arguments @(
        'exec', $ContainerName, 'rm', '-f', $containerDumpPath, $containerRestorePath
    )
    if ($rmContainerRes.ExitCode -ne 0) {
        Write-Host ("      PERINGATAN: gagal hapus temp container - {0}" -f $rmContainerRes.Output)
        $cleanupFailed = $true
    }

    if (Test-Path -LiteralPath $hostDumpPath) {
        try {
            Remove-Item -LiteralPath $hostDumpPath -Force -ErrorAction Stop
            Write-Host ("      File dump temp host dihapus: {0}" -f $hostDumpPath)
        }
        catch {
            Write-Host ("      PERINGATAN: gagal hapus file temp host {0} - {1}" -f $hostDumpPath, $_.Exception.Message)
            $cleanupFailed = $true
        }
    }

    if (-not $cleanupFailed) {
        Write-Host '      Cleanup selesai bersih.'
    }
}

if (-not $drillSucceeded) {
    exit 1
}
exit 0
