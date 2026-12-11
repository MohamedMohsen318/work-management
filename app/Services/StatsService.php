<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Support\Percent;
use Carbon\CarbonInterface;

/**
 * Header cards of the list pages. Each value comes with a delta against the previous 7 days.
 * "Previous" values are reconstructed from timestamps / status history (approximations are noted inline).
 */
class StatsService
{
    /** @return array<string, array{value:int, delta:?string}> */
    public function tickets(): array
    {
        $week = now()->subDays(7);
        $twoWeeks = now()->subDays(14);

        $open = Ticket::query()->open()->count();
        $openThen = Ticket::query()->where('created_at', '<=', $week)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $week))->count();

        $resolved = Ticket::query()->where('resolved_at', '>=', $week)->count();
        $resolvedThen = Ticket::query()->whereBetween('resolved_at', [$twoWeeks, $week])->count();

        $waiting = Ticket::query()->whereIn('status', $this->waiting())->count();
        $overdue = Ticket::query()->overdue()->count();

        return [
            'open' => $this->card($open, $openThen),
            'resolved' => $this->card($resolved, $resolvedThen),
            'waiting' => $this->card($waiting, $this->waitingAt($week)),
            'overdue' => $this->card($overdue, Ticket::query()->where('created_at', '<=', $week)->whereNotNull('due_date')->where('due_date', '<', $week)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $week))->count()),
        ];
    }

    /** @return array<string, array{value:int, delta:?string}> */
    public function tasks(): array
    {
        $week = now()->subDays(7);
        $twoWeeks = now()->subDays(14);

        $active = Task::query()->unfinished()->count();
        $activeThen = Task::query()->where('created_at', '<=', $week)->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>', $week))->count();

        $blocked = Task::query()->where('status', TaskStatus::Blocked->value)->count();
        // Approximation: tasks that were already blocked a week ago and still are.
        $blockedThen = Task::query()->where('status', TaskStatus::Blocked->value)->where('blocked_at', '<=', $week)->count();

        return [
            'active' => $this->card($active, $activeThen),
            'completed' => $this->card(Task::query()->where('completed_at', '>=', $week)->count(), Task::query()->whereBetween('completed_at', [$twoWeeks, $week])->count()),
            'blocked' => $this->card($blocked, $blockedThen),
            'overdue' => $this->card(Task::query()->overdue()->count(), Task::query()->unfinished()->whereNotNull('due_date')->whereDate('due_date', '<', $week->toDateString())->where('created_at', '<=', $week)->count()),
        ];
    }

    /** @return array<string, int> */
    public function sprints(): array
    {
        $counts = Sprint::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(SprintStatus::cases())->mapWithKeys(fn (SprintStatus $s): array => [$s->value => (int) ($counts[$s->value] ?? 0)])->all();
    }

    /** @return list<string> */
    private function waiting(): array
    {
        return [TicketStatus::WaitingForOperations->value, TicketStatus::WaitingForCustomerResponse->value, TicketStatus::OnHold->value];
    }

    /** Number of tickets that were in a waiting status at $moment (replayed from the status history). */
    private function waitingAt(CarbonInterface $moment): int
    {
        return TicketStatusHistory::query()->where('created_at', '<=', $moment)->orderBy('id')->get(['ticket_id', 'to_status'])
            ->groupBy('ticket_id')->map(fn ($rows) => $rows->last()->to_status->value)
            ->filter(fn (string $status): bool => in_array($status, $this->waiting(), true))->count();
    }

    /** @return array{value:int, delta:?string} */
    private function card(int $value, int $previous): array
    {
        return ['value' => $value, 'delta' => Percent::change($value, $previous, 0)];
    }
}
