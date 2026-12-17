<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Support\Percent;
use Carbon\CarbonInterface;

/**
 * Header cards of the list pages. Each value comes with a delta against the previous 7 days.
 * "Previous" values are reconstructed from timestamps / status history (approximations are noted inline).
 */
class StatsService
{
    /**
     * With a viewer every number is computed over the tickets that person may see (Ticket::visibleTo); without one
     * (jobs, raw numbers) every ticket is counted, as before.
     *
     * @return array<string, array{value:int, delta:?string}>
     */
    public function tickets(?User $viewer = null): array
    {
        $week = now()->subDays(7);
        $twoWeeks = now()->subDays(14);
        $tickets = fn () => Ticket::query()->when($viewer, fn ($q, User $v) => $q->visibleTo($v));

        $open = $tickets()->open()->count();
        $openThen = $tickets()->where('created_at', '<=', $week)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $week))->count();

        $resolved = $tickets()->where('resolved_at', '>=', $week)->count();
        $resolvedThen = $tickets()->whereBetween('resolved_at', [$twoWeeks, $week])->count();

        $waiting = $tickets()->whereIn('status', $this->waiting())->count();
        $overdue = $tickets()->overdue()->count();

        return [
            'open' => $this->card($open, $openThen),
            'resolved' => $this->card($resolved, $resolvedThen),
            'waiting' => $this->card($waiting, $this->waitingAt($week, $viewer)),
            'overdue' => $this->card($overdue, $tickets()->where('created_at', '<=', $week)->whereNotNull('due_date')->where('due_date', '<', $week)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $week))->count()),
        ];
    }

    /**
     * Counts every task (no viewer), with the same rule as TaskStatsService::for(): TaskStatus::countsAsOpen().
     *
     * @return array<string, array{value:int, delta:?string}>
     */
    public function tasks(): array
    {
        $week = now()->subDays(7);
        $twoWeeks = now()->subDays(14);

        $active = Task::query()->countsAsOpen()->count();
        $activeThen = Task::query()->openAt($week)->count();

        $blocked = Task::query()->where('status', TaskStatus::Blocked->value)->count();
        // Approximation: tasks that were already blocked a week ago and still are.
        $blockedThen = Task::query()->where('status', TaskStatus::Blocked->value)->where('blocked_at', '<=', $week)->count();

        return [
            'active' => $this->card($active, $activeThen),
            'completed' => $this->card(Task::query()->where('completed_at', '>=', $week)->count(), Task::query()->whereBetween('completed_at', [$twoWeeks, $week])->count()),
            'blocked' => $this->card($blocked, $blockedThen),
            'overdue' => $this->card(Task::query()->overdue()->count(), Task::query()->countsAsOpen()->dueBefore($week)->where('created_at', '<=', $week)->count()),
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

    /**
     * Number of tickets that were in a waiting status at $moment, replayed from the ticket activity rows: every move
     * writes exactly one row carrying the status it landed in (paper 4.5), so the replay reads one table.
     */
    private function waitingAt(CarbonInterface $moment, ?User $viewer = null): int
    {
        return TicketActivity::query()->where('created_at', '<=', $moment)->whereNotNull('to_status')->orderBy('id')
            ->when($viewer, fn ($q, User $v) => $q->whereIn('ticket_id', Ticket::query()->visibleTo($v)->select('tickets.id')))
            ->get(['ticket_id', 'to_status'])
            ->groupBy('ticket_id')->map(fn ($rows) => $rows->last()->to_status?->value)
            ->filter(fn (?string $status): bool => $status !== null && in_array($status, $this->waiting(), true))->count();
    }

    /** @return array{value:int, delta:?string} */
    private function card(int $value, int $previous): array
    {
        return ['value' => $value, 'delta' => Percent::change($value, $previous, 0)];
    }
}
