# Updates Nour's row in docs\status.md (and nothing else).
#
# Safe by design: the current row must match EXACTLY ONCE (the row apply-permission-matrix-status.ps1 wrote),
# otherwise NOTHING is written and the script says why. Idempotent: if the new row is already there it says so and stops.
# -DryRun shows the result and writes nothing. Run it from the project root:
#     powershell -ExecutionPolicy Bypass -File apply-nour-status.ps1 -DryRun
#     powershell -ExecutionPolicy Bypass -File apply-nour-status.ps1
# Saved as UTF-8 with a BOM on purpose, so Windows PowerShell reads the Arabic text correctly.

param([string]$Root = (Get-Location).Path, [switch]$DryRun)

$ErrorActionPreference = 'Stop'
$path = Join-Path $Root 'docs\status.md'

if (-not (Test-Path -LiteralPath $path)) {
    Write-Host "STOPPED: $path was not found. Run the script from the project root." -ForegroundColor Red
    exit 1
}

$utf8 = New-Object System.Text.UTF8Encoding($false)
$original = [System.IO.File]::ReadAllText($path, $utf8)

$old = 'نور | الاختبارات والأمان | الاختبارات اتطبّقت (1019 أخضر). الجدول اتعتمد واتحوّل لـPermissionActions (9 أدوار، النتايج allow/403/404، كل خلية مختلفة عن اليوم incomplete لحد تسليم صاحبها). بنود أمل وآية وسهير ومنة في docs/qa/permission-work-items.md | الفريق: تشغيل php vendor\bin\phpunit وإرجاع أي fail. أصحاب المناطق: تسليم بنودهم. التفاصيل: docs/handoff/qa.md'
$new = 'نور | الاختبارات والأمان | snapshot 0812: 1280 أخضر، 139 incomplete (133 ماتريكس مستنية T-01..T-06، و6 placeholders: 3 اتقفلوا و3 حقيقية)، 1 risky مجهول. التوقيع مشروط: مش جاهز للنشر على الإنترنت (S-01، و composer audit ما اتشغّلش عندي). الفرز في docs/qa/incomplete-triage.md والتوقيع في docs/qa/qa-signoff.md | الفريق: تشغيل composer audit --locked، وإرسال اسم الـrisky، وتشغيل apply-nour.ps1. أمل وآية وسهير ومنة: تسليم T-01..T-06. المشرف: D-2. التفاصيل: docs/handoff/qa.md'

$newHits = [regex]::Matches($original, [regex]::Escape($new)).Count
$hits = [regex]::Matches($original, [regex]::Escape($old)).Count

if ($newHits -eq 1) {
    Write-Host 'Already applied: Nour''s row is up to date. Nothing to do.' -ForegroundColor Green
    exit 0
}

if ($hits -ne 1) {
    Write-Host "STOPPED: nothing was written. Nour's row matched $hits times (it must match exactly once)." -ForegroundColor Red
    exit 1
}

if ($DryRun) {
    Write-Host 'DRY RUN: the row would be updated. Nothing was written.' -ForegroundColor Yellow
    exit 0
}

[System.IO.File]::WriteAllText($path, $original.Replace($old, $new), $utf8)
Write-Host 'Done: Nour''s row in docs\status.md was updated.' -ForegroundColor Green
