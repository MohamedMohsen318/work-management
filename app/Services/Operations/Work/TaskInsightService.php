<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers behind the tasks-area widgets: backlog card, health card and the workload table.
 *
 * Every threshold lives in a constant below (no config file, by decision) and the widgets print them, so the
 * screen never disagrees with the code. Drafts are not committed work (TaskStatus::countsAsOpen()), so health and
 * workload ignore them; the backlog card counts them separately.
 *
 * Every number is computed over the tasks one person may see (Task::visibleTo), and there is no way around that:
 * the service you get from the container has no viewer and its readers throw. Ask for forViewer($user) first.
 */
final class TaskInsightService
{
    /** A task is "due soon" when its deadline is today or within this many days. */
    public const SOON_DAYS = 3;

    /** The health card turns "at risk" when this share (or more) of the tasks that have a deadline is overdue. */
    public const AT_RISK_OVERDUE_PERCENT = 20;

    /** A blocked task inside a sprint counts as "stalled for long" after this many days. */
    public const LONG_STALLED_DAYS = 7;

    /** A person is overloaded above this many open points ... */
    public const OVERLOAD_POINTS = 20;

    /** ... or above this many tasks in progress at the same time. */
    public const WIP_LIMIT = 3;

    /** Points of a task whose estimate was not given. Same value as the column default. */
    public const DEFAULT_POINTS = 1;

    /** Set only by forViewer(). */
    private ?User $viewer = null;

    /** A new service that only counts what $viewer may see. The service it is called on is left untouched. */
    public function forViewer(User $viewer): static
    {
        $scoped = new self;
        $scoped->viewer = $viewer;

        return $scoped;
    }

    /** @throws \LogicException when forViewer() was not called */
    private function viewer(): User
    {
        return $this->viewer ?? throw new \LogicException('TaskInsightService has no viewer: call forViewer($user) before reading a number.');
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    protected function scoped(Builder $query): Builder
    {
        return $query->visibleTo($this->viewer());
    }

    /**
     * Same numbers as the Backlog page header (total includes drafts) plus how many of them are drafts.
     *
     * @return array{total:int,critical:int,unassigned:int,overdue:int,drafts:int}
     *
     * @throws \LogicException without a viewer
     */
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

    /**
     * Deadline health of every open, non-draft task (each bucket is a range of calendar days, see Task::dueDay()):
     *  - overdue:     deadline before today
     *  - soon:        deadline today .. today + SOON_DAYS
     *  - on_time:     deadline later than that
     *  - no_deadline: no due date
     *
     * @return array{on_time:int,soon:int,overdue:int,no_deadline:int,total:int,overdue_percent:int,level:string,long_stalled:int}
     *
     * @throws \LogicException without a viewer
     */
    public function health(): array
    {
        $today = Task::dueDay();
        $afterSoon = Task::dueDay(now()->addDays(self::SOON_DAYS + 1)); // first day that is no longer "soon"

        $row = $this->committed()->toBase()->selectRaw(
            'sum(case when due_date is null then 1 else 0 end) as no_deadline,
             sum(case when due_date < ? then 1 else 0 end) as overdue,
             sum(case when due_date >= ? and due_date < ? then 1 else 0 end) as soon,
             sum(case when due_date >= ? then 1 else 0 end) as on_time',
            [$today, $today, $afterSoon, $afterSoon],
        )->first();

        $overdue = (int) ($row->overdue ?? 0);
        $soon = (int) ($row->soon ?? 0);
        $onTime = (int) ($row->on_time ?? 0);
        $noDeadline = (int) ($row->no_deadline ?? 0);
        $dated = $overdue + $soon + $onTime;

        return [
            'on_time' => $onTime,
            'soon' => $soon,
            'overdue' => $overdue,
            'no_deadline' => $noDeadline,
            'total' => $dated + $noDeadline,
            'overdue_percent' => $dated > 0 ? (int) round($overdue / $dated * 100) : 0,
            'level' => $dated > 0 && $overdue * 100 >= self::AT_RISK_OVERDUE_PERCENT * $dated ? 'at_risk' : 'healthy',
            'long_stalled' => $this->scoped(Task::query())
                ->stalled()
                ->where('blocked_at', '<=', now()->subDays(self::LONG_STALLED_DAYS))
                ->count(),
        ];
    }

    /**
     * Open, non-draft work per active assignee (a task with two assignees counts for both), biggest load first.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, unassigned: int}
     *
     * @throws \LogicException without a viewer
     */
    public function workload(): array
    {
        $viewer = $this->viewer();

        $rows = DB::table('task_assignee')
            ->join('tasks', 'tasks.id', '=', 'task_assignee.task_id')
            ->join('users', 'users.id', '=', 'task_assignee.user_id')
            ->whereNull('tasks.deleted_at')
            ->whereNull('users.deleted_at')
            ->where('users.is_active', true)
            ->whereIn('tasks.status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()))
            ->whereIn('tasks.id', Task::query()->visibleTo($viewer)->select('tasks.id'))
            ->groupBy('users.id', 'users.name')
            ->selectRaw(
                'users.id as user_id, users.name as name, count(*) as open_tasks, sum(tasks.points) as points,
                 sum(case when tasks.status = ? then 1 else 0 end) as in_progress,
                 sum(case when tasks.status = ? then 1 else 0 end) as blocked,
                 sum(case when tasks.due_date < ? then 1 else 0 end) as overdue',
                [TaskStatus::InProgress->value, TaskStatus::Blocked->value, Task::dueDay()],
            )
            ->get()
            ->map(function (object $r): array {
                $points = (int) $r->points;
                $inProgress = (int) $r->in_progress;

                return [
                    'user_id' => (int) $r->user_id,
                    'name' => (string) $r->name,
                    'open' => (int) $r->open_tasks,
                    'in_progress' => $inProgress,
                    'blocked' => (int) $r->blocked,
                    'overdue' => (int) $r->overdue,
                    'points' => $points,
                    'overloaded' => $points > self::OVERLOAD_POINTS || $inProgress > self::WIP_LIMIT,
                ];
            })
            ->sortBy([['points', 'desc'], ['name', 'asc']])
            ->values();

        return [
            'rows' => $rows,
            'unassigned' => $this->committed()->whereDoesntHave('assignees')->count(),
        ];
    }

    /** Open tasks that are real commitments: not finished and not drafts (TaskStatus::countsAsOpen()). @return Builder<Task> */
    protected function committed(): Builder
    {
        return $this->scoped(Task::query())->countsAsOpen();
    }
}
