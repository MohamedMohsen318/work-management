# Tasks area - item 5: Draft status, transition guard, points
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-item5.ps1
# Every edit must match exactly once; if any edit does not, NOTHING is written.
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function ConvertTo-Eol([string]$s, [string]$eol) { return ($s -replace "`r`n", "`n") -replace "`n", $eol }

$edits = @(
    @{ File = 'app\Enums\TaskStatus.php'; Regex = $false; Old = @'
    case ToDo = 'to_do';
'@; New = @'
    case Draft = 'draft';
    case ToDo = 'to_do';
'@ },
    @{ File = 'app\Enums\TaskStatus.php'; Regex = $false; Old = @'
    public function isOpen(): bool
    {
        return ! $this->isFinished();
    }
'@; New = @'
    public function isOpen(): bool
    {
        return ! $this->isFinished();
    }

    /**
     * The status machine, same pattern as TicketStatus. A draft can only be published (To Do) or cancelled and nothing
     * ever moves back into Draft. Completed / Cancelled are reachable from every open status; finished tasks can be reopened.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        $open = [self::ToDo, self::InProgress, self::ReadyForReview, self::Blocked];

        $targets = match ($this) {
            self::Draft => [self::ToDo, self::Cancelled],
            self::ToDo, self::InProgress, self::ReadyForReview, self::Blocked => [...$open, self::Completed, self::Cancelled],
            self::Completed => [self::ToDo, self::InProgress, self::ReadyForReview],
            self::Cancelled => [self::ToDo],
        };

        return array_values(array_filter($targets, fn (self $status): bool => $status !== $this));
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
'@ },
    @{ File = 'app\Services\TaskService.php'; Regex = $false; Old = @'
use App\Exceptions\SprintStateException;
'@; New = @'
use App\Exceptions\InvalidStatusTransitionException;
use App\Exceptions\SprintStateException;
'@ },
    @{ File = 'app\Services\TaskService.php'; Regex = $false; Old = @'
                    'status' => TaskStatus::ToDo,
'@; New = @'
                    'status' => empty($data['is_draft']) ? TaskStatus::ToDo : TaskStatus::Draft,
                    'points' => $data['points'] ?? TaskInsightService::DEFAULT_POINTS,
'@ },
    @{ File = 'app\Services\TaskService.php'; Regex = $false; Old = @'
$locked->fill(Arr::only($data, ['title', 'description', 'priority', 'due_date', 'team_id']));
'@; New = @'
$locked->fill(Arr::only($data, ['title', 'description', 'priority', 'due_date', 'team_id', 'points']));
'@ },
    @{ File = 'app\Services\TaskService.php'; Regex = $false; Old = @'
        $task->status = $to;
'@; New = @'
        if (! $from->canTransitionTo($to)) {
            throw new InvalidStatusTransitionException($from, $to, __('task_planning.exceptions.invalid_transition', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $task->status = $to;
'@ },
    @{ File = 'app\Models\Task.php'; Regex = $false; Old = @'
'completed_at', 'created_by',
'@; New = @'
'completed_at', 'created_by', 'points',
'@ },
    @{ File = 'app\Models\Task.php'; Regex = $false; Old = @'
            'blocked_at' => 'datetime',
'@; New = @'
            'blocked_at' => 'datetime',
            'points' => 'integer',
'@ },
    @{ File = 'app\Http\Requests\StoreTaskRequest.php'; Regex = $false; Old = @'
            'sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
'@; New = @'
            'sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
            'points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_draft' => ['nullable', 'boolean'],
'@ },
    @{ File = 'app\Http\Requests\UpdateTaskRequest.php'; Regex = $false; Old = @'
            'due_date' => ['sometimes', 'nullable', 'date'],
'@; New = @'
            'due_date' => ['sometimes', 'nullable', 'date'],
            'points' => ['sometimes', 'integer', 'min:1', 'max:100'],
'@ },
    @{ File = 'app\Http\Controllers\TaskController.php'; Regex = $false; Old = @'
            'sprints' => $lookups->openSprints()->where('team_id', $task->team_id),
            'priorities' => Priority::cases(),
            'statuses' => TaskStatus::cases(),
'@; New = @'
            'sprints' => $lookups->openSprints()->where('team_id', $task->team_id),
            'priorities' => Priority::cases(),
            'statuses' => [$task->status, ...$task->status->allowedTransitions()],
'@ },
    @{ File = 'resources\views\tasks\create.blade.php'; Regex = $false; Old = @'
        <x-field name="sprint_id" :label="__('ui.tasks.sprint_or_backlog')"
'@; New = @'
        <x-field name="points" :label="__('task_area.points.label')" :hint="__('task_area.points.hint')"><input id="points" type="number" name="points" min="1" max="100" value="{{ old('points', 1) }}" class="input @error('points') input-error @enderror"></x-field>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="is_draft" value="1" class="mt-1 accent-green-700" @checked(old('is_draft'))><span><b>{{ __('task_area.draft.label') }}</b><span class="block text-xs text-gray-500">{{ __('task_area.draft.hint') }}</span></span></label>
        <x-field name="sprint_id" :label="__('ui.tasks.sprint_or_backlog')"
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
