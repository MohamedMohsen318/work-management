<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Realistic tasks: finished sprints, the active sprint (with blocked / overdue items), the planned sprint and a large backlog. */
class TaskSeeder extends Seeder
{
    /** @var list<array{0:string,1:string,2:TaskStatus,3:Priority,4:int,5:int,6:list<string>}> */
    private const ACTIVE = [
        ['Implement user SSO (OIDC)', 'emma.reyes', TaskStatus::Completed, Priority::High, 5, 5, ['Register OIDC client', 'Map claims to roles', 'Add login redirect', 'Write feature tests', 'Update docs']],
        ['Build sprint burndown chart', 'david.lee', TaskStatus::InProgress, Priority::Medium, 3, 5, ['Collect daily snapshot', 'Compute ideal line', 'Render chart', 'Handle weekends', 'Add tests']],
        ['Fix login redirect issue', 'alex.carter', TaskStatus::Blocked, Priority::High, 1, 4, ['Reproduce', 'Check IdP config', 'Patch redirect', 'Regression test']],
        ['Add task export to CSV', 'priya.sharma', TaskStatus::InProgress, Priority::Medium, 2, 4, ['Choose columns', 'Stream response', 'UTF-8 BOM', 'Tests']],
        ['Optimize ticket list performance', 'emma.reyes', TaskStatus::Completed, Priority::High, 6, 6, ['Add indexes', 'Eager load relations', 'Cache counters', 'Benchmark', 'Review', 'Release']],
        ['Update API documentation', 'maria.chen', TaskStatus::InProgress, Priority::Medium, 2, 3, ['List endpoints', 'Add examples', 'Review']],
        ['Resolve API timeout on tasks', 'alex.carter', TaskStatus::Blocked, Priority::High, 0, 3, ['Profile queries', 'Fix N+1', 'Load test']],
        ['Add notifications for sprint changes', 'david.lee', TaskStatus::Completed, Priority::Medium, 4, 4, ['Define events', 'Listener', 'Mail template', 'Tests']],
        ['Improve mobile responsiveness', 'emma.reyes', TaskStatus::InProgress, Priority::High, 3, 5, ['Audit pages', 'Fix tables', 'Drawer menu', 'Forms', 'QA pass']],
        ['Update task filters (status, assignee)', 'priya.sharma', TaskStatus::Completed, Priority::Medium, 3, 3, ['Status filter', 'Assignee filter', 'Persist query']],
        ['Integrate new analytics events', 'david.lee', TaskStatus::Blocked, Priority::Medium, 1, 3, ['Define schema', 'Emit events', 'Verify dashboards']],
        ['Harden file upload validation', 'maria.chen', TaskStatus::ReadyForReview, Priority::High, 3, 3, ['MIME allow-list', 'Size limits', 'Virus scan hook']],
        ['Add rate limiting to login', 'alex.carter', TaskStatus::ToDo, Priority::Medium, 0, 2, ['Throttle by email+IP', 'Tests']],
    ];

    /** @var list<array{0:string,1:Priority}> */
    private const BACKLOG = [
        ['Implement SSO for enterprise tenants', Priority::Critical], ['Improve search relevance in work items', Priority::Medium],
        ['Add bulk actions to backlog', Priority::High], ['Enhance ticket to task conversion flow', Priority::Medium],
        ['Export sprint performance report (CSV, XLSX)', Priority::Medium], ['Add notifications for overdue tasks', Priority::Medium],
        ['UI polish for sprint board (drag & drop)', Priority::Low], ['Fix intermittent task update delay', Priority::High],
        ['Add assignee capacity view', Priority::Medium], ['Support custom task fields in backlog', Priority::Low],
        ['Migrate attachments to object storage', Priority::High], ['Add two-factor authentication', Priority::Critical],
        ['Dark mode for the dashboard', Priority::Low], ['Weekly digest e-mail', Priority::Low], ['Import tasks from CSV', Priority::Medium],
        ['Audit log viewer for admins', Priority::Medium], ['Improve empty states', Priority::Low], ['Webhook for resolved tickets', Priority::Medium],
        ['Keyboard shortcuts', Priority::Low], ['Archive completed sprints', Priority::Low],
    ];

    public function run(): void
    {
        // The first task this seeder writes is its own marker: a second run writes nothing.
        if (Task::query()->where('title', 'Implement user SSO (OIDC)')->exists()) {
            $this->command->info('TaskSeeder: the demo tasks are already there; nothing was written.');

            return;
        }

        $admin = User::query()->where('email', 'admin@workmangment.test')->firstOrFail();
        $users = User::query()->pluck('id', 'username');
        $platform = Team::query()->where('name', 'Platform Engineering')->firstOrFail();
        $active = Sprint::query()->where('team_id', $platform->id)->where('name', 'Sprint 24')->firstOrFail();
        $planned = Sprint::query()->where('team_id', $platform->id)->where('name', 'Sprint 25')->firstOrFail();
        $sprint23 = Sprint::query()->where('team_id', $platform->id)->where('name', 'Sprint 23')->firstOrFail();

        // ---- active sprint
        foreach (self::ACTIVE as $i => [$title, $assignee, $status, $priority, $done, $total, $items]) {
            $task = $this->task($title, $platform, $active, $status, $priority, $admin, now()->subDays(20 - $i));
            $task->due_date = $status === TaskStatus::Blocked && $i === 2 ? now()->subDays(3) : now()->addDays(3 + $i % 7);
            $task->blocked_reason = $status === TaskStatus::Blocked ? ['Waiting for IdP configuration from Security.', 'Dependent on backend service fix (T-7731).', 'Awaiting event schema from Data team.'][$i % 3] : null;
            $task->saveQuietly();
            $task->assignees()->sync([$users[$assignee]]);
            $this->checklist($task, $items, $status === TaskStatus::Completed ? $total : $done);
        }

        // ---- planned sprint
        foreach (['Audit logging for sensitive actions', 'Bulk operations for tickets', 'Sprint velocity widget'] as $title) {
            $task = $this->task($title, $platform, $planned, TaskStatus::ToDo, Priority::Medium, $admin, now()->subDays(3));
            $task->assignees()->sync([$users['emma.reyes']]);
        }

        // ---- last sprint: mostly completed, a few carried over into the active sprint
        foreach (range(1, 9) as $i) {
            $task = $this->task("Sprint 23 deliverable #$i", $platform, $sprint23, $i <= 8 ? TaskStatus::Completed : TaskStatus::Cancelled, Priority::Medium, $admin, now()->subDays(40));
            $task->completed_at = $i <= 8 ? now()->subDays(20 + $i) : null;
            $task->saveQuietly();
            $task->assignees()->sync([$users[['emma.reyes', 'david.lee', 'alex.carter'][$i % 3]]]);
        }
        Task::query()->where('sprint_id', $active->id)->whereIn('title', ['Improve mobile responsiveness', 'Update API documentation'])->update([
            'carried_over_from_sprint_id' => $sprint23->id, 'carry_over_reason' => 'In progress (larger than estimated)',
        ]);

        // ---- other teams' sprints
        foreach (Sprint::query()->whereIn('name', ['Sprint 12', 'Sprint 8', 'SPR-42 – New Store Onboarding'])->get() as $sprint) {
            foreach (range(1, 4) as $i) {
                $status = [TaskStatus::Completed, TaskStatus::InProgress, TaskStatus::ToDo, TaskStatus::Blocked][$i - 1];
                $task = $this->task("{$sprint->name}: work item $i", $sprint->team, $sprint, $status, Priority::Medium, $admin, now()->subDays(10));
                $task->assignees()->sync([User::query()->where('team_id', $sprint->team_id)->value('id') ?? $admin->id]);
            }
        }

        // ---- backlog (spread over teams)
        $teams = Team::query()->get();
        foreach (self::BACKLOG as $i => [$title, $priority]) {
            $team = $i % 4 === 0 ? $platform : $teams[$i % $teams->count()];
            $task = $this->task($title, $team, null, $i % 3 === 0 ? TaskStatus::InProgress : TaskStatus::ToDo, $priority, $admin, now()->subDays(2 + $i));
            $task->due_date = now()->addDays($i % 5 === 0 ? -($i % 4 + 1) : 5 + $i * 2);
            $task->saveQuietly();
            if ($i % 4 !== 3) { // some stay unassigned on purpose
                $task->assignees()->sync([$users->values()[$i % $users->count()]]);
            }
            $this->checklist($task, ['Analysis', 'Implementation', 'Review', 'Release'], $i % 3);
        }

        // reference numbers
        Task::query()->orderBy('id')->get()->each(fn (Task $t) => $t->forceFill(['reference' => 'TSK-'.(1000 + $t->id)])->saveQuietly());
    }

    private function task(string $title, Team $team, ?Sprint $sprint, TaskStatus $status, Priority $priority, User $creator, Carbon $createdAt): Task
    {
        // The reference the observer will store on the "created" row, known before the insert: the run rewrites every
        // reference at the end, and a created row naming the placeholder would be a line the demo page shows.
        $reference = 'TSK-'.(1000 + (int) Task::query()->max('id') + 1);

        $task = new Task([
            'reference' => $reference,
            'title' => $title,
            'description' => 'Seeded task: '.$title.'. Replace with real content.',
            'status' => $status,
            'priority' => $priority,
            'team_id' => $team->id,
            'sprint_id' => $sprint?->id,
            'created_by' => $creator->id,
            'due_date' => now()->addDays(7),
        ]);
        $task->created_at = $createdAt;
        $task->updated_at = $createdAt;
        $task->completed_at = $status === TaskStatus::Completed ? $createdAt->copy()->addDays(5) : null;

        // Not saveQuietly: the observer writes the "created" activity row and derives blocked_at, so the demo has a
        // task timeline and a stalled-task page that are real. The timestamps are already set above, so it keeps them.
        $task->save();

        return $task;
    }

    /** @param list<string> $titles */
    private function checklist(Task $task, array $titles, int $done): void
    {
        foreach ($titles as $position => $title) {
            $task->checklistItems()->create(['title' => $title, 'position' => $position, 'is_done' => $position < $done, 'completed_at' => $position < $done ? now() : null]);
        }
    }
}
