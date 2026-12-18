<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ResolutionResult;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rules of the client share link (TicketShareService): hashed at rest, expiring by default, revocable. */
class TicketShareServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): TicketShareService
    {
        return app(TicketShareService::class);
    }

    public function test_sharing_mints_a_long_random_token_and_stores_only_its_hash_and_hint(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), null, 'ar');
        $stored = $link->ticket->fresh();

        $this->assertSame(TicketShareService::TOKEN_LENGTH, strlen($link->token));
        $this->assertMatchesRegularExpression('/\A'.TicketShareService::TOKEN_PATTERN.'\z/', $link->token);
        $this->assertSame(TicketShareService::hash($link->token), $stored->share_token_hash);
        $this->assertSame(substr($link->token, -TicketShareService::HINT_LENGTH), $stored->share_token_hint);
        $this->assertSame('ar', $stored->share_locale);
        $this->assertSame(now()->addDays(TicketShareService::DEFAULT_EXPIRY_DAYS)->endOfDay()->toDateTimeString(), $stored->share_expires_at->toDateTimeString());
    }

    public function test_sharing_again_replaces_the_token(): void
    {
        $ticket = Ticket::factory()->create();

        $first = $this->service()->share($ticket, null, 'en');
        $second = $this->service()->share($ticket, null, 'en');

        $this->assertNotSame($first->token, $second->token);
        $this->assertNull($this->service()->findActive($first->token));
        $this->assertNotNull($this->service()->findActive($second->token));
    }

    public function test_tokens_are_unique_per_ticket(): void
    {
        $a = $this->service()->share(Ticket::factory()->create(), null, 'en');
        $b = $this->service()->share(Ticket::factory()->create(), null, 'en');

        $this->assertNotSame($a->token, $b->token);
        $this->assertSame($a->ticket->getKey(), $this->service()->findActive($a->token)?->getKey());
        $this->assertSame($b->ticket->getKey(), $this->service()->findActive($b->token)?->getKey());
    }

    public function test_the_expiry_is_the_end_of_the_chosen_day(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), now()->addDays(3), 'en');

        $this->assertSame(now()->addDays(3)->endOfDay()->toDateTimeString(), $link->ticket->share_expires_at->toDateTimeString());
        $this->assertSame(now()->addDays(3)->endOfDay()->toDateTimeString(), $link->expiresAt?->toDateTimeString());
    }

    public function test_a_link_that_expires_today_is_still_valid_until_the_end_of_today(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), now(), 'en');

        $this->assertTrue($this->service()->isActive($link->ticket));
        $this->assertNotNull($this->service()->findActive($link->token));
    }

    public function test_an_unsupported_language_falls_back_to_the_application_default(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), null, 'xx');

        $this->assertSame(config('app.locale'), $link->ticket->share_locale);
        $this->assertSame(config('app.locale'), $this->service()->localeFor($link->ticket));

        $link->ticket->forceFill(['share_locale' => 'zz']);
        $this->assertSame(config('app.locale'), $this->service()->localeFor($link->ticket), 'a locale that is no longer supported is not used');
    }

    public function test_revoking_clears_the_hash_the_hint_the_expiry_and_the_language(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), now()->addDay(), 'ar');

        $revoked = $this->service()->revoke($link->ticket);

        $this->assertNull($revoked->share_token_hash);
        $this->assertNull($revoked->share_token_hint);
        $this->assertNull($revoked->share_expires_at);
        $this->assertNull($revoked->share_locale);
        $this->assertNull($this->service()->findActive($link->token));
        $this->assertFalse($this->service()->isActive($revoked));
    }

    public function test_sharing_and_revoking_do_not_touch_last_updated(): void
    {
        $ticket = Ticket::factory()->create(['updated_at' => now()->subDays(3)]);
        $before = $ticket->fresh()->updated_at->toDateTimeString();

        $shared = $this->service()->share($ticket, null, 'en');
        $this->assertSame($before, $shared->ticket->updated_at->toDateTimeString());

        $revoked = $this->service()->revoke($shared->ticket);
        $this->assertSame($before, $revoked->updated_at->toDateTimeString());
    }

    public function test_only_a_valid_active_token_finds_the_ticket(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), null, 'en');

        $this->assertSame($link->ticket->getKey(), $this->service()->findActive($link->token)?->getKey());
        $this->assertNull($this->service()->findActive(str_repeat('a', TicketShareService::TOKEN_LENGTH)), 'unknown token');
        $this->assertNull($this->service()->findActive(substr($link->token, 0, 20)), 'too short');
        $this->assertNull($this->service()->findActive($link->token.'x'), 'too long');
        $this->assertNull($this->service()->findActive(str_repeat('!', TicketShareService::TOKEN_LENGTH)), 'wrong characters');
        $this->assertNull($this->service()->findActive(''), 'empty');
    }

    public function test_an_expired_link_finds_nothing(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), null, 'en');
        $link->ticket->forceFill(['share_expires_at' => now()->subSecond()])->saveQuietly();

        $this->assertNull($this->service()->findActive($link->token));
        $this->assertFalse($this->service()->isActive($link->ticket->fresh()));
    }

    public function test_a_deleted_ticket_finds_nothing(): void
    {
        $link = $this->service()->share(Ticket::factory()->create(), null, 'en');
        $link->ticket->delete();

        $this->assertNull($this->service()->findActive($link->token));
    }

    public function test_the_public_view_is_a_whitelist(): void
    {
        $view = $this->service()->publicView(Ticket::factory()->create());

        $this->assertEqualsCanonicalizing(
            ['reference', 'title', 'description', 'status', 'priority', 'created_at', 'updated_at', 'due_date', 'resolution', 'expires_at'],
            array_keys($view),
        );
    }

    public function test_the_resolution_is_exposed_only_while_the_ticket_is_closed(): void
    {
        $resolved = Ticket::factory()->resolved()->create(['resolution_summary' => 'Fixed the sync job.']);
        $view = $this->service()->publicView($resolved);

        $this->assertSame(ResolutionResult::Fixed, $view['resolution']['result']);
        $this->assertSame('Fixed the sync job.', $view['resolution']['summary']);

        $reopened = Ticket::factory()->create(['status' => TicketStatus::Reopened, 'resolution_result' => ResolutionResult::Fixed, 'resolution_summary' => 'Leftover']);

        $this->assertNull($this->service()->publicView($reopened)['resolution'], 'a reopened ticket must not show its old resolution');
    }

    public function test_the_route_constraint_matches_the_token_pattern(): void
    {
        $route = app('router')->getRoutes()->getByName('public-ticket');

        $this->assertNotNull($route);
        $this->assertSame(TicketShareService::TOKEN_PATTERN, $route->wheres['token']);
    }

    public function test_is_active_follows_the_stored_state(): void
    {
        $ticket = Ticket::factory()->create();
        $this->assertFalse($this->service()->isActive($ticket), 'never shared');

        $link = $this->service()->share($ticket, null, 'en');
        $this->assertTrue($this->service()->isActive($link->ticket));

        $link->ticket->share_expires_at = now()->subMinute();
        $this->assertFalse($this->service()->isActive($link->ticket));
    }
}
