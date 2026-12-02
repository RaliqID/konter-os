# E2E shift (HTTP nyata, bukan mock/stub) — membuktikan bug yang dilaporkan pengguna sudah benar.
#
# Skenario (idempoten: state awal dinormalkan dulu):
#   1. Normalkan: tutup shift terbuka yang ada (oleh pemegangnya) supaya mulai dari "tidak ada shift".
#   2. Kasir membuka shift -> 201.
#   3. Owner melihat laci terpakai kasir -> /shifts/current is_mine=false + opened_by.name
#      (DULU: null -> UI berbohong "belum dibuka")
#   4. Owner coba membuka shift di laci yang sama -> 409 + pesan bahasa manusia
#      (DULU: 500 + SQL mentah unique violation)
#   5. Kasir menutup shift miliknya (variance 0) -> 200
#   6. Owner membuka shift baru -> 201 (alur sukses benar-benar jalan)
#   7. Owner melihat shift miliknya -> is_mine=true
#
# Pakai: powershell -ExecutionPolicy Bypass -File scripts\e2e-shift.ps1 `
#          -Backend http://127.0.0.1:4242 -Frontend http://127.0.0.1:4244
param(
    [string]$Backend = 'http://127.0.0.1:4242',
    [string]$Frontend = 'http://127.0.0.1:4244',
    [string]$Password = 'KonterDemo#2026'
)

$ErrorActionPreference = 'Stop'
$base = $Backend.TrimEnd('/')
$origin = $Frontend.TrimEnd('/')

$commonHeaders = @{
    'Accept'  = 'application/json'
    'Referer' = "$origin/"
    'Origin'  = $origin
}

function New-AuthSession {
    param([string]$Email)

    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

    Invoke-WebRequest -Uri "$base/sanctum/csrf-cookie" -WebSession $session -UseBasicParsing -TimeoutSec 15 `
        -Headers $commonHeaders | Out-Null

    $xsrf = ($session.Cookies.GetCookies($base) | Where-Object { $_.Name -eq 'XSRF-TOKEN' }).Value
    if (-not $xsrf) { throw "Cookie XSRF-TOKEN tidak diterima dari $base/sanctum/csrf-cookie." }

    $headers = $commonHeaders.Clone()
    $headers['X-XSRF-TOKEN'] = [System.Net.WebUtility]::UrlDecode($xsrf)

    Invoke-WebRequest -Uri "$base/api/v1/auth/login" -Method POST -WebSession $session -UseBasicParsing `
        -Headers $headers -ContentType 'application/json' `
        -Body (@{ email = $Email; password = $Password } | ConvertTo-Json) | Out-Null

    return @{ Session = $session; Email = $Email }
}

function Invoke-Api {
    param($Context, [string]$Method, [string]$Path, $Body = $null)

    # Token XSRF diambil ulang dari cookie sesi SETIAP panggilan: Laravel meregenerasi
    # sesi saat login, jadi token yang dikunci sebelum login akan basi -> 419.
    $xsrf = ($Context.Session.Cookies.GetCookies($base) | Where-Object { $_.Name -eq 'XSRF-TOKEN' }).Value
    $headers = $commonHeaders.Clone()
    if ($xsrf) { $headers['X-XSRF-TOKEN'] = [System.Net.WebUtility]::UrlDecode($xsrf) }

    try {
        $params = @{
            Uri             = "$base$Path"
            Method          = $Method
            WebSession      = $Context.Session
            UseBasicParsing = $true
            Headers         = $headers
            TimeoutSec      = 20
        }

        if ($null -ne $Body) {
            $params['ContentType'] = 'application/json'
            $params['Body'] = ($Body | ConvertTo-Json -Depth 6)
        }

        $response = Invoke-WebRequest @params
        return @{ Status = [int]$response.StatusCode; Body = ($response.Content | ConvertFrom-Json); Raw = $response.Content }
    }
    catch {
        $status = 0
        $raw = $null
        $parsed = $null

        if ($_.Exception.Response) { $status = [int]$_.Exception.Response.StatusCode }

        # PS 5.1: ErrorDetails kadang kosong; baca langsung stream respons error.
        try {
            $stream = $_.Exception.Response.GetResponseStream()
            if ($stream) {
                $reader = New-Object System.IO.StreamReader($stream)
                $raw = $reader.ReadToEnd()
                $reader.Dispose()
            }
        }
        catch { $raw = $null }

        if ([string]::IsNullOrWhiteSpace($raw) -and $_.ErrorDetails) { $raw = $_.ErrorDetails.Message }
        if (-not [string]::IsNullOrWhiteSpace($raw)) {
            try { $parsed = $raw | ConvertFrom-Json } catch { $parsed = $raw }
        }

        return @{ Status = $status; Body = $parsed; Raw = $raw }
    }
}

$results = @()
function Assert-That {
    param([string]$Name, [bool]$Condition, [string]$Detail = '')
    $script:results += [pscustomobject]@{ Test = $Name; Pass = $Condition; Detail = $Detail }
}

$owner = New-AuthSession -Email 'owner@demo.konter.local'
$kasir = New-AuthSession -Email 'kasir@demo.konter.local'

$ownerId = [string](Invoke-Api -Context $owner -Method GET -Path '/api/v1/auth/me').Body.data.id
$kasirId = [string](Invoke-Api -Context $kasir -Method GET -Path '/api/v1/auth/me').Body.data.id

# --- 0. Normalkan state: pastikan TIDAK ada shift terbuka -------------------
foreach ($ctx in @($owner, $kasir)) {
    $open = Invoke-Api -Context $ctx -Method GET -Path '/api/v1/shifts/current'
    if ($null -ne $open.Body.data) {
        $closer = if ([string]$open.Body.data.opened_by.id -eq $kasirId) { $kasir } else { $owner }
        $closed = Invoke-Api -Context $closer -Method POST -Path "/api/v1/shifts/$($open.Body.data.id)/close" -Body @{
            cash_counted = [string]$open.Body.data.expected_cash
        }
        if ($closed.Status -ne 200) {
            Write-Output "PERINGATAN: gagal menormalkan state (close status=$($closed.Status), raw=$($closed.Raw))"
        }
    }
}

# --- 1. Kasir membuka shift -------------------------------------------------
$kasirOpen = Invoke-Api -Context $kasir -Method POST -Path '/api/v1/shifts' -Body @{ opening_float = '200000.00' }
Assert-That 'kasir membuka shift -> 201' ($kasirOpen.Status -eq 201) "status=$($kasirOpen.Status) raw=$($kasirOpen.Raw)"

# --- 2. Owner melihat laci terpakai kasir ----------------------------------
$currentOwner = Invoke-Api -Context $owner -Method GET -Path '/api/v1/shifts/current'
$seenBody = $currentOwner.Body.data
$seesShift = ($currentOwner.Status -eq 200) -and ($null -ne $seenBody)

Assert-That 'owner melihat shift pada laci (DULU: null)' $seesShift "status=$($currentOwner.Status)"
Assert-That 'is_mine=false untuk owner (shift kasir)' ($seesShift -and $seenBody.is_mine -eq $false) "is_mine=$($seenBody.is_mine)"
Assert-That 'opened_by.name terisi' ($seesShift -and -not [string]::IsNullOrWhiteSpace([string]$seenBody.opened_by.name)) "opened_by=$($seenBody.opened_by.name)"

$holderShiftId = if ($seesShift) { [string]$seenBody.id } else { '' }
$holderIsKasir = if ($seesShift) { [string]$seenBody.opened_by.id -eq $kasirId } else { $false }

# --- 3. Owner gagal buka di laci terpakai: 409 + pesan manusia -------------
$conflict = Invoke-Api -Context $owner -Method POST -Path '/api/v1/shifts' -Body @{ opening_float = '200000.00' }
$conflictMessage = if ($conflict.Body -and $conflict.Body.message) { [string]$conflict.Body.message } else { '' }

Assert-That 'buka di laci terpakai -> 409 (DULU: 500)' ($conflict.Status -eq 409) "status=$($conflict.Status) raw=$($conflict.Raw)"
Assert-That 'pesan 409 bahasa manusia' ($conflictMessage -match 'sedang dipakai shift oleh') "message=$conflictMessage"
Assert-That 'pesan 409 tidak bocorkan SQL' (-not ($conflictMessage -match 'SQLSTATE|uq_cash_shifts|INSERT')) "message=$conflictMessage"

# --- 4. Kasir menutup shift (variance 0) -----------------------------------
if ($holderShiftId -ne '' -and $holderIsKasir) {
    $closed = Invoke-Api -Context $kasir -Method POST -Path "/api/v1/shifts/$holderShiftId/close" -Body @{
        cash_counted = [string]$seenBody.expected_cash
    }
    Assert-That 'kasir menutup shift (variance 0)' ($closed.Status -eq 200) "status=$($closed.Status) raw=$($closed.Raw)"
}
else {
    Assert-That 'kasir menutup shift (variance 0)' $false "prasyarat gagal: holder_is_kasir=$holderIsKasir shift='$holderShiftId'"
}

# --- 5. Owner membuka shift baru: 201 --------------------------------------
$ownerOpen = Invoke-Api -Context $owner -Method POST -Path '/api/v1/shifts' -Body @{ opening_float = '200000.00' }
Assert-That 'owner membuka shift baru -> 201' ($ownerOpen.Status -eq 201) "status=$($ownerOpen.Status) raw=$($ownerOpen.Raw)"

# --- 6. Owner melihat shift miliknya: is_mine=true -------------------------
$currentOwner2 = Invoke-Api -Context $owner -Method GET -Path '/api/v1/shifts/current'
$mineNow = ($currentOwner2.Status -eq 200) -and ($null -ne $currentOwner2.Body.data) -and ($currentOwner2.Body.data.is_mine -eq $true)
Assert-That 'owner melihat shift miliknya (is_mine=true)' $mineNow "status=$($currentOwner2.Status) is_mine=$($currentOwner2.Body.data.is_mine)"

# --- Ringkasan -------------------------------------------------------------
$failed = @($results | Where-Object { -not $_.Pass })

$results | ForEach-Object {
    $tag = if ($_.Pass) { 'PASS' } else { 'FAIL' }
    Write-Output ("{0} {1} :: {2}" -f $tag, $_.Test, $_.Detail)
}

Write-Output ''
Write-Output ("Ringkasan E2E shift: PASS={0} FAIL={1}" -f ($results.Count - $failed.Count), $failed.Count)

if ($failed.Count -gt 0) { exit 1 }
exit 0