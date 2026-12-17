<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Ticket;
use App\Services\TicketService;
use App\Services\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** G-4 (paper 6.2): deleting a ticket clears its link, so a restore cannot silently reopen it. */
class ShareRevocationOnDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_ticket_clears_its_link_and_records_the_revocation(): void
    {
        $ticket = Ticket::factory()->create();
        $link = app(TicketShareService::class)->share($ticket, null, 'en');

        app(TicketService::class)->delete($link->ticket);

        $trashed = Ticket::withTrashed()->findOrFail($ticket->id);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertNull($trashed->share_token_hash);
        $this->assertNull($trashed->share_token_hint);
        $this->assertNull($trashed->share_expires_at);
        $this->assertNull(app(TicketShareService::class)->findActive($link->token));

        $this->assertTrue(ActivityLog::query()
            ->where('subject_type', $ticket->getMorphClass())
            ->where('subject_id', $ticket->id)
            ->where('event', ActivityEvent::ShareRevoked->value)
            ->exists());
    }

    public function test_the_link_is_dead_before_and_after_a_restore(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');
        $url = $link->url();

        app(TicketService::class)->delete($link->ticket);
        $this->get($url)->assertNotFound();

        Ticket::withTrashed()->findOrFail($link->ticket->id)->restore();

        $this->get($url)->assertNotFound();
    }

    public function test_deleting_a_ticket_without_a_link_writes_no_share_activity(): void
    {
        $ticket = Ticket::factory()->create();

        app(TicketService::class)->delete($ticket);

        $this->assertSame(0, ActivityLog::query()
            ->where('subject_id', $ticket->id)
            ->whereIn('event', [ActivityEvent::ShareRevoked->value, ActivityEvent::ShareCreated->value])
            ->count());
    }
}
