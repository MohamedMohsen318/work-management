# Updates Nour's row in docs\status.md (and nothing else).
#
# Safe by design: the current row (the one apply-permission-target-status.ps1 wrote) must match EXACTLY ONCE,
# otherwise NOTHING is written and the script says why.
# Run it from the project root:
#     powershell -ExecutionPolicy Bypass -File apply-permission-matrix-status.ps1
# Saved as UTF-8 with a BOM on purpose, so Windows PowerShell reads the Arabic text correctly.

param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'
$path = Join-Path $Root 'docs\status.md'

if (-not (Test-Path -LiteralPath $path)) {
    Write-Host "STOPPED: $path was not found. Run the script from the project root." -ForegroundColor Red
    exit 1
}

$utf8 = New-Object System.Text.UTF8Encoding($false)
$original = [System.IO.File]::ReadAllText($path, $utf8)

$old = 'نور | الاختبارات والأمان | الاختبارات اتطبّقت (1019 أخضر، 3937 assertion). مصفوفة الصلاحيات المستهدفة مكتوبة في docs/qa/permission-target.md، ولا تيستات جديدة قبل اعتمادها | الفريق: الرد على D-1 إلى D-5 (المشرف على D-1/D-2). التفاصيل: docs/handoff/qa.md'
$new = 'نور | الاختبارات والأمان | الاختبارات اتطبّقت (1019 أخضر). الجدول اتعتمد واتحوّل لـPermissionActions (9 أدوار، النتايج allow/403/404، كل خلية مختلفة عن اليوم incomplete لحد تسليم صاحبها). بنود أمل وآية وسهير ومنة في docs/qa/permission-work-items.md | الفريق: تشغيل php vendor\bin\phpunit وإرجاع أي fail. أصحاب المناطق: تسليم بنودهم. التفاصيل: docs/handoff/qa.md'

$hits = [regex]::Matches($original, [regex]::Escape($old)).Count

if ($hits -ne 1) {
    Write-Host "STOPPED: nothing was written. Nour's row matched $hits times (it must match exactly once)." -ForegroundColor Red
    exit 1
}

[System.IO.File]::WriteAllText($path, $original.Replace($old, $new), $utf8)
Write-Host 'Done: Nour''s row in docs\status.md was updated.' -ForegroundColor Green
