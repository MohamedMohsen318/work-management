# apply-sprints-b7.ps1  (سهير - السبرنتات - بند 7)
# يعدّل ملفين موجودين فقط، وكل تعديل لازم يطابق مرة واحدة بالظبط، وإلا مفيش أي كتابة.
# التشغيل من جذر المشروع:  powershell -ExecutionPolicy Bypass -File .\apply-sprints-b7.ps1
param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'

$formOld = @'
<ul class="list-disc ps-5 space-y-1 text-gray-700"><li>{{ __('ui.sprints.rule_one_active') }}</li><li>{{ __('ui.sprints.rule_dates') }}</li><li>{{ __('ui.sprints.rule_overlap') }}</li></ul></div>
'@

$statusOld = @'
سهير | السبرنتات | سبيكة معتمدة ومقفولة | زيب المشروع
'@

$statusNew = @'
سهير | السبرنتات | بند 7 (أمثلة مقبولة ومرفوضة لفورم السبرنت) جاهز للمراجعة، بانتظار php vendor\bin\phpunit. التفاصيل: docs/handoff/sprints.md | نتيجة phpunit + قرارات docs/handoff/sprints.md
'@

$edits = @(
    @{ Path = 'resources\views\sprints\_form.blade.php'; Old = $formOld; NewTail = "@unless (`$sprint)@include('sprints._examples')@endunless" },
    @{ Path = 'docs\status.md'; Old = $statusOld; New = $statusNew }
)

$utf8 = New-Object System.Text.UTF8Encoding($false)
$plan = @()

foreach ($e in $edits) {
    $full = Join-Path $Root $e.Path
    if (-not (Test-Path -LiteralPath $full)) { Write-Host "ملف مش موجود: $($e.Path)" -ForegroundColor Red; exit 1 }

    $bytes = [System.IO.File]::ReadAllBytes($full)
    $hasBom = ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF)
    $text = [System.Text.Encoding]::UTF8.GetString($bytes)
    if ($hasBom) { $text = $text.Substring(1) }

    $old = $e.Old.TrimEnd("`r", "`n")
    $count = ([regex]::Matches($text, [regex]::Escape($old))).Count
    if ($count -ne 1) {
        Write-Host "التعديل على $($e.Path) طابق $count مرة (المطلوب مرة واحدة). مفيش أي كتابة." -ForegroundColor Red
        exit 1
    }

    $nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
    if ($e.ContainsKey('NewTail')) { $new = $old + $nl + '    ' + $e.NewTail } else { $new = $e.New.TrimEnd("`r", "`n") }

    $plan += @{ Full = $full; Text = $text.Replace($old, $new); Bom = $hasBom; Path = $e.Path }
}

foreach ($p in $plan) {
    $enc = New-Object System.Text.UTF8Encoding($p.Bom)
    [System.IO.File]::WriteAllText($p.Full, $p.Text, $enc)
    Write-Host "اتعدّل: $($p.Path)" -ForegroundColor Green
}
