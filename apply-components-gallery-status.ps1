# apply-components-gallery-status.ps1
# Updates Karima's single line in docs/status.md. The old line must match exactly once, otherwise nothing is written.
param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'
$path = Join-Path $Root 'docs/status.md'
if (-not (Test-Path -LiteralPath $path)) { Write-Host "STOP: $path not found. Nothing written." -ForegroundColor Red; exit 1 }

$old = 'كريمة | Components | شغالة | -'
$new = 'كريمة | Components | معرض المكوّنات (/components) جاهز للمراجعة، الاختبارات لسه ما اتشغّلتش | تسجيل routes/components.php في bootstrap/app.php وتشغيل phpunit'

$utf8 = New-Object System.Text.UTF8Encoding($false)
$text = [System.IO.File]::ReadAllText($path, $utf8)

$count = 0
$index = 0
while (($index = $text.IndexOf($old, $index, [System.StringComparison]::Ordinal)) -ge 0) { $count++; $index += $old.Length }

if ($count -ne 1) {
  Write-Host "STOP: the old line matched $count times (expected exactly 1). Nothing written." -ForegroundColor Red
  exit 1
}

$updated = $text.Replace($old, $new)
[System.IO.File]::WriteAllText($path, $updated, $utf8)
Write-Host 'docs/status.md updated (1 line).' -ForegroundColor Green
