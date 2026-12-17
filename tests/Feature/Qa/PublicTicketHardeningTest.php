<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\TicketStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\AttachmentService;
use App\Services\TicketService;
use App\Services\TicketShareService;
use Carbon\Carbon;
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
 */
class PublicTicketHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function shared(array $attributes = []): Ticket
    {
        return app(TicketShareService::class)->share(Ticket::factory()->create($attributes), null, 'en');
    }

    private function urlOf(Ticket $ticket): string
    {
        return route('public-ticket', ['token' => $ticket->share_token]);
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
        $ticket = $this->shared();
        $before = $ticket->fresh()->only(['title', 'description', 'status', 'priority', 'share_token', 'updated_at', 'deleted_at']);

        $this->call($method, $this->urlOf($ticket), ['title' => 'Defaced', 'status' => 'resolved', 'body' => 'a client reply'])->assertStatus(405);
        $this->json($method, $this->urlOf($ticket), ['title' => 'Defaced'])->assertStatus(405);

        $this->assertEquals($before, $ticket->fresh()->only(array_keys($before)));
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_a_client_cannot_upload_anything(): void
    {
        Storage::fake(AttachmentService::DISK);
        $ticket = $this->shared();

        $this->post($this->urlOf($ticket), ['files' => [UploadedFile::fake()->create('evidence.pdf', 5)]])->assertStatus(405);
        $this->post($this->urlOf($ticket), ['attachments' => [UploadedFile::fake()->create('evidence.pdf', 5)]])->assertStatus(405);

        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk(AttachmentService::DISK)->allFiles());
    }

    public function test_a_guest_cannot_reach_the_staff_write_routes_through_the_client_ticket(): void
    {
        $ticket = $this->shared();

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
        // a legal move that keeps the ticket in its own team (paper 4.2: open -> on hold); what the page must hide does
        // not depend on the status
        app(TicketService::class)->changeStatus($ticket->fresh(), TicketStatus::OnHold, $actor);

        $ticket = app(TicketShareService::class)->share($ticket->fresh(), null, 'en');
        $page = $this->get($this->urlOf($ticket))->assertOk();
        $html = $page->getContent();

        foreach (['Hidden Team Upsilon', 'Actor Person Tau', 'actor.tau.77', 'actor.tau@example.test', 'Internal task sigma',
            'tickets/'.$ticket->id, 'ticket_id', 'needs_tech', 'created_by', 'share_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "'{$secret}' must never appear on the client page");
        }

        $this->assertStringNotContainsString('"id":'.$ticket->id, $html);
    }

    public function test_the_view_data_is_exactly_the_whitelist(): void
    {
        $view = app(TicketShareService::class)->publicView($this->shared());

        $this->assertEqualsCanonicalizing(
            ['reference', 'title', 'description', 'status', 'priority', 'created_at', 'updated_at', 'due_date', 'resolution', 'expires_at'],
            array_keys($view),
            'A new field on the client page needs a security review: update this list on purpose.',
        );
    }

    // ------------------------------------------------------------ hostile content

    public function test_a_hostile_title_is_escaped(): void
    {
        $ticket = $this->shared(['title' => '<script>alert("title")</script><img src=x onerror=alert(1)>']);

        $html = $this->get($this->urlOf($ticket))->assertOk()->getContent();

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
        $ticket = $this->shared();
        $ticket->forceFill(['description' => $description])->saveQuietly(); // as if it had slipped past the form

        $html = $this->get($this->urlOf($ticket))->assertOk()->getContent();

        $this->assertStringNotContainsString($mustNotAppear, $html);
    }

    // ------------------------------------------------------------ brute force

    public function test_wrong_guesses_use_up_the_same_budget_as_real_visits(): void
    {
        $ticket = $this->shared();

        for ($i = 0; $i < 30; $i++) {
            $this->get(route('public-ticket', ['token' => Str::random(48)]))->assertNotFound();
        }

        $blocked = $this->get($this->urlOf($ticket));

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
        $ticket = $this->shared();
        $again = app(TicketShareService::class)->share($ticket, null, 'en');

        $this->assertSame(48, strlen($ticket->share_token));
        $this->assertGreaterThanOrEqual(40, TicketShareService::TOKEN_LENGTH);
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]{48}\z/', $ticket->share_token);
        $this->assertNotSame($ticket->share_token, $again->share_token, 'A new link must be a new token.');
        $this->assertStringNotContainsString(strtolower($ticket->reference), strtolower($ticket->share_token));
    }

    public function test_two_tickets_can_never_share_a_token(): void
    {
        $first = $this->shared();

        $this->expectException(QueryException::class);

        Ticket::factory()->create(['share_token' => $first->share_token]);
    }

    public function test_a_hundred_links_are_all_different(): void
    {
        $tokens = [];

        foreach (Ticket::factory()->count(100)->create() as $ticket) {
            $tokens[] = app(TicketShareService::class)->share($ticket, null, 'en')->share_token;
        }

        $this->assertCount(100, array_unique($tokens));
    }

    // ------------------------------------------------------------ link lifetime

    public function test_a_link_without_an_end_date_works_for_years(): void
    {
        $url = $this->urlOf($this->shared());

        $this->travel(5)->years();

        $this->get($url)->assertOk();
    }

    public function test_a_link_with_an_end_date_works_until_the_end_of_that_day(): void
    {
        $ticket = app(TicketShareService::class)->share(Ticket::factory()->create(), Carbon::today(), 'en');
        $url = $this->urlOf($ticket);

        $this->travelTo(Carbon::today()->endOfDay()->subSecond());
        $this->get($url)->assertOk();

        $this->travelTo(Carbon::today()->addDay()->startOfDay()->addSecond());
        $this->get($url)->assertNotFound();
    }

    public function test_a_link_works_whatever_the_ticket_status(): void
    {
        foreach (TicketStatus::cases() as $status) {
            $factory = $status->isClosed() ? Ticket::factory()->resolved() : Ticket::factory();
            $ticket = app(TicketShareService::class)->share($factory->create(['status' => $status]), null, 'en');

            $this->get($this->urlOf($ticket))->assertOk();
        }
    }

    /**
     * Pins today's behaviour so a change is a decision: deleting a ticket does not erase its token, so when the
     * ticket is restored the old link opens again. (There is no restore screen, only code can do it.)
     */
    public function test_a_restored_ticket_brings_its_old_link_back(): void
    {
        $ticket = $this->shared();
        $url = $this->urlOf($ticket);

        $ticket->delete();
        $this->get($url)->assertNotFound();

        $ticket->restore();
        $this->get($url)->assertOk();
    }

    public function test_the_last_link_wins_when_a_new_one_is_created_twice_in_a_row(): void
    {
        $service = app(TicketShareService::class);
        $ticket = Ticket::factory()->create();

        $first = $service->share($ticket, null, 'en')->share_token;
        $second = $service->share($ticket, null, 'en')->share_token;

        $this->get(route('public-ticket', ['token' => $first]))->assertNotFound();
        $this->get(route('public-ticket', ['token' => $second]))->assertOk();
        $this->assertSame(1, Ticket::query()->whereNotNull('share_token')->count());
    }
}
