<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The waiting counter replays the activity rows, and returns what the old history replay returned (paper 2.6.1). */
class WaitingCountersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_counter_equals_the_replay_of_the_activity_rows(): void
    {
        $waiting = [TicketStatus::WaitingForOperations, TicketStatus::WaitingForCustomerResponse, TicketStatus::OnHold];

        // Two tickets that sit in a waiting status now, one that moved out of one, one that never waited.
        foreach ([[TicketStatus::Open, TicketStatus::WaitingForOperations], [TicketStatus::Open, TicketStatus::OnHold], [TicketStatus::WaitingForCustomerResponse, TicketStatus::InProgress], [TicketStatus::Open]] as $path) {
            $ticket = Ticket::factory()->create(['status' => $path[0]]);
            $ticket->activities()->create(['action' => 'status_changed', 'to_status' => $path[0]->value, 'to_workflow_owner' => $path[0]->workflowOwner()?->value, 'created_at' => now()->subDays(3)]);

            foreach (array_slice($path, 1) as $step) {
                $ticket->activities()->create(['action' => 'status_changed', 'to_status' => $step->value, 'to_workflow_owner' => $step->workflowOwner()?->value, 'created_at' => now()->subDays(2)]);
                $ticket->forceFill(['status' => $step])->saveQuietly();
            }
        }

        $replay = TicketActivity::query()->whereNotNull('to_status')->orderBy('id')->get(['ticket_id', 'to_status'])
            ->groupBy('ticket_id')->map(fn ($rows) => $rows->last()->to_status?->value)
            ->filter(fn (?string $status): bool => in_array($status, array_map(fn (TicketStatus $s): string => $s->value, $waiting), true))
            ->count();

        $this->assertSame(2, $replay);
        $this->assertSame($replay, app(StatsService::class)->tickets()['waiting']['value']);
    }
}
