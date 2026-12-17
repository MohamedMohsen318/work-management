<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\TicketListService;
use App\Services\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The customer filter and the Technical / Operations tabs, from the edges. (TicketCustomerAndTypeTest covers the
 * normal paths: saving, filtering, tab links, counts following the other filters.)
 */
class TicketTabsAndCustomerEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(string $title, bool $technical, array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + ['title' => $title, 'needs_tech' => $technical]);
    }

    /** @return array{all: int, technical: int, operations: int} */
    private function countsShownOn(string $html): array
    {
        $counts = [];

        foreach (['all', 'technical', 'operations'] as $tab) {
            $this->assertSame(1, preg_match('/data-type-count="'.$tab.'">\s*(\d+)\s*</', $html, $m), "The {$tab} counter is missing.");
            $counts[$tab] = (int) $m[1];
        }

        return $counts;
    }

    // ---------------------------------------------------------------- tabs

    public function test_deleted_tickets_are_in_neither_the_list_nor_the_counts(): void
    {
        $this->signIn();
        $this->ticket('Kept technical', true);
        $this->ticket('Deleted technical', true)->delete();
        $this->ticket('Deleted operations', false)->delete();

        $response = $this->get(route('tickets.index', ['type' => 'technical']))->assertOk();

        $response->assertSee('Kept technical')->assertDontSee('Deleted technical');
        $this->assertSame(['all' => 1, 'technical' => 1, 'operations' => 0], $this->countsShownOn($response->getContent()));
    }

    public function test_a_ticket_with_several_assignees_is_counted_once(): void
    {
        $this->signIn();
        $first = $this->makeUser();
        $second = $this->makeUser();
        $ticket = $this->ticket('Shared by two', true);
        $ticket->assignees()->attach([$first->id, $second->id]);

        $response = $this->get(route('tickets.index', ['assignee_id' => $first->id]))->assertOk();

        $this->assertSame(['all' => 1, 'technical' => 1, 'operations' => 0], $this->countsShownOn($response->getContent()));
    }

    public function test_the_counts_follow_status_and_customer_together(): void
    {
        $this->signIn();
        $this->ticket('A', true, ['customer' => 'Acme', 'status' => TicketStatus::Open]);
        $this->ticket('B', true, ['customer' => 'Acme', 'status' => TicketStatus::InProgress]);
        $this->ticket('C', false, ['customer' => 'Acme', 'status' => TicketStatus::Open]);
        $this->ticket('D', false, ['customer' => 'Globex', 'status' => TicketStatus::Open]);

        $response = $this->get(route('tickets.index', ['customer' => 'Acme', 'status' => TicketStatus::Open->value, 'type' => 'operations']))->assertOk();

        $this->assertSame(['all' => 2, 'technical' => 1, 'operations' => 1], $this->countsShownOn($response->getContent()));
        $this->assertSame(['C'], $response->viewData('tickets')->pluck('title')->all());
    }

    public function test_an_empty_tab_renders_with_a_zero_counter(): void
    {
        $this->signIn();
        $this->ticket('Only operations', false);

        $response = $this->get(route('tickets.index', ['type' => 'technical']))->assertOk();

        $this->assertSame(['all' => 1, 'technical' => 0, 'operations' => 1], $this->countsShownOn($response->getContent()));
        $this->assertSame(0, $response->viewData('tickets')->total());
    }

    public function test_the_tab_keeps_working_on_a_later_page(): void
    {
        $this->signIn();
        Ticket::factory()->count(25)->create(['needs_tech' => true]);
        Ticket::factory()->count(3)->create(['needs_tech' => false]);

        $response = $this->get(route('tickets.index', ['type' => 'technical', 'page' => 3]))->assertOk();

        $tickets = $response->viewData('tickets');
        $this->assertSame(25, $tickets->total());
        $this->assertSame(5, $tickets->count());
        $this->assertTrue($tickets->getCollection()->every(fn (Ticket $t): bool => $t->needs_tech === true));
        $this->assertSame(['all' => 28, 'technical' => 25, 'operations' => 3], $this->countsShownOn($response->getContent()));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function badTypeValues(): array
    {
        return [
            'an array' => [['type' => ['technical']]],
            'different case' => [['type' => 'Technical']],
            'upper case' => [['type' => 'OPERATIONS']],
            'with a space' => [['type' => 'technical ops']],
            'a number' => [['type' => '1']],
            'script' => [['type' => '<script>alert(1)</script>']],
            'sql' => [['type' => "technical' OR '1'='1"]],
        ];
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('badTypeValues')]
    public function test_anything_but_the_two_tab_names_is_rejected(array $query): void
    {
        $this->signIn();

        $this->get(route('tickets.index', $query))->assertSessionHasErrors('type');
    }

    public function test_an_empty_tab_value_means_no_tab(): void
    {
        $this->signIn();
        $this->ticket('Tech', true);
        $this->ticket('Ops', false);

        $response = $this->get(route('tickets.index', ['type' => '']))->assertOk();

        $this->assertSame(2, $response->viewData('tickets')->total());
    }

    public function test_the_list_needs_a_login_but_not_a_special_role(): void
    {
        $this->get(route('tickets.index', ['type' => 'technical']))->assertRedirect(route('login'));

        $this->signIn('stakeholder');
        $this->get(route('tickets.index', ['type' => 'technical', 'customer' => 'Acme']))->assertOk();
    }

    // ------------------------------------------------------------ customer

    public function test_an_arabic_customer_is_found_by_a_part_of_its_name(): void
    {
        $this->signIn();
        $this->ticket('Arabic one', true, ['customer' => 'شركة النور للتجارة']);
        $this->ticket('Other one', true, ['customer' => 'Globex']);

        $this->assertSame(['Arabic one'], $this->get(route('tickets.index', ['customer' => 'النور']))->viewData('tickets')->pluck('title')->all());
        $this->assertSame(['Arabic one'], $this->get(route('tickets.index', ['q' => 'للتجارة']))->viewData('tickets')->pluck('title')->all());
    }

    public function test_spaces_around_the_filter_value_do_not_hide_results(): void
    {
        $this->signIn();
        $this->ticket('Acme ticket', true, ['customer' => 'Acme Co']);

        $this->get(route('tickets.index', ['customer' => '   Acme   ']))->assertOk()->assertSee('Acme ticket');
    }

    public function test_the_filter_is_not_an_injection_point(): void
    {
        $this->signIn();
        $this->ticket('Acme ticket', true, ['customer' => 'Acme Co']);

        foreach (["' OR '1'='1", "Acme'; DROP TABLE tickets; --", '\\', '"', '%27%20OR%201=1'] as $payload) {
            $response = $this->get(route('tickets.index', ['customer' => $payload]))->assertOk();

            $this->assertSame(0, $response->viewData('tickets')->total(), "Customer filter {$payload} must match nothing.");
        }

        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_a_customer_name_longer_than_the_limit_is_refused_in_the_filter(): void
    {
        $this->signIn();

        $this->get(route('tickets.index', ['customer' => str_repeat('a', 151)]))->assertSessionHasErrors('customer');
        $this->get(route('tickets.index', ['customer' => str_repeat('a', 150)]))->assertSessionHasNoErrors();
    }

    public function test_a_hostile_customer_name_is_escaped_everywhere_it_is_printed(): void
    {
        $this->signIn();
        $payload = '"><script>alert(7)</script><b onmouseover=alert(8)>';
        $this->ticket('Hostile', true, ['customer' => $payload]);

        // In the row, in the suggestions list and, when it is typed in the filter, in the filter box.
        foreach ([route('tickets.index'), route('tickets.index', ['customer' => $payload]), route('tickets.index', ['q' => $payload])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('<script>alert(7)</script>', $html, "Unescaped customer on {$url}");
            $this->assertStringNotContainsString('<b onmouseover', $html, "Unescaped customer on {$url}");
        }
    }

    public function test_the_suggestion_list_stops_at_its_cap(): void
    {
        $team = Team::factory()->create();
        $author = $this->makeUser();

        Ticket::factory()->count(TicketListService::CUSTOMER_SUGGESTIONS + 1)
            ->sequence(fn ($sequence): array => ['customer' => sprintf('Customer %03d', $sequence->index)])
            ->create(['team_id' => $team->id, 'category' => TicketCategory::Bug, 'created_by' => $author->id]);

        $customers = app(TicketListService::class)->customers();

        $this->assertCount(TicketListService::CUSTOMER_SUGGESTIONS, $customers);
        $this->assertSame('Customer 000', $customers[0]);
        $this->assertSame('Customer 199', $customers[TicketListService::CUSTOMER_SUGGESTIONS - 1]);
    }

    public function test_the_customer_never_reaches_the_client_page_even_when_it_is_hostile(): void
    {
        $ticket = $this->ticket('Hostile', true, ['customer' => 'Secret Customer Omega']);
        $ticket = app(TicketShareService::class)->share($ticket, null, 'en');

        $this->get(route('public-ticket', ['token' => $ticket->share_token]))->assertOk()->assertDontSee('Secret Customer Omega');
    }
}
