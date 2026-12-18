<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\TicketStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\AttachmentService;
use App\Services\Tech\Tickets\ShareLink;
use App\Services\Tech\Tickets\TicketService;
use App\Services\Tech\Tickets\TicketShareService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The client page (/s/{token}) is read-only and shows a whitelist of fields. These tests attack it from the
 * outside: every way of writing, every internal field, hostile content, brute force, link lifetime.
 * (TicketShareTest already covers the happy path, expiry, revocation, headers and the basic leak check.)
 *
 * Phase 3 changed two of them on purpose: a link now expires by default, and deleting a ticket no longer leaves a
 * working link behind for a restore to reopen (6.2, G-3 and G-4).
 */
class PublicTicketHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function link(Ticket $ticket, ?CarbonInterface $expiresOn = null): ShareLink
    {
        return app(TicketShareService::class)->share($ticket, $expiresOn, 'en');
    }

    private function shared(array $attributes = []): ShareLink
    {
        return $this->link(Ticket::factory()->create($attributes));
    }

    private function urlOf(ShareLink $link): string
    {
        return $link->url();
    }

    // ------------------------------------------------------------ read only

    /** @return array<string, array{0: string}> */
    public static function writeMethods(): array
    {
        return ['POST' => ['POST'], 'PUT' => ['PUT'], 'PATCH' => ['PATCH'], 'DELETE' => ['DELETE']];
    }

    #[DataProvider('writeMethods')]
    public function test_the_client_page_refuses_every_way_of_writing(string $method): void
    {
        $link = $this->shared();
        $ticket = $link->ticket;
        $before = $ticket->fresh()->only(['title', 'description', 'status', 'priority', 'share_token_hash', 'updated_at', 'deleted_at']);

        $this->call($method, $this->urlOf($link), ['title' => 'Defaced', 'status' => 'resolved', 'body' => 'a client reply'])->assertStatus(405);
        $this->json($method, $this->urlOf($link), ['title' => 'Defaced'])->assertStatus(405);

        $this->assertEquals($before, $ticket->fresh()->only(array_keys($before)));
        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_a_client_cannot_upload_anything(): void
    {
        Storage::fake(AttachmentService::DISK);
        $link = $this->shared();

        $this->post($this->urlOf($link), ['files' => [UploadedFile::fake()->create('evidence.pdf', 5)]])->assertStatus(405);
        $this->post($this->urlOf($link), ['attachments' => [UploadedFile::fake()->create('evidence.pdf', 5)]])->assertStatus(405);

        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk(AttachmentService::DISK)->allFiles());
    }

    public function test_a_guest_cannot_reach_the_staff_write_routes_through_the_client_ticket(): void
    {
        $link = $this->shared();
        $ticket = $link->ticket;

        // Same ticket, the staff URLs: a client link is not a login.
        $this->post(route('tickets.comments.store', $ticket), ['body' => 'hi'])->assertRedirect(route('login'));
        $this->post(route('tickets.attachments.store', $ticket), [])->assertRedirect(route('login'));
        $this->patch(route('tickets.status', $ticket), ['status' => 'resolved'])->assertRedirect(route('login'));
        $this->get(route('tickets.show', $ticket))->assertRedirect(route('login'));
    }

    public function test_the_page_has_no_form_field_or_upload_control(): void
    {
        $html = $this->get($this->urlOf($this->shared()))->assertOk()->getContent();

        foreach (['<form', '<textarea', '<input', '<select', 'enctype', 'type="file"', 'multipart'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, "The client page must not contain {$needle}");
        }
    }

    // ---------------------------------------------------------- no internal field

    public function test_activity_history_tasks_and_ids_never_reach_the_client(): void
    {
        $team = Team::factory()->operations()->create(['name' => 'Hidden Team Upsilon']);
        $actor = $this->makeUser('operationsManager', $team, ['name' => 'Actor Person Tau', 'username' => 'actor.tau.77', 'email' => 'actor.tau@example.test']);
        $ticket = Ticket::factory()->create(['team_id' => $team->id, 'created_by' => $actor->id, 'needs_tech' => true]);
        $ticket->assignees()->attach($actor->id);

        Task::factory()->create(['ticket_id' => $ticket->id, 'team_id' => $team->id, 'title' => 'Internal task sigma']);
        // a legal move that keeps the ticket in its own team (open -> on hold); what the page must hide does
        // not depend on the status
        app(TicketService::class)->changeStatus($ticket->fresh(), TicketStatus::OnHold, $actor);

        $link = $this->link($ticket->fresh());
        $page = $this->get($this->urlOf($link))->assertOk();
        $html = $page->getContent();

        foreach (['Hidden Team Upsilon', 'Actor Person Tau', 'actor.tau.77', 'actor.tau@example.test', 'Internal task sigma',
            'tickets/'.$ticket->id, 'ticket_id', 'needs_tech', 'created_by', 'share_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "'{$secret}' must never appear on the client page");
        }

        $this->assertStringNotContainsString('"id":'.$ticket->id, $html);
    }

    public function test_the_view_data_is_exactly_the_whitelist(): void
    {
        $view = app(TicketShareService::class)->publicView($this->shared()->ticket);

        $this->assertEqualsCanonicalizing(
            ['reference', 'title', 'description', 'status', 'priority', 'created_at', 'updated_at', 'due_date', 'resolution', 'expires_at'],
            array_keys($view),
            'A new field on the client page needs a security review: update this list on purpose.',
        );
    }

    // ------------------------------------------------------------ hostile content

    public function test_a_hostile_title_is_escaped(): void
    {
        $link = $this->shared(['title' => '<script>alert("title")</script><img src=x onerror=alert(1)>']);

        $html = $this->get($this->urlOf($link))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert("title")</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /** @return array<string, array{0: string, 1: string}> description saved straight into the database => text that must not come out */
    public static function hostileDescriptions(): array
    {
        return [
            'event handler' => ['<p onclick="stealCookie()">hello</p>', 'stealCookie'],
            'image error handler' => ['<img src="x" onerror="stealCookie()">', 'stealCookie'],
            'script tag' => ['<script>stealCookie()</script>', 'stealCookie()'],
            'javascript link' => ['<a href="javascript:stealCookie()">click</a>', 'javascript:stealCookie'],
            'iframe' => ['<iframe src="https://evil.example/frame"></iframe>', 'evil.example/frame'],
            'svg onload' => ['<svg onload="stealCookie()"></svg>', 'stealCookie'],
            'form to another site' => ['<form action="https://evil.example/login"><input name="password"></form>', 'evil.example/login'],
            'style block' => ['<style>body{display:none}</style>', 'body{display:none}'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example/m">', 'evil.example/m'],
            'data uri link' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>', 'data:text/html'],
        ];
    }

    #[DataProvider('hostileDescriptions')]
    public function test_a_hostile_description_is_sanitised_on_the_way_out(string $description, string $mustNotAppear): void
    {
        $link = $this->shared();
        $link->ticket->forceFill(['description' => $description])->saveQuietly(); // as if it had slipped past the form

        $html = $this->get($this->urlOf($link))->assertOk()->getContent();

        $this->assertStringNotContainsString($mustNotAppear, $html);
    }

    // ------------------------------------------------------------ brute force

    public function test_wrong_guesses_use_up_the_same_budget_as_real_visits(): void
    {
        $link = $this->shared();

        for ($i = 0; $i < 30; $i++) {
            $this->get(route('public-ticket', ['token' => Str::random(48)]))->assertNotFound();
        }

        $blocked = $this->get($this->urlOf($link));

        $blocked->assertStatus(429);
        $this->assertNotNull($blocked->headers->get('Retry-After'));
    }

    public function test_the_limit_is_per_visitor_not_global(): void
    {
        $url = $this->urlOf($this->shared());

        for ($i = 0; $i < 30; $i++) {
            $this->get($url)->assertOk();
        }
        $this->get($url)->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->get($url)->assertOk();
    }

    public function test_guesses_that_do_not_look_like_a_token_are_refused_before_any_lookup(): void
    {
        $this->shared();
        $this->mock(TicketShareService::class, fn ($mock) => $mock->shouldNotReceive('findActive'));

        foreach (['short', str_repeat('a', 47), str_repeat('a', 49), str_repeat('-', 48), str_repeat('a', 47).'%', str_repeat('%00', 24)] as $guess) {
            $this->get('/s/'.$guess)->assertNotFound();
        }
    }

    // ---------------------------------------------------------------- the token

    public function test_the_token_is_long_random_and_not_derived_from_the_ticket(): void
    {
        $link = $this->shared();
        $again = $this->link($link->ticket);

        $this->assertSame(48, strlen($link->token));
        $this->assertGreaterThanOrEqual(40, TicketShareService::TOKEN_LENGTH);
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]{48}\z/', $link->token);
        $this->assertNotSame($link->token, $again->token, 'A new link must be a new token.');
        $this->assertStringNotContainsString(strtolower($link->ticket->reference), strtolower($link->token));
    }

    public function test_two_tickets_can_never_share_a_token(): void
    {
        $first = $this->shared();

        $this->expectException(QueryException::class);

        Ticket::factory()->create(['share_token_hash' => $first->ticket->share_token_hash]);
    }

    public function test_a_hundred_links_are_all_different(): void
    {
        $tokens = [];

        foreach (Ticket::factory()->count(100)->create() as $ticket) {
            $tokens[] = $this->link($ticket)->token;
        }

        $this->assertCount(100, array_unique($tokens));
    }

    // ------------------------------------------------------------ link lifetime

    public function test_a_link_created_without_a_date_lasts_the_ninety_day_default(): void
    {
        $link = $this->shared();
        $url = $this->urlOf($link);

        $this->travel(89)->days();
        $this->get($url)->assertOk();

        $this->travel(2)->days();
        $this->get($url)->assertNotFound();
    }

    public function test_a_link_with_an_end_date_works_until_the_end_of_that_day(): void
    {
        $link = $this->link(Ticket::factory()->create(), Carbon::today());
        $url = $this->urlOf($link);

        $this->travelTo(Carbon::today()->endOfDay()->subSecond());
        $this->get($url)->assertOk();

        $this->travelTo(Carbon::today()->addDay()->startOfDay()->addSecond());
        $this->get($url)->assertNotFound();
    }

    public function test_a_link_works_whatever_the_ticket_status(): void
    {
        foreach (TicketStatus::cases() as $status) {
            $factory = $status->isClosed() ? Ticket::factory()->resolved() : Ticket::factory();
            $link = $this->link($factory->create(['status' => $status]));

            $this->get($this->urlOf($link))->assertOk();
        }
    }

    /**
     * The deliberate change of phase 3 (6.2, G-4): deleting a ticket clears the hash in the same transaction, so a
     * restored ticket comes back without a link. Before, the restore silently reopened the old link.
     */
    public function test_a_restored_ticket_does_not_bring_its_old_link_back(): void
    {
        $link = $this->shared();
        $url = $this->urlOf($link);

        app(TicketService::class)->delete($link->ticket);
        $this->get($url)->assertNotFound();
        $this->assertNull(Ticket::withTrashed()->find($link->ticket->id)?->share_token_hash);

        Ticket::withTrashed()->find($link->ticket->id)?->restore();
        $this->get($url)->assertNotFound();
    }

    public function test_the_last_link_wins_when_a_new_one_is_created_twice_in_a_row(): void
    {
        $ticket = Ticket::factory()->create();

        $first = $this->link($ticket);
        $second = $this->link($ticket);

        $this->get($this->urlOf($first))->assertNotFound();
        $this->get($this->urlOf($second))->assertOk();
        $this->assertSame(1, Ticket::query()->whereNotNull('share_token_hash')->count());
    }
}
