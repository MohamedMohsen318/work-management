<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Definition of "achievement":
 *  - a ticket whose resolved_at, or a task whose completed_at, falls inside the period
 *    (both are cleared on reopening, so a reopened item stops counting);
 *  - credited to every CURRENT assignee: the audit trail does not store who was assigned at that moment;
 *  - the period is today and the 6 (or 29) days before it, in Cairo time.
 */
final class AchievementReportBuilder
{
    public function build(User $user, int $days): AchievementReport
    {
        $now = CarbonImmutable::now(AchievementReport::TIMEZONE);
        $from = $now->startOfDay()->subDays($days - 1);
        $period = [$this->stored($from), $this->stored($now)];
        $previous = [$this->stored($from->subDays($days)), $this->stored($now->subDays($days))];

        $tickets = $this->tickets($user)->whereBetween('resolved_at', $period)->get();
        $tasks = $this->tasks($user)->whereBetween('completed_at', $period)->get();

        $items = [];
        $hours = [];

        foreach ($tickets as $ticket) {
            $done = $ticket->resolved_at;
            $items[] = new AchievementItem(
                $ticket->reference,
                'ticket',
                $ticket->title,
                $ticket->priority->label(),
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
                $task->priority->label(),
                $done->toDateTimeImmutable(),
                // A task is due on a day, not at a time.
                $task->due_date === null ? null : $doneDay <= $task->due_date->toDateString(),
            );
            $hours[] = max(0, $done->getTimestamp() - $task->created_at->getTimestamp()) / 3600;
        }

        usort($items, fn (AchievementItem $a, AchievementItem $b): int => $b->completedAt <=> $a->completedAt);

        $dated = array_filter($items, fn (AchievementItem $i): bool => $i->onTime !== null);

        return new AchievementReport(
            userId: (int) $user->getKey(),
            employeeName: $user->name,
            periodDays: $days,
            from: $from->toDateTimeImmutable(),
            generatedAt: $now->toDateTimeImmutable(),
            ticketsDone: $tickets->count(),
            tasksDone: $tasks->count(),
            onTimeRate: $dated === [] ? null : count(array_filter($dated, fn (AchievementItem $i): bool => $i->onTime === true)) / count($dated),
            averageHours: $hours === [] ? null : array_sum($hours) / count($hours),
            reopened: $this->reopened($user, $period),
            openNow: $this->tickets($user)->open()->count() + $this->tasks($user)->unfinished()->count(),
            overdueNow: $this->tickets($user)->overdue()->count() + $this->tasks($user)->overdue()->count(),
            previousDone: $this->tickets($user)->whereBetween('resolved_at', $previous)->count()
                + $this->tasks($user)->whereBetween('completed_at', $previous)->count(),
            items: $items,
        );
    }

    /** Database values are written in the application time zone. */
    private function stored(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone((string) config('app.timezone'));
    }

    /** @return Builder<Ticket> */
    private function tickets(User $user): Builder
    {
        return Ticket::query()->whereHas('assignees', fn (Builder $q) => $q->where('users.id', $user->getKey()));
    }

    /** @return Builder<Task> */
    private function tasks(User $user): Builder
    {
        return Task::query()->whereHas('assignees', fn (Builder $q) => $q->where('users.id', $user->getKey()));
    }

    /** @param array{CarbonImmutable, CarbonImmutable} $period */
    private function reopened(User $user, array $period): int
    {
        $tickets = TicketStatusHistory::query()
            ->where('to_status', TicketStatus::Reopened->value)
            ->whereBetween('created_at', $period)
            ->whereIn('ticket_id', $this->tickets($user)->select('tickets.id'))
            ->count();

        $tasks = ActivityLog::query()
            ->where('subject_type', (new Task)->getMorphClass())
            ->whereIn('subject_id', $this->tasks($user)->select('tasks.id'))
            ->where('properties->from', TaskStatus::Completed->value)
            ->whereBetween('created_at', $period)
            ->count();

        return $tickets + $tasks;
    }
}
