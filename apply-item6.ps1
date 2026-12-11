# Tasks area - item 6: move a stalled (blocked) task to another sprint or back to the backlog
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-item6.ps1
# Every edit must match exactly once; if any edit does not, NOTHING is written.
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function ConvertTo-Eol([string]$s, [string]$eol) { return ($s -replace "`r`n", "`n") -replace "`n", $eol }

$edits = @(
    @{ File = 'app\Policies\TaskPolicy.php'; Regex = $false; Old = @'
    public function comment(User $user, Task $task): bool
'@; New = @'
    /** Moving a stalled task to another sprint (or back to the backlog) is a planning decision: same people as the backlog. */
    public function moveStalled(User $user, Task $task): bool
    {
        return $user->canManageProjects();
    }

    public function comment(User $user, Task $task): bool
'@ },
    @{ File = 'app\Services\TaskService.php'; Regex = $false; Old = @'
use App\Exceptions\TeamMismatchException;
'@; New = @'
use App\Exceptions\TaskStateException;
use App\Exceptions\TeamMismatchException;
'@ },
    @{ File = 'app\Services\TaskService.php'; Regex = $false; Old = @'
    /** "Mark as complete": finishes the task and ticks every checklist item. */
'@; New = @'
    /**
     * Moves a stalled task (blocked, inside a sprint) to another sprint, or back to the backlog when $destination is null.
     * The move itself is update(['sprint_id' => ...]): same team / open sprint rules, same moved_to_sprint / moved_to_backlog log.
     * The status stays "Blocked".
     */
    public function moveStalled(Task $task, ?Sprint $destination, User $actor): Task
    {
        return DB::transaction(function () use ($task, $destination, $actor): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->getKey());

            if ($locked->status !== TaskStatus::Blocked || $locked->sprint_id === null) {
                throw TaskStateException::notStalled($locked->reference);
            }

            if ($destination !== null && $destination->id === $locked->sprint_id) {
                throw SprintStateException::invalidDestination();
            }

            return $this->update($locked, ['sprint_id' => $destination?->id], $actor);
        });
    }

    /** "Mark as complete": finishes the task and ticks every checklist item. */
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
