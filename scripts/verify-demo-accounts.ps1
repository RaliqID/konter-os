# Verifikasi akun demo lewat HTTP nyata (bukan klaim).
#
# Alur yang diuji: ambil cookie CSRF -> login -> /auth/me -> endpoint fitur.
# Sanctum mode SPA hanya menganggap request "stateful" kalau domain pemanggil ada di
# SANCTUM_STATEFUL_DOMAINS. Karena itu Referer/Origin HARUS memakai origin frontend
# yang benar-benar dipakai launcher (port bisa berbeda di tiap mesin), bukan angka tetap.
#
# Contoh:
#   powershell -ExecutionPolicy Bypass -File scripts\verify-demo-accounts.ps1 `
#       -Backend http://127.0.0.1:4242 -Frontend http://127.0.0.1:4244
param(
    [string]$Backend = 'http://127.0.0.1:4242',
    [string]$Frontend = 'http://127.0.0.1:4244',
    [string]$Password = 'KonterDemo#2026'
)

$ErrorActionPreference = 'Stop'
$base = $Backend.TrimEnd('/')
$origin = $Frontend.TrimEnd('/')

$accounts = @(
    @{ Email = 'owner@demo.konter.local'; Role = 'owner' },
    @{ Email = 'manager@demo.konter.local'; Role = 'manager' },
    @{ Email = 'kasir@demo.konter.local'; Role = 'kasir' },
    @{ Email = 'staff@demo.konter.local'; Role = 'staff' }
)

$commonHeaders = @{
    'Accept'  = 'application/json'
    'Referer' = "$origin/"
    'Origin'  = $origin
}

function New-AuthenticatedSession {
    param([string]$Email)

    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession

    Invoke-WebRequest -Uri "$base/sanctum/csrf-cookie" -WebSession $session -UseBasicParsing -TimeoutSec 10 `
        -Headers $commonHeaders | Out-Null

    $xsrfCookie = ($session.Cookies.GetCookies($base) | Where-Object { $_.Name -eq 'XSRF-TOKEN' }).Value

    if (-not $xsrfCookie) {
        throw "Cookie XSRF-TOKEN tidak diterima dari $base/sanctum/csrf-cookie."
    }

    $headers = $commonHeaders.Clone()
    $headers['X-XSRF-TOKEN'] = [System.Net.WebUtility]::UrlDecode($xsrfCookie)

    $login = Invoke-WebRequest -Uri "$base/api/v1/auth/login" -Method POST -WebSession $session -UseBasicParsing `
        -Headers $headers -ContentType 'application/json' `
        -Body (@{ email = $Email; password = $Password } | ConvertTo-Json)

    return @{ Session = $session; Headers = $headers; LoginStatus = [int]$login.StatusCode }
}

function Invoke-Api {
    param($Context, [string]$Method, [string]$Path)

    try {
        $response = Invoke-WebRequest -Uri "$base$Path" -Method $Method -WebSession $Context.Session `
            -UseBasicParsing -TimeoutSec 15 -Headers $Context.Headers
        return @{ Status = [int]$response.StatusCode; Body = ($response.Content | ConvertFrom-Json) }
    }
    catch {
        $status = 0
        if ($_.Exception.Response) {
            $status = [int]$_.Exception.Response.StatusCode
        }
        return @{ Status = $status; Body = $null }
    }
}

$results = @()

foreach ($account in $accounts) {
    try {
        $context = New-AuthenticatedSession -Email $account.Email
    }
    catch {
        $results += [pscustomobject]@{ email = $account.Email; login = 'ERR'; me = '-'; extra = $_.Exception.Message }
        continue
    }

    $me = Invoke-Api -Context $context -Method GET -Path '/api/v1/auth/me'
    $roleText = '-'
    if ($me.Body -and $me.Body.data -and $me.Body.data.roles) {
        $roleText = ($me.Body.data.roles -join ',')
    }

    $extra = ''

    if ($account.Role -in @('owner', 'manager')) {
        $dashboard = Invoke-Api -Context $context -Method GET -Path '/api/v1/dashboard/summary'
        $extra = "dashboard=$($dashboard.Status)"

        if ($dashboard.Status -eq 200 -and $dashboard.Body.data) {
            $extra += " revenue=$($dashboard.Body.data.revenue) profit=$($dashboard.Body.data.profit) piutang=$($dashboard.Body.data.receivables_due) transaksi=$($dashboard.Body.data.transaction_count)"
        }
    }

    if ($account.Role -eq 'kasir') {
        $shift = Invoke-Api -Context $context -Method GET -Path '/api/v1/shifts/current'
        $state = if ($null -eq $shift.Body.data) { 'null' } else { "$($shift.Body.data.status)/float=$($shift.Body.data.opening_float)/expected=$($shift.Body.data.expected_cash)" }
        $extra = "shift=$($shift.Status) $state"
    }

    $results += [pscustomobject]@{
        email = $account.Email
        login = $context.LoginStatus
        me    = "$($me.Status) role=$roleText"
        extra = $extra
    }
}

$results | Format-Table -AutoSize | Out-String -Width 200
