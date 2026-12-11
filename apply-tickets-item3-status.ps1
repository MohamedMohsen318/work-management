# apply-tickets-item3-status.ps1
# Tickets item 3: updates the tickets line in docs/status.md
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-tickets-item3-status.ps1
# Every edit must match EXACTLY once. If a single one does not, NOTHING is written and the failing edits are listed.
param([string]$Root = (Get-Location).Path)
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

$edits = @(
    @{ File = 'docs/status.md'; Mode = 'literal';
       Old = @'
أمل | التذاكر | بند 2 (Draft وArchived) اتكتب وبانتظار تشغيل phpunit، وبعده بند 3 | تشغيل phpunit عندكم وترجمة الحالتين
'@
       New = @'
أمل | التذاكر | بند 2 اتطبّق (23 اختبار عدّوا). بند 3 (جدول التوزيع وكارت الصحة) جاهز للمراجعة وما اتشغّلش عندي (مفيش PHP): DELIVERY-tickets-item3.md وdocs/handoff/tickets.md | تسجيل routes/tickets.php في bootstrap/app.php وتشغيل php vendor\bin\phpunit وقرارين في DELIVERY-tickets-item3.md
'@
    }

)

$files = @{}
$errors = @()
$index = 0

foreach ($e in $edits) {
    $index++
    $path = Join-Path $Root $e.File
    if (-not $files.ContainsKey($e.File)) {
        if (-not (Test-Path -LiteralPath $path)) { $errors += "[$index] missing file: $($e.File)"; continue }
        $files[$e.File] = [System.IO.File]::ReadAllText($path, $utf8)
    }
    $text = $files[$e.File]
    $new = $e.New -replace "`r`n", "`n"
    $start = -1
    $length = 0
    $count = 0

    if ($e.Mode -eq 'literal') {
        $i = 0
        while (($i = $text.IndexOf($e.Old, $i, [System.StringComparison]::Ordinal)) -ge 0) {
            if ($count -eq 0) { $start = $i; $length = $e.Old.Length }
            $count++
            $i += $e.Old.Length
        }
    } else {
        $found = [regex]::Matches($text, $e.Old)
        $count = $found.Count
        if ($count -ge 1) { $start = $found[0].Index; $length = $found[0].Length }
    }

    if ($count -ne 1) {
        $short = if ($e.Old.Length -gt 70) { $e.Old.Substring(0, 70) } else { $e.Old }
        $errors += "[$index] $($e.File): matched $count times (expected 1): $short"
        continue
    }

    $files[$e.File] = $text.Substring(0, $start) + $new + $text.Substring($start + $length)
}

if ($errors.Count -gt 0) {
    Write-Host 'NOTHING was written. These edits did not match exactly once:' -ForegroundColor Red
    $errors | ForEach-Object { Write-Host "  $_" -ForegroundColor Red }
    exit 1
}

foreach ($name in $files.Keys) {
    [System.IO.File]::WriteAllText((Join-Path $Root $name), $files[$name], $utf8)
    Write-Host "updated $name"
}
Write-Host "Done: $($edits.Count) edits on $($files.Count) files." -ForegroundColor Green
