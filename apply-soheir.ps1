# apply-soheir.ps1 - Soheir (Sprints): permission cells S-1 to S-3 (visibleTo scope + route binding for sprints).
# Edits existing files only. Idempotent: every edit is classified as pending / already applied / no match.
# Any "no match" stops the script before a single byte is written.
#   powershell -ExecutionPolicy Bypass -File .\apply-soheir.ps1 -DryRun   (report only)
#   powershell -ExecutionPolicy Bypass -File .\apply-soheir.ps1           (apply)

param([string]$Root = (Get-Location).Path, [switch]$DryRun)

$edits = @(
    @{ Path = 'app\Models\Sprint.php'; Kind = 'add'; Old = @'
use Illuminate\Database\Eloquent\SoftDeletes;
'@; New = @'
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
'@ },
    @{ Path = 'app\Models\Sprint.php'; Kind = 'add'; Old = @'
    public function durationInDays(): int
'@; New = @'
    /**
     * A sprint outside the signed-in person's scope does not exist for them: route binding answers 404 (not 403),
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
     * The visibility rule of sprints (docs/qa/permission-target.md, T-01/T-02), used by every list, counter and lookup:
     * admins and project managers see everything; a member sees the sprints of their team plus the ones they
     * created (sprints have no assignees or followers); a client (stakeholder) sees no sprint at all.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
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
            $q->where('sprints.created_by', $user->id);

            if ($user->team_id !== null) {
                $q->orWhere('sprints.team_id', $user->team_id);
            }
        });
    }

    /** Same rule as scopeVisibleTo for one loaded sprint (SprintPolicy::view). */
    public function canBeSeenBy(User $user): bool
    {
        if ($user->canManageProjects()) {
            return true;
        }

        if (! $user->role->canWork()) {
            return false;
        }

        return ($user->team_id !== null && (int) $this->team_id === (int) $user->team_id) || (int) $this->created_by === (int) $user->id;
    }

    public function durationInDays(): int
'@ },
    @{ Path = 'app\Policies\SprintPolicy.php'; Kind = 'replace'; Old = @'
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Sprint $sprint): bool
    {
        return true;
    }
'@; New = @'
    /** The sprints pages are internal work: clients (stakeholders) get 403 on them (T-02). */
    public function viewAny(User $user): bool
    {
        return $user->role->canWork();
    }

    /** Out-of-scope sprints never get here through a URL (route binding answers 404); this keeps every other caller honest. */
    public function view(User $user, Sprint $sprint): bool
    {
        return $sprint->canBeSeenBy($user);
    }
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'remove'; Old = @'
use App\Services\SprintService;
use App\Services\StatsService;
'@; New = @'
use App\Services\SprintService;
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'replace'; Old = @'
    public function index(SprintFilterRequest $request, StatsService $stats, LookupService $lookups): View
    {
        $this->authorize('viewAny', Sprint::class);

        $items = Sprint::query()->filter($request->filters())
'@; New = @'
    public function index(SprintFilterRequest $request, LookupService $lookups): View
    {
        $this->authorize('viewAny', Sprint::class);
        $user = $request->user();

        $items = Sprint::query()->visibleTo($user)->filter($request->filters())
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'replace'; Old = @'
'stats' => $stats->sprints(),
'@; New = @'
'stats' => $this->sprints->statusCounts($user),
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'replace'; Old = @'
            'teams' => $lookups->teams(),
            'statuses' => SprintStatus::cases(),
'@; New = @'
            'teams' => $user->canManageProjects() ? $lookups->teams() : $lookups->teams()->where('id', $user->team_id)->values(),
            'statuses' => SprintStatus::cases(),
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'replace'; Old = @'
->whereNotNull('sprint_id')->with(['sprint', 'team', 'assignees'])
'@; New = @'
->whereNotNull('sprint_id')->visibleTo($user)->whereHas('sprint', fn ($s) => $s->visibleTo($user))->with(['sprint', 'team', 'assignees'])
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'replace'; Old = @'
    public function show(Sprint $sprint): View
    {
        $this->authorize('view', $sprint);
'@; New = @'
    public function show(Request $request, Sprint $sprint): View
    {
        $this->authorize('view', $sprint);
'@ },
    @{ Path = 'app\Http\Controllers\SprintController.php'; Kind = 'replace'; Old = @'
'overview' => $this->sprints->overview($sprint),
'@; New = @'
'overview' => $this->sprints->overview($sprint, $request->user()),
'@ },
    @{ Path = 'app\Http\Controllers\BacklogController.php'; Kind = 'replace'; Old = @'
        $this->authorize('viewAny', Task::class);
        $filters = $request->filters();
'@; New = @'
        $this->authorize('viewAny', Task::class);
        $user = $request->user();
        $filters = $request->filters();
'@ },
    @{ Path = 'app\Http\Controllers\BacklogController.php'; Kind = 'replace'; Old = @'
$tasks = Task::query()->backlog()->unfinished()
'@; New = @'
$tasks = Task::query()->visibleTo($user)->backlog()->unfinished()
'@ },
    @{ Path = 'app\Http\Controllers\BacklogController.php'; Kind = 'replace'; Old = @'
'stats' => $this->backlog->stats(),
'@; New = @'
'stats' => $this->backlog->stats($user),
'@ },
    @{ Path = 'app\Http\Controllers\BacklogController.php'; Kind = 'replace'; Old = @'
'sprints' => $lookups->openSprints(),
'@; New = @'
'sprints' => $user->canManageProjects() ? $lookups->openSprints() : collect(),
'@ },
    @{ Path = 'app\Services\SprintService.php'; Kind = 'add'; Old = @'
    /**
     * Numbers and lists behind the sprint details page.
'@; New = @'
    /**
     * Sprints per status inside the viewer's scope (the cards of the sprints list).
     *
     * @return array<string, int>
     */
    public function statusCounts(User $viewer): array
    {
        $counts = Sprint::query()->visibleTo($viewer)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(SprintStatus::cases())->mapWithKeys(fn (SprintStatus $s): array => [$s->value => (int) ($counts[$s->value] ?? 0)])->all();
    }

    /**
     * Numbers and lists behind the sprint details page.
'@ },
    @{ Path = 'app\Services\SprintService.php'; Kind = 'replace'; Old = @'
    public function overview(Sprint $sprint): array
    {
        $tasks = $sprint->tasks()->with(['assignees', 'checklistItems'])->orderBy('id')->get();
'@; New = @'
    public function overview(Sprint $sprint, ?User $viewer = null): array
    {
        $tasks = $sprint->tasks()->when($viewer, fn ($q, User $v) => $q->visibleTo($v))->with(['assignees', 'checklistItems'])->orderBy('id')->get();
'@ },
    @{ Path = 'app\Services\BacklogService.php'; Kind = 'replace'; Old = @'
    public function stats(): array
    {
        return [
            'total' => Task::query()->backlog()->unfinished()->count(),
            'critical' => Task::query()->backlog()->unfinished()->whereIn('priority', [Priority::Critical->value])->count(),
            'unassigned' => Task::query()->backlog()->unfinished()->whereDoesntHave('assignees')->count(),
            'overdue' => Task::query()->backlog()->overdue()->count(),
        ];
    }
'@; New = @'
    public function stats(?User $viewer = null): array
    {
        $backlog = fn () => Task::query()->when($viewer, fn ($q, User $v) => $q->visibleTo($v))->backlog();

        return [
            'total' => $backlog()->unfinished()->count(),
            'critical' => $backlog()->unfinished()->whereIn('priority', [Priority::Critical->value])->count(),
            'unassigned' => $backlog()->unfinished()->whereDoesntHave('assignees')->count(),
            'overdue' => $backlog()->overdue()->count(),
        ];
    }
'@ },
    @{ Path = 'tests\Feature\SprintTest.php'; Kind = 'replace'; Old = @'
    public function test_team_members_and_stakeholders_cannot_manage_sprints(): void
    {
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);

        foreach ([null, 'stakeholder'] as $state) {
            $this->actingAs($this->makeUser($state));
            $this->get(route('sprints.index'))->assertOk();
            $this->get(route('sprints.create'))->assertForbidden();
            $this->post(route('sprints.store'), $this->payload())->assertForbidden();
            $this->post(route('sprints.complete', $sprint), ['mode' => 'backlog'])->assertForbidden();
            $this->post(route('sprints.cancel', $sprint))->assertForbidden();
        }
    }
'@; New = @'
    public function test_team_members_and_stakeholders_cannot_manage_sprints(): void
    {
        $sprint = Sprint::factory()->active()->create(['team_id' => $this->team->id]);

        // A member of the sprint's team sees it but may not manage it: 403.
        $this->actingAs($this->makeUser(null, $this->team));
        $this->get(route('sprints.index'))->assertOk();
        $this->get(route('sprints.create'))->assertForbidden();
        $this->post(route('sprints.store'), $this->payload())->assertForbidden();
        $this->post(route('sprints.complete', $sprint), ['mode' => 'backlog'])->assertForbidden();
        $this->post(route('sprints.cancel', $sprint))->assertForbidden();

        // A client has no sprints area: the list is 403 and an existing sprint reads as missing (T-02).
        $this->actingAs($this->makeUser('stakeholder', $this->team));
        $this->get(route('sprints.index'))->assertForbidden();
        $this->get(route('sprints.create'))->assertForbidden();
        $this->post(route('sprints.store'), $this->payload())->assertForbidden();
        $this->post(route('sprints.complete', $sprint), ['mode' => 'backlog'])->assertNotFound();
        $this->post(route('sprints.cancel', $sprint))->assertNotFound();
    }
'@ },
    @{ Path = 'tests\Feature\BacklogTest.php'; Kind = 'replace'; Old = @'
        $this->signIn();
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        Task::factory()->create(['title' => 'In backlog', 'team_id' => $team->id]);
'@; New = @'
        $team = Team::factory()->create();
        $this->signIn(null, $team);
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        Task::factory()->create(['title' => 'In backlog', 'team_id' => $team->id]);
'@ },
    @{ Path = 'tests\Feature\SearchSprintsTest.php'; Kind = 'replace'; Old = @'
        $this->signIn('stakeholder');
        $team = Team::factory()->create(['name' => 'Zephyr squad']);
'@; New = @'
        $this->signIn('projectManager');
        $team = Team::factory()->create(['name' => 'Zephyr squad']);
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
