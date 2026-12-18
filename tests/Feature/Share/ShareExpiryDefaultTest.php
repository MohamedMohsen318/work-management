<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Models\Team;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** G-3 and Q-14b: a link ends after 90 days by default, and "no expiry" is the owner's choice alone. */
class ShareExpiryDefaultTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_link_with_no_date_lasts_the_ninety_day_default(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');

        $this->assertSame(90, TicketShareService::DEFAULT_EXPIRY_DAYS);
        $this->assertSame(now()->addDays(90)->endOfDay()->toDateTimeString(), $link->ticket->share_expires_at->toDateTimeString());
        $this->assertNotNull($link->expiresAt);
    }

    public function test_the_default_comes_from_the_configuration(): void
    {
        config(['security.share.default_expiry_days' => 30]);

        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');

        $this->assertSame(now()->addDays(30)->endOfDay()->toDateTimeString(), $link->ticket->share_expires_at->toDateTimeString());
    }

    public function test_a_link_created_without_a_date_stops_working_after_the_default(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');
        $url = $link->url();

        $this->travelTo($link->expiresAt->copy()->subSecond());
        $this->get($url)->assertOk();

        $this->travelTo($link->expiresAt->copy()->addSecond());
        $this->get($url)->assertNotFound();
    }

    public function test_an_explicit_date_wins_over_the_default(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), now()->addDays(3), 'en');

        $this->assertSame(now()->addDays(3)->endOfDay()->toDateTimeString(), $link->ticket->share_expires_at->toDateTimeString());
    }

    public function test_the_owner_can_create_a_link_that_never_expires(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.share', $ticket), ['never_expires' => '1'])->assertSessionHasNoErrors();

        $this->assertNull($ticket->refresh()->share_expires_at);
        $this->assertNotNull($ticket->share_token_hash);
    }

    public function test_anyone_else_who_asks_for_no_expiry_is_refused(): void
    {
        $team = Team::factory()->operations()->create();
        $manager = $this->makeUser('operationsManager', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $this->actingAs($manager);

        $this->post(route('tickets.share', $ticket), ['never_expires' => '1'])->assertSessionHasErrors('never_expires');
        $this->assertNull($ticket->refresh()->share_token_hash, 'a refused request writes nothing');

        // the same person may still create a link that ends
        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->refresh()->share_expires_at);
    }

    public function test_the_no_expiry_choice_is_offered_to_the_owner_and_nobody_else(): void
    {
        $team = Team::factory()->operations()->create();
        $manager = $this->makeUser('operationsManager', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);

        $this->actingAs($manager);
        $this->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('name="never_expires"', false);

        $this->signIn('admin');
        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('name="never_expires"', false);
    }
}
