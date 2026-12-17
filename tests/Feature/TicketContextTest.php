<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketCategory;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketContextTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(User $assignee, array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Checkout fails on mobile',
            'description' => 'Customers cannot pay from the phone.',
            'team_id' => auth()->user()?->team_id ?? Team::factory()->create()->id, // a member works in their own team
            'category' => TicketCategory::Bug->value,
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            'needs_tech' => '1',
            'assignee_ids' => [$assignee->id],
            'context' => [
                'source' => 'Support call',
                'impact' => 'All mobile orders blocked',
                'affected_parties' => 'Customers, Finance',
            ],
        ];
    }

    public function test_context_is_saved_when_a_ticket_is_created(): void
    {
        $actor = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $actor->team);

        $this->post(route('tickets.store'), $this->payload($assignee))->assertSessionHasNoErrors();

        // context is a JSON column: MySQL returns its keys in its own order, so order is not part of the value.
        $context = Ticket::query()->firstOrFail()->context;
        ksort($context);

        $this->assertSame([
            'affected_parties' => 'Customers, Finance',
            'impact' => 'All mobile orders blocked',
            'source' => 'Support call',
        ], $context);
    }

    public function test_context_is_updated_and_empty_values_are_dropped(): void
    {
        $actor = $this->signInIntake();
        $assignee = $this->makeUser('operationsMember', $actor->team);

        $this->post(route('tickets.store'), $this->payload($assignee))->assertSessionHasNoErrors();
        $ticket = Ticket::query()->firstOrFail();

        // editing a ticket is the assigned member's move in the five-role model, so the assignee sends the edit
        $this->actingAs($assignee)->put(route('tickets.update', $ticket), [
            'context' => ['source' => '', 'impact' => 'Only mobile', 'affected_parties' => ''],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['impact' => 'Only mobile'], $ticket->refresh()->context);
    }
}
