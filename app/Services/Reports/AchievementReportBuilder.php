<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Builds one employee's achievement report for the last 7 or 30 days. What counts as an achievement is defined once,
 * in AchievementQuery, which AchievementCounts uses as well.
 */
final class AchievementReportBuilder
{
    public function __construct(private readonly ReportClock $clock) {}

    public function build(User $user, int $days): AchievementReport
    {
        $period = AchievementPeriod::lastDays($days, $this->clock->now());
        $scope = AchievementScope::user($user);
        $query = new AchievementQuery($scope);
        $stored = $period->stored();

        $tickets = $query->ticketsDone($stored)->get();
        $tasks = $query->tasksDone($stored)->get();

        $items = [];
        $hours = [];

        foreach ($tickets as $ticket) {
            $done = $ticket->resolved_at;
            $items[] = new AchievementItem(
                $ticket->reference,
                'ticket',
                $ticket->title,
                $ticket->priority,
                $done->toDateTimeImmutable(),
                // A due date without a time (00:00) means "by the end of that day", as Ticket::overdue() reads it.
                $ticket->due_date === null ? null : (
                    $ticket->due_date->format('H:i:s') === '00:00:00'
                        ? $done->copy()->setTimezone(AchievementReport::TIMEZONE)->toDateString() <= $ticket->due_date->toDateString()
                        : $done->lessThanOrEqualTo($ticket->due_date)
                ),
            );
            $hours[] = max(0, $done->getTimestamp() - $ticket->created_at->getTimestamp()) / 3600;
        }

        foreach ($tasks as $task) {
            $done = $task->completed_at;
            $doneDay = $done->copy()->setTimezone(AchievementReport::TIMEZONE)->toDateString();
            $items[] = new AchievementItem(
                $task->reference,
                'task',
                $task->title,
                $task->priority,
                $done->toDateTimeImmutable(),
                // A task is due on a day, not at a time.
                $task->due_date === null ? null : $doneDay <= $task->due_date->toDateString(),
            );
            $hours[] = max(0, $done->getTimestamp() - $task->created_at->getTimestamp()) / 3600;
        }

        usort($items, fn (AchievementItem $a, AchievementItem $b): int => $b->completedAt <=> $a->completedAt);

        $dated = array_filter($items, fn (AchievementItem $i): bool => $i->onTime !== null);

        return new AchievementReport(
            scope: $scope,
            period: $period,
            figures: new AchievementFigures(
                ticketsDone: $tickets->count(),
                tasksDone: $tasks->count(),
                onTimeRate: $dated === [] ? null : count(array_filter($dated, fn (AchievementItem $i): bool => $i->onTime === true)) / count($dated),
                averageHours: $hours === [] ? null : array_sum($hours) / count($hours),
                reopened: $this->reopened($query, $stored),
                openNow: $query->tickets()->open()->count() + $query->tasks()->unfinished()->count(),
                overdueNow: $query->tickets()->overdue()->count() + $query->tasks()->overdue()->count(),
                previousDone: $query->ticketsDone($period->previousStored())->count() + $query->tasksDone($period->previousStored())->count(),
            ),
            items: $items,
        );
    }

    /** @param array{CarbonImmutable, CarbonImmutable} $period */
    private function reopened(AchievementQuery $query, array $period): int
    {
        $tickets = TicketStatusHistory::query()
            ->where('to_status', TicketStatus::Reopened->value)
            ->whereBetween('created_at', $period)
            ->whereIn('ticket_id', $query->tickets()->select('tickets.id'))
            ->count();

        $tasks = ActivityLog::query()
            ->where('subject_type', (new Task)->getMorphClass())
            ->whereIn('subject_id', $query->tasks()->select('tasks.id'))
            ->where('properties->from', TaskStatus::Completed->value)
            ->whereBetween('created_at', $period)
            ->count();

        return $tickets + $tasks;
    }
}
