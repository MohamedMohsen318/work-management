<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use App\Services\Tech\Tickets\ShareLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketShareTest extends TestCase
{
    use RefreshDatabase;

    private function shared(array $attributes = [], string $locale = 'en'): ShareLink
    {
        return app(TicketShareService::class)->share(Ticket::factory()->create($attributes), null, $locale);
    }

    private function publicUrl(ShareLink $link): string
    {
        return $link->url();
    }

    // ------------------------------------------------------------ staff side

    public function test_an_admin_creates_a_link_and_the_page_shows_it_exactly_once(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors()->assertSessionHas('success', __('share.flash.created'));

        $flashed = session('share_link');
        $this->assertIsArray($flashed);
        $this->assertSame(48, strlen(substr($flashed['url'], -48)));

        $ticket->refresh();
        $this->assertNotNull($ticket->share_token_hash);
        $this->assertSame('en', $ticket->share_locale);

        // The link is shown once, on the page the redirect lands on, and only as a flash: the database has its hash.
        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('data-share-card', false)
            ->assertSee('data-share-once', false)
            ->assertSee($flashed['url'], false);

        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertDontSee($flashed['url'], false)
            ->assertSee('data-share-hint', false)
            ->assertSee($flashed['hint']);
    }

    public function test_an_assignee_can_share_and_stop_sharing(): void
    {
        // sharing is the owner's, the operations manager's, or the assigned operations member's
        $team = Team::factory()->operations()->create();
        $user = $this->makeUser('operationsMember', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $ticket->assignees()->attach($user->id);
        $this->actingAs($user);

        $this->post(route('tickets.share', $ticket))->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->refresh()->share_token_hash);

        $this->delete(route('tickets.unshare', $ticket))->assertSessionHas('success', __('share.flash.revoked'));
        $this->assertNull($ticket->refresh()->share_token_hash);
    }

    public function test_everyone_else_is_refused_and_does_not_see_the_card(): void
    {
        $ticket = Ticket::factory()->create();

        $creator = $this->signIn();
        $ticket->forceFill(['created_by' => $creator->id])->saveQuietly();

        $client = $this->makeUser('outsider');
        $ticket->followers()->attach($client->id); // a client reaches only the tickets they follow (T-02)

        // The project manager is no longer in this list: T-03 lets them share (TicketVisibilityTest).
        foreach ([$creator, $client] as $user) {
            $this->actingAs($user);
            $this->post(route('tickets.share', $ticket))->assertForbidden();
            $this->delete(route('tickets.unshare', $ticket))->assertForbidden();
            $this->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('data-share-card', false);
        }

        $this->assertNull($ticket->refresh()->share_token_hash);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.share', $ticket))->assertRedirect(route('login'));
        $this->delete(route('tickets.unshare', $ticket))->assertRedirect(route('login'));
    }

    public function test_the_expiry_date_is_validated_and_stored_as_the_end_of_that_day(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        foreach (['not-a-date', '31/12/2030', now()->subDay()->toDateString()] as $bad) {
            $this->post(route('tickets.share', $ticket), ['expires_at' => $bad])->assertSessionHasErrors('expires_at');
        }
        $this->assertNull($ticket->refresh()->share_token_hash);

        $this->post(route('tickets.share', $ticket), ['expires_at' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(3)->endOfDay()->toDateTimeString(), $ticket->refresh()->share_expires_at->toDateTimeString());

        $this->post(route('tickets.share', $ticket), ['expires_at' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertTrue($ticket->refresh()->share_expires_at->isFuture(), 'today is still allowed');
    }

    public function test_creating_a_new_link_kills_the_old_one(): void
    {
        $this->signIn('admin');
        $link = $this->shared();
        $old = $this->publicUrl($link);

        $this->post(route('tickets.share', $link->ticket))->assertSessionHasNoErrors();
        $new = session('share_link')['url'];

        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();
    }

    public function test_stopping_sharing_makes_the_link_return_404(): void
    {
        $this->signIn('admin');
        $link = $this->shared();
        $url = $this->publicUrl($link);

        $this->delete(route('tickets.unshare', $link->ticket))->assertSessionHasNoErrors();

        $this->get($url)->assertNotFound();
        $this->get(route('tickets.show', $link->ticket))->assertSee(__('share.card.not_shared'));
    }

    public function test_the_card_is_translated_in_arabic_and_names_the_link_language(): void
    {
        $this->signIn('admin')->update(['locale' => 'ar']);
        $link = $this->shared([], 'ar');

        $this->get(route('tickets.show', $link->ticket))->assertOk()
            ->assertSee(__('share.card.title', [], 'ar'))
            ->assertSee(__('share.card.language_note', ['language' => 'العربية'], 'ar'));
    }

    public function test_an_expired_link_is_flagged_on_the_card(): void
    {
        $this->signIn('admin');
        $link = $this->shared();
        $link->ticket->forceFill(['share_expires_at' => now()->subHour()])->saveQuietly();

        $this->get(route('tickets.show', $link->ticket))->assertOk()->assertSee('data-share-expired', false);
    }

    // ----------------------------------------------------------- public page

    public function test_a_guest_sees_the_client_summary_without_signing_in(): void
    {
        $link = $this->shared([
            'title' => 'Payments are delayed',
            'status' => TicketStatus::InProgress,
            'priority' => Priority::High,
            'description' => '<p>Hello <strong>client</strong></p>',
            'due_date' => now()->addDays(5),
        ]);

        $this->get($this->publicUrl($link))->assertOk()
            ->assertSee('data-public-ticket', false)
            ->assertSee($link->ticket->reference)
            ->assertSee('Payments are delayed')
            ->assertSee(TicketStatus::InProgress->label())
            ->assertSee(Priority::High->label())
            ->assertSee('<strong>client</strong>', false)
            ->assertSee('data-target-date', false)
            ->assertDontSee(route('tickets.show', $link->ticket), false)
            ->assertDontSee('data-share-card', false)
            ->assertDontSee('csrf-token', false);
    }

    public function test_the_page_is_not_indexable_cached_or_leaked_through_the_referrer(): void
    {
        $link = $this->shared();

        $response = $this->get($this->publicUrl($link))->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow, noarchive">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_no_internal_data_ever_reaches_the_page(): void
    {
        $team = Team::factory()->create(['name' => 'Secret Team Zeta']);
        $assignee = $this->makeUser(null, null, ['name' => 'Assignee Person Theta']);
        $creator = $this->makeUser(null, null, ['name' => 'Creator Person Iota']);
        $follower = $this->makeUser(null, null, ['name' => 'Follower Person Omicron']);

        $ticket = Ticket::factory()->create([
            'team_id' => $team->id,
            'category' => TicketCategory::Configuration,
            'created_by' => $creator->id,
            'needs_tech' => true,
            'context' => ['source' => 'Internal source nu', 'impact' => 'Internal impact xi'],
        ]);
        $ticket->assignees()->attach($assignee->id);
        $ticket->followers()->attach($follower->id);
        $ticket->comments()->forceCreate(['author_id' => $creator->id, 'body' => 'Internal comment kappa']);
        $ticket->links()->forceCreate(['user_id' => $creator->id, 'title' => 'Internal link lambda', 'url' => 'https://internal.example/doc']);
        $ticket->attachments()->forceCreate(['user_id' => $creator->id, 'disk' => 'attachments', 'path' => 'x/y.pdf', 'original_name' => 'internal-mu.pdf', 'mime_type' => 'application/pdf', 'size' => 10]);
        $link = app(TicketShareService::class)->share($ticket, null, 'en');

        $page = $this->get($this->publicUrl($link))->assertOk();

        foreach (['Secret Team Zeta', TicketCategory::Configuration->label(), 'Assignee Person Theta', $assignee->email, 'Creator Person Iota', $creator->email,
            'Follower Person Omicron', 'Internal comment kappa', 'Internal link lambda', 'internal.example', 'internal-mu.pdf',
            'Internal source nu', 'Internal impact xi'] as $secret) {
            $page->assertDontSee($secret);
        }
    }

    public function test_a_resolved_ticket_shows_its_result_and_summary(): void
    {
        $link = $this->shared();
        $link->ticket->forceFill(['status' => TicketStatus::Resolved, 'resolution_result' => 'fixed', 'resolution_summary' => "Restarted the sync job.\nAll orders recovered.", 'resolved_at' => now()])->saveQuietly();

        $this->get($this->publicUrl($link))->assertOk()
            ->assertSee('data-resolution', false)
            ->assertSee('Restarted the sync job.')
            ->assertSee(__('share.public.resolved_on'));
    }

    public function test_an_open_ticket_does_not_show_a_leftover_resolution(): void
    {
        $link = $this->shared(['status' => TicketStatus::Reopened, 'resolution_result' => 'fixed', 'resolution_summary' => 'Leftover note']);

        $this->get($this->publicUrl($link))->assertOk()->assertDontSee('data-resolution', false)->assertDontSee('Leftover note');
    }

    public function test_the_page_opens_in_the_language_stored_with_the_link(): void
    {
        $link = $this->shared(['due_date' => now()->addDay()], 'ar');

        $this->get($this->publicUrl($link))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('share.public.target_date', [], 'ar'))
            ->assertHeader('Content-Language', 'ar');

        $english = $this->shared(['due_date' => now()->addDay()], 'en');

        $this->get($this->publicUrl($english))->assertOk()->assertSee('dir="ltr"', false)->assertSee(__('share.public.target_date', [], 'en'))->assertHeader('Content-Language', 'en');
    }

    public function test_the_expiry_is_shown_to_the_client(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), now()->addDays(2), 'en');

        $this->get($this->publicUrl($link))->assertOk()
            ->assertSee(__('share.public.valid_until', ['date' => now()->addDays(2)->translatedFormat('M j, Y')]));
    }

    public function test_the_description_is_sanitised_again_on_the_public_page(): void
    {
        $link = $this->shared(['description' => '<p>safe</p><script>alert(1)</script><img src=x onerror=alert(1)>']);

        $this->get($this->publicUrl($link))->assertOk()
            ->assertSee('<p>safe</p>', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertDontSee('onerror=alert', false);
    }

    public function test_signed_in_staff_can_open_the_public_page_too(): void
    {
        $this->signIn();

        $this->get($this->publicUrl($this->shared()))->assertOk()->assertSee('data-public-ticket', false);
    }

    public function test_unknown_malformed_expired_and_deleted_links_all_return_404(): void
    {
        $this->get(route('public-ticket', ['token' => str_repeat('a', 48)]))->assertNotFound();
        $this->get('/s/short')->assertNotFound();
        $this->get('/s/'.str_repeat('!', 48))->assertNotFound();

        $expired = $this->shared();
        $expired->ticket->forceFill(['share_expires_at' => now()->subSecond()])->saveQuietly();
        $this->get($this->publicUrl($expired))->assertNotFound();

        $deleted = $this->shared();
        $deleted->ticket->delete();
        $this->get($this->publicUrl($deleted))->assertNotFound();
    }

    public function test_a_link_keeps_working_after_the_ticket_is_resolved(): void
    {
        $link = $this->shared();
        $link->ticket->forceFill(['status' => TicketStatus::Resolved, 'resolution_result' => 'fixed', 'resolution_summary' => 'Done', 'resolved_at' => now()])->saveQuietly();

        $this->get($this->publicUrl($link))->assertOk();
    }

    public function test_the_route_is_rate_limited(): void
    {
        $url = $this->publicUrl($this->shared());

        for ($i = 0; $i < 30; $i++) {
            $this->get($url)->assertOk();
        }

        $this->get($url)->assertStatus(429);
    }

    public function test_the_reference_does_not_open_the_public_page(): void
    {
        $link = $this->shared();

        $this->get('/s/'.$link->ticket->reference)->assertNotFound();
    }

    // -------------------------------------------------------------- plumbing

    public function test_the_content_language_header_follows_the_real_language_of_regular_pages(): void
    {
        $this->signIn()->update(['locale' => 'ar']);

        $this->get(route('overview'))->assertOk()->assertHeader('Content-Language', 'ar');
    }

    public function test_share_translations_exist_in_both_languages(): void
    {
        $en = require lang_path('en/share.php');
        $ar = require lang_path('ar/share.php');

        $this->assertSame(array_keys($en), array_keys($ar));

        foreach (array_keys($en) as $group) {
            $this->assertSame(array_keys($en[$group]), array_keys($ar[$group]), "group $group");
        }
    }
}
