# Generate ikon PWA KONTER OS (PNG nyata, deterministik).
# Alasan: Chrome/Edge mensyaratkan ikon 192 dan 512 px untuk memasang PWA.
# Jalankan ulang kapan pun ikon perlu dibuat ulang: powershell -File scripts/generate-pwa-icons.ps1
Add-Type -AssemblyName System.Drawing

$root = Split-Path -Parent $PSScriptRoot
$outDir = Join-Path $root 'frontend\public\icons'
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

$brand = [System.Drawing.ColorTranslator]::FromHtml('#0e6e64')
$ink = [System.Drawing.ColorTranslator]::FromHtml('#f7f8f7')

function New-KonterIcon {
    param(
        [int]$Size,
        [string]$FileName,
        [double]$PaddingRatio
    )

    $bitmap = New-Object System.Drawing.Bitmap($Size, $Size)
    $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
    $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $graphics.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit

    $graphics.Clear($brand)

    $padding = [int]([math]::Round($Size * $PaddingRatio))
    $content = $Size - ($padding * 2)

    # Huruf "K" sebagai tanda KONTER, digambar sebagai garis tebal supaya tetap
    # terbaca di ukuran 48 px tanpa bergantung pada font sistem.
    $pen = New-Object System.Drawing.Pen($ink, [float]($content * 0.12))
    $pen.StartCap = [System.Drawing.Drawing2D.LineCap]::Round
    $pen.EndCap = [System.Drawing.Drawing2D.LineCap]::Round

    $left = [float]($padding + $content * 0.22)
    $top = [float]($padding + $content * 0.14)
    $bottom = [float]($padding + $content * 0.86)
    $graphics.DrawLine($pen, $left, $top, $left, $bottom)

    $armTop = [float]($padding + $content * 0.30)
    $armBottom = [float]($padding + $content * 0.70)
    $kneeX = [float]($padding + $content * 0.62)
    $kneeY = [float]($padding + $content * 0.50)
    $graphics.DrawLine($pen, $left, [float]($padding + $content * 0.52), $kneeX, $armTop)
    $graphics.DrawLine($pen, $left, [float]($padding + $content * 0.52), $kneeX, $armBottom)

    $target = Join-Path $outDir $FileName
    $bitmap.Save($target, [System.Drawing.Imaging.ImageFormat]::Png)

    $pen.Dispose()
    $graphics.Dispose()
    $bitmap.Dispose()

    Write-Host ("ikon ditulis: {0} ({1}x{1})" -f $target, $Size)
}

# Ikon "any": huruf menempel wajar.
New-KonterIcon -Size 192 -FileName 'icon-192.png' -PaddingRatio 0.06
New-KonterIcon -Size 512 -FileName 'icon-512.png' -PaddingRatio 0.06

# Ikon maskable: area aman 80% (padding 10%) supaya tidak terpotong bentuk OS.
New-KonterIcon -Size 512 -FileName 'icon-maskable-512.png' -PaddingRatio 0.14

Write-Host 'selesai.'