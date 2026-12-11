# Status: item 5 delivered
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-item5-status.ps1
# Every edit must match exactly once; if any edit does not, NOTHING is written.
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function ConvertTo-Eol([string]$s, [string]$eol) { return ($s -replace "`r`n", "`n") -replace "`n", $eol }

$edits = @(
    @{ File = 'docs\status.md'; Regex = $true; Old = @'
^آخر تحديث:[^\r\n]*
'@; New = @'
آخر تحديث: 11 ديسمبر 2026
'@ },
    @{ File = 'docs\status.md'; Regex = $true; Old = @'
^آية \| المهام \|[^\r\n]*
'@; New = @'
آية | المهام | اتسلّمت 5 زيبات (item6 وitem5 وescalation وattachments وcompletion) والكود كله ما اتشغّلش عندي. محتاجة نتيجة phpunit عندكم (docs/handoff/tasks.md) | تسجيل routes/tasks.php وترجمة draft ونتيجة الاختبارات
'@ },
    @{ File = 'docs\backlog.md'; Regex = $true; Old = @'
^(\| 5 \|[^\r\n]*\| )(?:todo|review)( \|[^\r\n]*)
'@; New = @'
{1}review{2}
'@ },
    @{ File = 'docs\backlog.md'; Regex = $true; Old = @'
^(\| 13 \|[^\r\n]*)(?=\r?\n(?!\| 14 \|))
'@; New = @'
{1}
| 14 | قرار Draft في Overview والتقارير والبحث | 33 | todo | Draft محسوب "مفتوح" في الـOverview، و`ReportService::taskStatusDistribution` بيمشي على `TaskStatus::cases()` فهيظهر صف Draft جديد. قرروا: يفضل مفتوح ولا يتشال من الملخصات؟ (من آية، شوف `docs/handoff/tasks.md`) |
'@ }
)

$work = [ordered]@{}
$eols = @{}
$i = 0
foreach ($e in $edits) {
    $i++
    $path = Join-Path (Get-Location) $e.File
    if (-not (Test-Path $path)) { Write-Host "STOPPED: file not found: $($e.File). Nothing was written."; exit 1 }
    if (-not $work.Contains($path)) {
        $raw = [System.IO.File]::ReadAllText($path, $utf8)
        $work[$path] = $raw
        $eols[$path] = $(if ($raw.Contains("`r`n")) { "`r`n" } else { "`n" })
    }
    if ($e.Regex) {
        $rx = New-Object System.Text.RegularExpressions.Regex($e.Old, [System.Text.RegularExpressions.RegexOptions]::Multiline)
        $ms = $rx.Matches($work[$path])
        if ($ms.Count -ne 1) {
            Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 regex match, found $($ms.Count). Nothing was written."
            exit 1
        }
        $m = $ms[0]
        $rep = $e.New
        for ($g = 1; $g -lt $m.Groups.Count; $g++) { $rep = $rep.Replace('{' + $g + '}', $m.Groups[$g].Value) }
        $rep = ConvertTo-Eol $rep $eols[$path]
        $work[$path] = $work[$path].Substring(0, $m.Index) + $rep + $work[$path].Substring($m.Index + $m.Length)
        continue
    }
    $old = ConvertTo-Eol $e.Old $eols[$path]
    $new = ConvertTo-Eol $e.New $eols[$path]
    $count = ([regex]::Matches($work[$path], [regex]::Escape($old))).Count
    if ($count -ne 1) {
        Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 match, found $count. Nothing was written."
        exit 1
    }
    $work[$path] = $work[$path].Replace($old, $new)
}

foreach ($path in $work.Keys) { [System.IO.File]::WriteAllText($path, $work[$path], $utf8) }
Write-Host "OK: $($edits.Count) edit(s) applied to $($work.Count) file(s)."
