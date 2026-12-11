# apply-soheir-status.ps1 - Soheir: updates her row in docs/status.md only. Idempotent, supports -DryRun.
#   powershell -ExecutionPolicy Bypass -File .\apply-soheir-status.ps1 -DryRun
#   powershell -ExecutionPolicy Bypass -File .\apply-soheir-status.ps1

param([string]$Root = (Get-Location).Path, [switch]$DryRun)

$edits = @(
    @{ Path = 'docs\status.md'; Kind = 'replace'; Old = @'
سهير | السبرنتات | بند 7 مقفول (485 أخضر). (أ) و(ب) و(د) موجودين في الـsnapshot ومغطّيين باختبارات Feature، وأضفت SprintRequestRulesTest (Unit، 13 اختبار) وما اتشغّلش. (ج) و(هـ) موثقين لحد ما يبقى فيه حذف سبرنت. بنود Nour (S-1 لـS-4) لسه ما اتبدأتش. التفاصيل: docs/handoff/sprints.md | نتيجة phpunit لـSprintRequestRulesTest، وتكليف بنود Nour لو مطلوبة
'@; New = @'
سهير | السبرنتات | الـ28 خلية بتاعتي (backlog.index وsprints.index/show/edit/update/activate/complete/cancel) اتبنت: scope الفريق (visibleTo) و404 من route binding زي المهام، وSprintPolicy للعميل 403. بانتظار php vendor\bin\phpunit (المتوقع: الـ28 تخضر، والـincomplete ينزل 28). طلبات لأصحاب ملفات مشتركة في docs/handoff/sprints.md | نتيجة phpunit، وإضافة visibleTo في SearchService وLookupService وOverviewService من أصحابهم
'@ }
)

$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function Read-Source([string]$full) {
    $bytes = [System.IO.File]::ReadAllBytes($full)
    $bom = ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF)
    $text = [System.Text.Encoding]::UTF8.GetString($bytes)
    if ($bom) { $text = $text.Substring(1) }
    return @{ Full = $full; Text = $text; Bom = $bom; Changed = $false }
}

function Count-Of([string]$text, [string]$part) {
    return ([regex]::Matches($text, [regex]::Escape($part))).Count
}

$files = [ordered]@{}
$problems = 0
$pending = 0
$applied = 0

foreach ($e in $edits) {
    $full = Join-Path $Root $e.Path
    if (-not $files.Contains($e.Path)) {
        if (-not (Test-Path -LiteralPath $full)) {
            Write-Host "MISSING  $($e.Path)" -ForegroundColor Red
            $problems++
            continue
        }
        $files[$e.Path] = Read-Source $full
    }

    $f = $files[$e.Path]
    $nl = if ($f.Text.Contains("`r`n")) { "`r`n" } else { "`n" }
    $old = ($e.Old.TrimEnd("`r", "`n")) -replace "`r?`n", $nl
    $new = ($e.New.TrimEnd("`r", "`n")) -replace "`r?`n", $nl
    $nOld = Count-Of $f.Text $old
    $nNew = Count-Of $f.Text $new
    $label = ($e.Old.Split("`n")[0]).Trim()
    if ($label.Length -gt 70) { $label = $label.Substring(0, 70) }

    $state = switch ($e.Kind) {
        'add'     { if ($nNew -eq 1) { 'applied' } elseif ($nNew -eq 0 -and $nOld -eq 1) { 'pending' } else { 'error' } }
        'remove'  { if ($nOld -eq 1) { 'pending' } elseif ($nOld -eq 0 -and $nNew -ge 1) { 'applied' } else { 'error' } }
        default   { if ($nOld -eq 1 -and $nNew -eq 0) { 'pending' } elseif ($nOld -eq 0 -and $nNew -eq 1) { 'applied' } else { 'error' } }
    }

    switch ($state) {
        'applied' { Write-Host "already applied  $($e.Path): $label" -ForegroundColor DarkGray; $applied++ }
        'pending' {
            Write-Host "will apply       $($e.Path): $label" -ForegroundColor Yellow
            $pending++
            if (-not $DryRun) { $f.Text = $f.Text.Replace($old, $new); $f.Changed = $true }
        }
        default {
            Write-Host "NO MATCH         $($e.Path): $label (old x$nOld, new x$nNew)" -ForegroundColor Red
            $problems++
        }
    }
}

if ($problems -gt 0) {
    Write-Host "$problems problem(s). Nothing was written." -ForegroundColor Red
    exit 1
}

if ($DryRun) {
    Write-Host "Dry run: $pending to apply, $applied already applied. Nothing was written." -ForegroundColor Cyan
    exit 0
}

foreach ($path in $files.Keys) {
    $f = $files[$path]
    if ($f.Changed) {
        [System.IO.File]::WriteAllText($f.Full, $f.Text, (New-Object System.Text.UTF8Encoding($f.Bom)))
        Write-Host "written: $path" -ForegroundColor Green
    }
}

Write-Host "Done: $pending applied, $applied already applied." -ForegroundColor Cyan
