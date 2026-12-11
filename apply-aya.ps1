# Tasks area (Aya): visibility scope 404/403, clients out, sprint_id for managers only (T-01, T-02, T-06)
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-aya.ps1 [-DryRun]
# Idempotent: an edit that is already in place is skipped. Every other edit must match exactly once; if any does not,
# NOTHING is written. -DryRun prints what would happen and writes nothing.
param([switch]$DryRun)
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function ConvertTo-Eol([string]$s, [string]$eol) { return ($s -replace "`r`n", "`n") -replace "`n", $eol }
function Get-Count([string]$text, [string]$needle) { if ($needle.Length -eq 0) { return 0 }; return ([regex]::Matches($text, [regex]::Escape($needle))).Count }

$required = @('app\Services\TaskStatsService.php', 'tests\Feature\TaskVisibilityTest.php')
foreach ($r in $required) {
    if (-not (Test-Path (Join-Path (Get-Location) $r))) { Write-Host "STOPPED: $r is missing. Unzip the delivery zip at the project root first. Nothing was written."; exit 1 }
}

$edits = @(
    @{ File = 'app\Models\Task.php'; Regex = $false; Old = @'
use Illuminate\Database\Eloquent\SoftDeletes;
'@; New = @'
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
'@ },
    @{ File = 'app\Models\Task.php'; Regex = $false; Old = @'
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

'@; New = @'
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * A task outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
     * before any policy or form request runs. Without a signed-in user (console, jobs) nothing is filtered.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();

        if ($user instanceof User) {
            $query->visibleTo($user);
        }

        return $query->first();
    }

    /**
     * The visibility rule of tasks (docs/qa/permission-target.md, T-01/T-02), used by EVERY list, counter and lookup:
     * admins and project managers see everything; a member sees the tasks of their team plus the ones they created
     * or are assigned to (tasks have no followers); a client (stakeholder) sees no task at all.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canManageProjects()) {
            return $query;
        }

        if (! $user->role->canWork()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('tasks.created_by', $user->id)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->id));

            if ($user->team_id !== null) {
                $q->orWhere('tasks.team_id', $user->team_id);
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded task (TaskPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->canManageProjects()) {
            return true;
        }

        if (! $user->role->canWork()) {
            return false;
        }

        return ($user->team_id !== null && $this->team_id === $user->team_id)
            || $this->created_by === $user->id
            || $this->assignees()->whereKey($user->id)->exists();
    }

'@ },
    @{ File = 'app\Models\ChecklistItem.php'; Regex = $false; Old = @'
use Illuminate\Database\Eloquent\Relations\BelongsTo;
'@; New = @'
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
'@ },
    @{ File = 'app\Models\ChecklistItem.php'; Regex = $false; Old = @'
    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
'@; New = @'
    /** An item of a task the person cannot see does not exist for them (404). */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $query = $this->resolveRouteBindingQuery($this, $value, $field);
        $user = Auth::user();

        if ($user instanceof User) {
            $query->whereHas('task', fn ($task) => $task->visibleTo($user));
        }

        return $query->first();
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
'@ },
    @{ File = 'app\Policies\TaskPolicy.php'; Regex = $false; Old = @'
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Task $task): bool
    {
        return true;
    }
'@; New = @'
    /** The tasks pages are internal work: clients (stakeholders) get 403 on them. */
    public function viewAny(User $user): bool
    {
        return $user->role->canWork();
    }

    /** Out-of-scope tasks never get here through a URL (route binding answers 404); this keeps every other caller honest. */
    public function view(User $user, Task $task): bool
    {
        return $task->canBeSeenBy($user);
    }
'@ },
    @{ File = 'app\Policies\TaskPolicy.php'; Regex = $false; Old = @'
    public function comment(User $user, Task $task): bool
    {
        return $user->role->canWork();
    }
'@; New = @'
    public function comment(User $user, Task $task): bool
    {
        return $user->role->canWork() && $task->canBeSeenBy($user);
    }
'@ },
    @{ File = 'app\Policies\TaskPolicy.php'; Regex = $false; Old = @'
    public function remind(User $user, Task $task): bool
    {
        return $user->role->canWork();
    }
'@; New = @'
    public function remind(User $user, Task $task): bool
    {
        return $user->role->canWork() && $task->canBeSeenBy($user);
    }
'@ },
    @{ File = 'app\Http\Requests\UpdateTaskRequest.php'; Regex = $false; Old = @'
        return $this->user()?->can('update', $this->route('task')) ?? false;
    }
'@; New = @'
        $user = $this->user();
        $task = $this->route('task');

        if (! ($user?->can('update', $task) ?? false)) {
            return false;
        }

        // T-06: moving a task between sprints (or to the backlog) is for admins and project managers only, like the backlog.
        // Sending the sprint it already has is fine, so the edit form can keep submitting it.
        if ($this->has('sprint_id') && ! $user->canManageProjects()) {
            $requested = $this->input('sprint_id') ?: null;

            return ($requested === null ? null : (int) $requested) === $task->sprint_id;
        }

        return true;
    }
'@ },
    @{ File = 'app\Http\Requests\UpdateTaskRequest.php'; Regex = $false; Old = @'
        $this->merge(['sprint_id' => $this->input('sprint_id') ?: null]);

'@; New = @'
        if ($this->has('sprint_id')) { // only normalise a field that was sent: leaving it out must not clear the sprint
            $this->merge(['sprint_id' => $this->input('sprint_id') ?: null]);
        }

'@ },
    @{ File = 'resources\views\tasks\show.blade.php'; Regex = $false; Old = @'
@disabled(! $canEdit)><option value="">{{ __('ui.nav.backlog') }}</option>
'@; New = @'
@disabled(! $canEdit || ! auth()->user()->canManageProjects())><option value="">{{ __('ui.nav.backlog') }}</option>
'@ },
    @{ File = 'app\Http\Controllers\TaskController.php'; Regex = $false; Old = @'
use App\Services\TaskService;
'@; New = @'
use App\Services\TaskService;
use App\Services\TaskStatsService;
'@ },
    @{ File = 'app\Http\Controllers\TaskController.php'; Regex = $false; Old = @'
        $items = Task::query()
            ->filter($request->filters())
'@; New = @'
        $items = Task::query()
            ->visibleTo($request->user())
            ->filter($request->filters())
'@ },
    @{ File = 'app\Http\Controllers\TaskController.php'; Regex = $false; Old = @'
'stats' => $stats->tasks(),
'@; New = @'
'stats' => app(TaskStatsService::class)->for($request->user()),
'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
use App\Models\Task;
'@; New = @'
use App\Models\Task;
use App\Models\User;
'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
    public function __construct(private readonly BacklogService $backlog) {}

'@; New = @'
    /** When set, every number is computed over the tasks this person may see (Task::visibleTo). */
    private ?User $viewer = null;

    public function __construct(private readonly BacklogService $backlog) {}

    /** A copy of the service that only counts what $viewer may see (null = everything, for jobs and tests of the raw numbers). */
    public function forViewer(?User $viewer): static
    {
        $copy = clone $this;
        $copy->viewer = $viewer;

        return $copy;
    }

    /** @param Builder<Task> $query @return Builder<Task> */
    private function scoped(Builder $query): Builder
    {
        return $this->viewer === null ? $query : $query->visibleTo($this->viewer);
    }

'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
    public function backlogCard(): array
    {
        return $this->backlog->stats() + [
            'drafts' => Task::query()->backlog()->where('status', TaskStatus::Draft->value)->count(),
        ];
    }
'@; New = @'
    public function backlogCard(): array
    {
        $backlog = fn (): Builder => $this->scoped(Task::query())->backlog();

        return [
            'total' => $backlog()->unfinished()->count(),
            'critical' => $backlog()->unfinished()->where('priority', Priority::Critical->value)->count(),
            'unassigned' => $backlog()->unfinished()->whereDoesntHave('assignees')->count(),
            'overdue' => $backlog()->overdue()->count(),
            'drafts' => $backlog()->where('status', TaskStatus::Draft->value)->count(),
        ];
    }
'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
use App\Enums\TaskStatus;
'@; New = @'
use App\Enums\Priority;
use App\Enums\TaskStatus;
'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
            'long_stalled' => Task::query()
                ->where('status', TaskStatus::Blocked->value)
'@; New = @'
            'long_stalled' => $this->scoped(Task::query())
                ->where('status', TaskStatus::Blocked->value)
'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
            ->whereNotIn('tasks.status', $this->notCommitted())
            ->groupBy('users.id', 'users.name')
'@; New = @'
            ->whereNotIn('tasks.status', $this->notCommitted())
            ->when($this->viewer, fn ($q, User $v) => $q->whereIn('tasks.id', Task::query()->visibleTo($v)->select('tasks.id')))
            ->groupBy('users.id', 'users.name')
'@ },
    @{ File = 'app\Services\TaskInsightService.php'; Regex = $false; Old = @'
        return Task::query()->whereNotIn('status', $this->notCommitted());
'@; New = @'
        return $this->scoped(Task::query())->whereNotIn('status', $this->notCommitted());
'@ },
    @{ File = 'app\View\Components\Tasks\BacklogCard.php'; Regex = $false; Old = @'
$this->insights->backlogCard()
'@; New = @'
$this->insights->forViewer(auth()->user())->backlogCard()
'@ },
    @{ File = 'app\View\Components\Tasks\HealthCard.php'; Regex = $false; Old = @'
$this->insights->health()
'@; New = @'
$this->insights->forViewer(auth()->user())->health()
'@ },
    @{ File = 'app\Http\Controllers\TaskWorkloadController.php'; Regex = $false; Old = @'
'workload' => $insights->workload(),
'@; New = @'
'workload' => $insights->forViewer(auth()->user())->workload(),
'@ },
    @{ File = 'app\Http\Controllers\StalledTaskController.php'; Regex = $false; Old = @'
        $tasks = Task::query()
            ->where('status', TaskStatus::Blocked->value)
'@; New = @'
        $tasks = Task::query()
            ->visibleTo(auth()->user())
            ->where('status', TaskStatus::Blocked->value)
'@ },
    @{ File = 'tests\Feature\TaskTest.php'; Regex = $false; Old = @'
        $this->signIn();
        $task = Task::factory()->create();

        $this->put(route('tasks.update', $task), ['title' => 'x'])->assertForbidden();
'@; New = @'
        $user = $this->signIn();
        $task = Task::factory()->create(['team_id' => $user->team_id]); // same team: visible, but not involved => 403 (another team would be 404)

        $this->put(route('tasks.update', $task), ['title' => 'x'])->assertForbidden();
'@ },
    @{ File = 'tests\Feature\TaskTest.php'; Regex = $false; Old = @'
        $this->signIn();
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $inSprint =
'@; New = @'
        $team = Team::factory()->create();
        $this->signIn(team: $team); // a member only sees the tasks of their own team
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $inSprint =
'@ },
    @{ File = 'tests\Feature\DraftTaskTest.php'; Regex = $false; Old = @'
        $this->signIn();
        $team = Team::factory()->create();
        Task::factory()->status(TaskStatus::Draft)->create(['title' => 'Only an idea'
'@; New = @'
        $team = Team::factory()->create();
        $this->signIn(team: $team); // a member only sees the tasks of their own team
        Task::factory()->status(TaskStatus::Draft)->create(['title' => 'Only an idea'
'@ },
    @{ File = 'tests\Feature\RichTextFlowTest.php'; Regex = $false; Old = @'
        $this->signIn();
        $bad = '<p>safe</p><script>alert(1)</script><img src=x onerror=alert(1)>';
'@; New = @'
        $user = $this->signIn();
        $bad = '<p>safe</p><script>alert(1)</script><img src=x onerror=alert(1)>';
'@ },
    @{ File = 'tests\Feature\RichTextFlowTest.php'; Regex = $false; Old = @'
        $task = Task::factory()->create(['description' => $bad]);
'@; New = @'
        $task = Task::factory()->create(['description' => $bad, 'team_id' => $user->team_id]);
'@ },
    @{ File = 'tests\Feature\RichTextFlowTest.php'; Regex = $false; Old = @'
        $this->signIn();
        $ticket = Ticket::factory()->create(['description' => "one\ntwo"]);
        $task = Task::factory()->create(['description' => null]);
'@; New = @'
        $user = $this->signIn();
        $ticket = Ticket::factory()->create(['description' => "one\ntwo"]);
        $task = Task::factory()->create(['description' => null, 'team_id' => $user->team_id]);
'@ },
    @{ File = 'tests\Feature\StalledTaskMoveTest.php'; Regex = $false; Old = @'
$this->actingAs($this->makeUser('stakeholder'))->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])->assertForbidden();
'@; New = @'
$this->actingAs($this->makeUser('stakeholder'))->post(route('tasks.stalled.move', $this->stalled), ['sprint_id' => $this->next->id])->assertNotFound(); // clients do not see tasks at all (T-02)
'@ },
    @{ File = 'tests\Feature\TaskWidgetsTest.php'; Regex = $false; Old = @'
        $this->signIn();
        $dana = $this->makeUser(attributes: ['name' => 'Dana Workload']);
        foreach (range(1, 4) as $i) {
            Task::factory()->status(TaskStatus::InProgress)->create()->assignees()->attach($dana);
'@; New = @'
        $me = $this->signIn();
        $dana = $this->makeUser(team: $me->team, attributes: ['name' => 'Dana Workload']);
        foreach (range(1, 4) as $i) {
            Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $me->team_id])->assignees()->attach($dana);
'@ },
    @{ File = 'tests\Feature\TaskWidgetsTest.php'; Regex = $false; Old = @'
    public function test_viewers_can_read_the_workload_page_but_guests_cannot(): void
'@; New = @'
    public function test_clients_and_guests_cannot_open_the_workload_page(): void
'@ },
    @{ File = 'tests\Feature\TaskWidgetsTest.php'; Regex = $false; Old = @'
        $this->signIn('stakeholder');
        $this->get(route('tasks.workload'))->assertOk();
'@; New = @'
        $this->signIn('stakeholder');
        $this->get(route('tasks.workload'))->assertForbidden(); // clients have no task pages (T-02)
'@ }
)

$work = [ordered]@{}
$eols = @{}
$applied = 0; $skipped = 0; $i = 0
foreach ($e in $edits) {
    $i++
    $path = Join-Path (Get-Location) $e.File
    if (-not (Test-Path $path)) { Write-Host "STOPPED: file not found: $($e.File). Nothing was written."; exit 1 }
    if (-not $work.Contains($path)) {
        $raw = [System.IO.File]::ReadAllText($path, $utf8)
        $work[$path] = $raw
        $eols[$path] = $(if ($raw.Contains("`r`n")) { "`r`n" } else { "`n" })
    }
    $text = $work[$path]
    if ($e.Regex) {
        $rx = New-Object System.Text.RegularExpressions.Regex($e.Old, [System.Text.RegularExpressions.RegexOptions]::Multiline)
        $ms = $rx.Matches($text)
        if ($ms.Count -ne 1) { Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 regex match, found $($ms.Count). Nothing was written."; exit 1 }
        $m = $ms[0]
        $rep = $e.New
        for ($g = 1; $g -lt $m.Groups.Count; $g++) { $rep = $rep.Replace('{' + $g + '}', $m.Groups[$g].Value) }
        $rep = ConvertTo-Eol $rep $eols[$path]
        $out = $text.Substring(0, $m.Index) + $rep + $text.Substring($m.Index + $m.Length)
        if ($out -ceq $text) { $skipped++; Write-Host "  [$i] already applied: $($e.File)" } else { $work[$path] = $out; $applied++; Write-Host "  [$i] will apply:     $($e.File)" }
        continue
    }
    $old = ConvertTo-Eol $e.Old $eols[$path]
    $new = ConvertTo-Eol $e.New $eols[$path]
    if ((Get-Count $text $new) -eq 1) { $skipped++; Write-Host "  [$i] already applied: $($e.File)"; continue }
    $count = Get-Count $text $old
    if ($count -ne 1) { Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 match, found $count. Nothing was written."; exit 1 }
    $work[$path] = $text.Replace($old, $new)
    $applied++
    Write-Host "  [$i] will apply:     $($e.File)"
}

if ($DryRun) { Write-Host "DRY RUN: $applied edit(s) would be applied, $skipped already in place. Nothing was written."; exit 0 }
if ($applied -gt 0) { foreach ($path in $work.Keys) { [System.IO.File]::WriteAllText($path, $work[$path], $utf8) } }
Write-Host "OK: $applied edit(s) applied, $skipped already in place."
