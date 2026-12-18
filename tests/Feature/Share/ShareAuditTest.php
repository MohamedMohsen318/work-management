<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Enums\TicketActivityAction;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** G-2: who created, replaced or revoked a link, and when. Never the token itself. */
class ShareAuditTest extends TestCase
{
    use RefreshDatabase;

    private function rows(Ticket $ticket): Collection
    {
        return TicketActivity::query()
            ->where('ticket_id', $ticket->getKey())
            ->whereIn('action', [TicketActivityAction::ShareCreated->value, TicketActivityAction::ShareRotated->value, TicketActivityAction::ShareRevoked->value])
            ->orderBy('id')
            ->get();
    }

    public function test_creating_a_link_writes_one_share_created_row_with_the_actor(): void
    {
        $actor = $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();

        $rows = $this->rows($ticket);
        $this->assertCount(1, $rows);
        $this->assertSame(TicketActivityAction::ShareCreated, $rows->first()->action);
        $this->assertSame($actor->id, $rows->first()->actor_id);
    }

    public function test_replacing_a_link_writes_share_rotated(): void
    {
        $actor = $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();
        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();

        $events = $this->rows($ticket)->pluck('action')->all();
        $this->assertSame([TicketActivityAction::ShareCreated, TicketActivityAction::ShareRotated], $events);
    }

    public function test_revoking_writes_share_revoked(): void
    {
        $actor = $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();
        $this->delete(route('tickets.unshare', $ticket))->assertSessionHasNoErrors();

        $last = $this->rows($ticket)->last();
        $this->assertSame(TicketActivityAction::ShareRevoked, $last->action);
        $this->assertSame($actor->id, $last->actor_id);
    }

    public function test_no_activity_row_carries_the_token(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');
        app(TicketShareService::class)->share($link->ticket, null, 'en');
        app(TicketShareService::class)->revoke($link->ticket);

        foreach ($this->rows($link->ticket) as $row) {
            $this->assertStringNotContainsString($link->token, json_encode($row->meta, JSON_THROW_ON_ERROR));
        }
    }

    public function test_the_revocation_a_deploy_writes_is_recorded_and_asks_for_a_reissue(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        // exactly what M-4 writes for a ticket that held a link when the phase was applied
        TicketActivity::query()->create([
            'ticket_id' => $ticket->getKey(),
            'actor_id' => null,
            'action' => TicketActivityAction::ShareRevoked,
            'meta' => ['reason' => 'deploy'],
        ]);

        $this->assertTrue(app(TicketShareService::class)->needsReissue($ticket->fresh()));
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('data-share-reissue', false);
    }

    public function test_a_ticket_that_never_had_a_link_does_not_ask_for_a_reissue(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->assertFalse(app(TicketShareService::class)->needsReissue($ticket));
        $this->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('data-share-reissue', false);
    }

    public function test_a_system_revocation_has_no_causer(): void
    {
        $ticket = Ticket::factory()->create();
        $link = app(TicketShareService::class)->share($ticket, null, 'en');

        app(TicketShareService::class)->revoke($link->ticket);

        $this->assertNull($this->rows($ticket)->last()->actor_id, 'nobody was signed in, so the row names no causer');
        $this->assertNotInstanceOf(User::class, $this->rows($ticket)->last()->actor);
    }
}
