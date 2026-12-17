<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\NotificationType;
use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Task;
use App\Models\User;
use App\Notifications\WorkItemNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Automatic escalation of overdue tasks (run hourly by App\Jobs\EscalateOverdueTasks).
 *
 *  level 1 - overdue for LEVEL_1_AFTER_DAYS day(s): assignees and the creator are warned.
 *  level 2 - overdue for LEVEL_2_AFTER_DAYS day(s): the priority goes up one step (capped at Critical)
 *            and the admins / project managers of the task's team are warned too.
 *
 * Every level fires once per overdue period: running the service again changes nothing. When a task stops being
 * overdue (finished, cancelled, new due date) its level goes back to 0. Drafts are never escalated.
 * The numbers are defaults chosen by the tasks owner; change them here (no config file on purpose).
 */
class TaskEscalationService
{
    public const LEVEL_1_AFTER_DAYS = 1;

    public const LEVEL_2_AFTER_DAYS = 3;

    public function __construct(
        private readonly ActivityLogService $activity,
        private readonly NotificationService $notifications,
    ) {}

    /** @return array{escalated: int, raised: int, reset: int} */
    public function run(?CarbonInterface $now = null): array
    {
        $today = ($now ?? now())->copy()->startOfDay();
        $result = ['escalated' => 0, 'raised' => 0, 'reset' => 0];

        $result['reset'] = $this->resetRecovered($today);

        Task::query()
            ->countsAsOpen() // TaskStatus::countsAsOpen(): a draft is not planned work, finished work is not late
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $today->copy()->subDays(self::LEVEL_1_AFTER_DAYS)->toDateString())
            ->where('escalation_level', '<', 2)
            ->orderBy('id')
            ->get()
            ->each(function (Task $candidate) use ($today, &$result): void {
                $outcome = $this->escalate($candidate, $today);

                if ($outcome !== null) {
                    $result['escalated']++;
                    $result['raised'] += $outcome ? 1 : 0;
                }
            });

        return $result;
    }

    public static function levelFor(int $daysOverdue): int
    {
        return match (true) {
            $daysOverdue >= self::LEVEL_2_AFTER_DAYS => 2,
            $daysOverdue >= self::LEVEL_1_AFTER_DAYS => 1,
            default => 0,
        };
    }

    /** Tasks that are no longer overdue start from level 0 again. */
    protected function resetRecovered(CarbonInterface $today): int
    {
        return Task::query()
            ->where('escalation_level', '>', 0)
            ->where(function ($q) use ($today): void {
                $q->whereNotIn('status', TaskStatus::valuesOf(TaskStatus::countsAsOpen()))
                    ->orWhereNull('due_date')
                    ->orWhereDate('due_date', '>', $today->copy()->subDays(self::LEVEL_1_AFTER_DAYS)->toDateString());
            })
            ->update(['escalation_level' => 0, 'escalated_at' => null]);
    }

    /** @return bool|null null = nothing done, true = escalated and priority raised, false = escalated only */
    protected function escalate(Task $candidate, CarbonInterface $today): ?bool
    {
        $notify = null;

        $raised = DB::transaction(function () use ($candidate, $today, &$notify): ?bool {
            $task = Task::query()->lockForUpdate()->find($candidate->getKey());

            if ($task === null || ! $task->status->isOpen() || $task->due_date === null) {
                return null;
            }

            $days = (int) $task->due_date->copy()->startOfDay()->diffInDays($today, false);
            $target = self::levelFor($days);
            $current = (int) $task->getRawOriginal('escalation_level');

            if ($target <= $current) {
                return null;
            }

            $oldPriority = $task->priority;
            $newPriority = $target === 2 ? $this->oneStepUp($oldPriority) : $oldPriority;

            $task->forceFill(['escalation_level' => $target, 'escalated_at' => now(), 'priority' => $newPriority])->save();

            $this->activity->log($task, ActivityEvent::Updated, [
                'changes' => ['escalation_level' => ['old' => $current, 'new' => $target]],
                'auto' => true, 'days_overdue' => $days,
            ], causer: null);

            if ($newPriority !== $oldPriority) {
                $this->activity->log($task, ActivityEvent::PriorityChanged, [
                    'from' => $oldPriority->value, 'to' => $newPriority->value, 'auto' => true, 'reason' => 'overdue_escalation',
                ], causer: null);
            }

            $notify = [$task, $target, $days, $newPriority];

            return $newPriority !== $oldPriority;
        });

        if ($notify !== null) {
            [$task, $level, $days, $priority] = $notify;
            $this->notify($task, $level, $days, $priority);
        }

        return $raised;
    }

    protected function oneStepUp(Priority $priority): Priority
    {
        return match ($priority) {
            Priority::Low => Priority::Medium,
            Priority::Medium => Priority::High,
            default => Priority::Critical,
        };
    }

    protected function notify(Task $task, int $level, int $days, Priority $priority): void
    {
        $this->notifications->notify($this->audience($task, $level), new WorkItemNotification(
            type: $level === 2 ? NotificationType::PriorityChanged : NotificationType::ReminderDue,
            titleKey: "task_escalation.level_$level.title",
            bodyKey: "task_escalation.level_$level.body",
            bodyParams: ['reference' => $task->reference, 'days' => $days, 'priority' => $priority],
            data: [
                'reference' => $task->reference,
                'ref_title' => $task->title,
                'url' => route('tasks.show', $task),
                'subject_type' => 'task',
                'subject_id' => $task->getKey(),
            ],
        ));
    }

    /** @return Collection<int, User> */
    protected function audience(Task $task, int $level): Collection
    {
        $users = $task->assignees()->get();

        if ($task->creator !== null) {
            $users->push($task->creator);
        }

        if ($level >= 2) {
            $users = $users->merge(
                User::query()->active()->where('team_id', $task->team_id)->whereIn('role', $this->managerRoles())->get(),
            );
        }

        return $users->unique('id')->values();
    }

    /**
     * Roles that manage projects (UserRole::canManageProjects()), as column values, so the query does the filtering.
     * The role is an enum column, not a relation, so this is a whereIn and not a whereHas.
     *
     * @return list<string>
     */
    private function managerRoles(): array
    {
        return array_values(array_map(
            static fn (UserRole $role): string => $role->value,
            array_filter(UserRole::cases(), static fn (UserRole $role): bool => $role->canManageProjects()),
        ));
    }
}
