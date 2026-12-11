# Tasks area - automatic escalation of overdue tasks (schedule the hourly job)
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-escalation.ps1
# Every edit must match exactly once; if any edit does not, NOTHING is written.
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function ConvertTo-Eol([string]$s, [string]$eol) { return ($s -replace "`r`n", "`n") -replace "`n", $eol }

$edits = @(
    @{ File = 'routes\console.php'; Regex = $false; Old = @'
use App\Jobs\PruneReadNotifications;
'@; New = @'
use App\Jobs\EscalateOverdueTasks;
use App\Jobs\PruneReadNotifications;
'@ },
    @{ File = 'routes\console.php'; Regex = $false; Old = @'
// Housekeeping

'@; New = @'
// Escalate overdue tasks (see TaskEscalationService for the rules)
Schedule::job(new EscalateOverdueTasks)->hourly()->withoutOverlapping()->onOneServer();

// Housekeeping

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
