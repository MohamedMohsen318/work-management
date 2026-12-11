<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The numbers of the weekly email. The week is the seven full Cairo days before today; "overdue" is as of now.
 * The per-employee figures use the same achievement definition as the users page (AchievementCounts).
 */
class WeeklySummary
{
    public function __construct(private readonly AchievementCounts $achievements) {}

    /**
     * @return array{from: string, to: string, created: int, resolved: int, completed: int, overdue_tickets: int, overdue_tasks: int, employees: list<array{name: string, tickets: int, tasks: int, total: int}>}
     */
    public function build(): array
    {
        $today = CarbonImmutable::now(AchievementReport::TIMEZONE)->startOfDay();
        $from = $today->subDays(7);
        $to = $today->subSecond();
        $timezone = (string) config('app.timezone');
        $period = [$from->setTimezone($timezone), $to->setTimezone($timezone)];

        $users = User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $counts = $this->achievements->between($users->pluck('id')->all(), $period);

        return [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'created' => Ticket::query()->where('status', '!=', TicketStatus::Draft->value)->whereBetween('created_at', $period)->count(),
            'resolved' => Ticket::query()->whereBetween('resolved_at', $period)->count(),
            'completed' => Task::query()->whereBetween('completed_at', $period)->count(),
            'overdue_tickets' => Ticket::query()->overdue()->count(),
            'overdue_tasks' => Task::query()->overdue()->where('status', '!=', TaskStatus::Draft->value)->count(),
            'employees' => $users
                ->map(fn (User $u): array => ['name' => $u->name] + $counts[$u->id])
                ->filter(fn (array $row): bool => $row['total'] > 0)
                ->sortByDesc('total')->values()->all(),
        ];
    }
}
