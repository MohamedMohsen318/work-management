# Updates Nour's row in docs\status.md (and nothing else).
#
# Safe by design: the old row must match EXACTLY ONCE, otherwise NOTHING is written and the script says why.
# Run it from the project root:
#     powershell -ExecutionPolicy Bypass -File apply-qa-status.ps1
# This file is saved as UTF-8 with a BOM on purpose, so Windows PowerShell reads the Arabic text correctly.

param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'
$path = Join-Path $Root 'docs\status.md'

if (-not (Test-Path -LiteralPath $path)) {
    Write-Host "STOPPED: $path was not found. Run the script from the project root." -ForegroundColor Red
    exit 1
}

$utf8 = New-Object System.Text.UTF8Encoding($false)
$original = [System.IO.File]::ReadAllText($path, $utf8)

$old = 'نور | الاختبارات والأمان | شغال | -'
$new = 'نور | الاختبارات والأمان | الاختبارات والمراجعة الأمنية مكتوبة (حوالي 491 اختبار، ما اتشغلتش عندي) | الفريق: تشغيل apply-qa.ps1 ثم php vendor\bin\phpunit وإرجاع الفشل. التفاصيل: docs/handoff/qa.md'

$hits = [regex]::Matches($original, [regex]::Escape($old)).Count

if ($hits -ne 1) {
    Write-Host "STOPPED: nothing was written. Nour's row matched $hits times (it must match exactly once)." -ForegroundColor Red
    exit 1
}

[System.IO.File]::WriteAllText($path, $original.Replace($old, $new), $utf8)
Write-Host 'Done: Nour''s row in docs\status.md was updated.' -ForegroundColor Green
