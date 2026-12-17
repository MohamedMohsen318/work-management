<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\TicketListService;
use App\Services\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The company filter and the Technical / Operations tabs, from the edges. (TicketCustomerAndTypeTest covers the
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

    public function test_the_counts_follow_status_and_company_together(): void
    {
        $this->signIn();
        $acme = Company::factory()->create(['name' => 'Acme']);
        $globex = Company::factory()->create(['name' => 'Globex']);
        $this->ticket('A', true, ['company_id' => $acme->id, 'status' => TicketStatus::Open]);
        $this->ticket('B', true, ['company_id' => $acme->id, 'status' => TicketStatus::InProgress]);
        $this->ticket('C', false, ['company_id' => $acme->id, 'status' => TicketStatus::Open]);
        $this->ticket('D', false, ['company_id' => $globex->id, 'status' => TicketStatus::Open]);

        $response = $this->get(route('tickets.index', ['company' => 'Acme', 'status' => TicketStatus::Open->value, 'type' => 'operations']))->assertOk();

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
        $this->get(route('tickets.index', ['type' => 'technical', 'company' => 'Acme']))->assertOk();
    }

    // ------------------------------------------------------------ company

    public function test_an_arabic_company_is_found_by_a_part_of_its_name(): void
    {
        $this->signIn();
        $alnoor = Company::factory()->create(['name' => 'شركة النور للتجارة']);
        $globex = Company::factory()->create(['name' => 'Globex']);
        $this->ticket('Arabic one', true, ['company_id' => $alnoor->id]);
        $this->ticket('Other one', true, ['company_id' => $globex->id]);

        $this->assertSame(['Arabic one'], $this->get(route('tickets.index', ['company' => 'النور']))->assertOk()->viewData('tickets')->pluck('title')->all());
        $this->assertSame(['Arabic one'], $this->get(route('tickets.index', ['q' => 'للتجارة']))->assertOk()->viewData('tickets')->pluck('title')->all());
    }

    public function test_spaces_around_the_filter_value_do_not_hide_results(): void
    {
        $this->signIn();
        $acme = Company::factory()->create(['name' => 'Acme Co']);
        $this->ticket('Acme ticket', true, ['company_id' => $acme->id]);

        $this->get(route('tickets.index', ['company' => '   Acme   ']))->assertOk()->assertSee('Acme ticket');
    }

    public function test_the_filter_is_not_an_injection_point(): void
    {
        $this->signIn();
        $acme = Company::factory()->create(['name' => 'Acme Co']);
        $this->ticket('Acme ticket', true, ['company_id' => $acme->id]);

        foreach (["' OR '1'='1", "Acme'; DROP TABLE tickets; --", '\\', '"', '%27%20OR%201=1'] as $payload) {
            $response = $this->get(route('tickets.index', ['company' => $payload]))->assertOk();

            $this->assertSame(0, $response->viewData('tickets')->total(), "Company filter {$payload} must match nothing.");
        }

        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_a_company_name_longer_than_the_limit_is_refused_in_the_filter(): void
    {
        $this->signIn();

        $this->get(route('tickets.index', ['company' => str_repeat('a', 151)]))->assertSessionHasErrors('company');
        $this->get(route('tickets.index', ['company' => str_repeat('a', 150)]))->assertSessionHasNoErrors();
    }

    public function test_a_hostile_company_name_is_escaped_everywhere_it_is_printed(): void
    {
        $this->signIn();
        $payload = '"><script>alert(7)</script><b onmouseover=alert(8)>';
        $company = Company::factory()->create(['name' => $payload]);
        $this->ticket('Hostile', true, ['company_id' => $company->id]);

        // In the row, in the suggestions list and, when it is typed in the filter, in the filter box.
        foreach ([route('tickets.index'), route('tickets.index', ['company' => $payload]), route('tickets.index', ['q' => $payload])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('<script>alert(7)</script>', $html, "Unescaped company on {$url}");
            $this->assertStringNotContainsString('<b onmouseover', $html, "Unescaped company on {$url}");
        }
    }

    public function test_the_suggestion_list_stops_at_its_cap(): void
    {
        $team = Team::factory()->create();
        $author = $this->makeUser();

        foreach (range(0, TicketListService::COMPANY_SUGGESTIONS) as $index) {
            $company = Company::factory()->create(['name' => sprintf('Company %03d', $index)]);
            Ticket::factory()->create(['company_id' => $company->id, 'team_id' => $team->id, 'category' => TicketCategory::Bug, 'created_by' => $author->id]);
        }

        $names = app(TicketListService::class)->companies()->pluck('name')->all();
        $this->assertCount(TicketListService::COMPANY_SUGGESTIONS, $names);
        $this->assertSame('Company 000', $names[0]);
        $this->assertSame('Company 199', $names[199]);
    }

    public function test_the_form_offers_every_live_company_and_never_a_deleted_one(): void
    {
        $this->signIn('admin');

        Company::factory()->count(25)->sequence(fn ($sequence): array => ['name' => sprintf('Company %03d', $sequence->index)])->create();
        Company::factory()->create(['name' => 'Ghost Inc'])->delete();

        $page = $this->get(route('tickets.create'))->assertOk();

        $this->assertSame(25, substr_count($page->getContent(), 'Company 0'), 'every live company is offered');
        $page->assertDontSee('Ghost Inc');
    }

    public function test_the_company_never_reaches_the_client_page(): void
    {
        $company = Company::factory()->create(['name' => 'Secret Customer Omega']);
        $ticket = $this->ticket('Hostile', true, ['company_id' => $company->id]);
        $ticket = app(TicketShareService::class)->share($ticket, null, 'en');

        $this->get(route('public-ticket', ['token' => $ticket->share_token]))->assertOk()->assertDontSee('Secret Customer Omega');
    }
}
