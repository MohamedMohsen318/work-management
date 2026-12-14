<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Customer / company on tickets (column + filter + search) and the Technical / Operations tabs. */
class TicketCustomerAndTypeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Orders not syncing',
            'description' => '<p>Orders are missing.</p>',
            'team_id' => auth()->user()?->team_id ?? Team::factory()->create()->id, // a member works in their own team
            'category_id' => Category::factory()->create()->id,
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            'assignee_ids' => [$this->makeUser(null, auth()->user()?->team)->id],
        ];
    }

    private function ticket(string $title, array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + ['title' => $title, 'needs_tech' => false]);
    }

    // ----------------------------------------------------------------- customer

    public function test_the_customer_is_saved_trimmed_and_an_empty_one_is_null(): void
    {
        $this->signIn();

        $this->post(route('tickets.store'), $this->payload(['customer' => '  Acme Co  ']))->assertSessionHasNoErrors();
        $this->assertSame('Acme Co', Ticket::query()->firstOrFail()->customer);

        $this->post(route('tickets.store'), $this->payload(['title' => 'Second', 'customer' => '']))->assertSessionHasNoErrors();
        $this->assertNull(Ticket::query()->where('title', 'Second')->firstOrFail()->customer);
    }

    public function test_the_customer_is_optional_and_limited_to_150_characters(): void
    {
        $this->signIn();

        $this->post(route('tickets.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('tickets.store'), $this->payload(['customer' => str_repeat('a', 151)]))->assertSessionHasErrors('customer');
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_the_customer_can_be_changed_and_cleared_without_touching_other_fields(): void
    {
        $this->signIn('admin');
        $ticket = $this->ticket('Keep my title', ['customer' => 'Acme Co']);

        $this->put(route('tickets.update', $ticket), ['customer' => 'Globex'])->assertSessionHasNoErrors();
        $this->assertSame('Globex', $ticket->refresh()->customer);
        $this->assertSame('Keep my title', $ticket->title);

        $this->put(route('tickets.update', $ticket), ['priority' => 'critical'])->assertSessionHasNoErrors();
        $this->assertSame('Globex', $ticket->refresh()->customer, 'an update that does not send it leaves it alone');

        $this->put(route('tickets.update', $ticket), ['customer' => ''])->assertSessionHasNoErrors();
        $this->assertNull($ticket->refresh()->customer);
    }

    public function test_the_forms_offer_the_customers_already_in_use(): void
    {
        $this->signIn('admin');
        $this->ticket('A', ['customer' => 'Acme Co']);
        $this->ticket('B', ['customer' => 'Acme Co']);
        $this->ticket('C', ['customer' => 'Globex']);
        $this->ticket('D', ['customer' => 'Ghost Inc'])->delete();

        $page = $this->get(route('tickets.create'))->assertOk()
            ->assertSee('name="customer"', false)
            ->assertSee('<option value="Globex">', false)
            ->assertDontSee('Ghost Inc');

        $this->assertSame(1, substr_count($page->getContent(), '<option value="Acme Co">'), 'each customer is suggested once');
    }

    public function test_the_ticket_page_shows_the_customer_and_the_edit_form_is_prefilled(): void
    {
        $this->signIn('admin');
        $with = $this->ticket('With customer', ['customer' => 'Acme Co']);
        $without = $this->ticket('Without customer');

        $this->get(route('tickets.show', $with))->assertOk()
            ->assertSee('data-customer', false)
            ->assertSee('Acme Co')
            ->assertSee('value="Acme Co"', false);

        $this->get(route('tickets.show', $without))->assertOk()->assertDontSee('data-customer', false);
    }

    public function test_the_list_filters_by_customer_with_a_partial_case_insensitive_match(): void
    {
        $this->signIn();
        $this->ticket('Alpha ticket', ['customer' => 'Acme Corporation']);
        $this->ticket('Beta ticket', ['customer' => 'Globex']);
        $this->ticket('Gamma ticket');

        $this->get(route('tickets.index', ['customer' => 'acme']))->assertOk()
            ->assertSee('Alpha ticket')->assertDontSee('Beta ticket')->assertDontSee('Gamma ticket')
            ->assertSee('data-customer', false);
    }

    public function test_the_customer_filter_combines_with_the_other_filters(): void
    {
        $this->signIn();
        $this->ticket('Open one', ['customer' => 'Acme', 'status' => TicketStatus::Open]);
        $this->ticket('Held one', ['customer' => 'Acme', 'status' => TicketStatus::OnHold]);

        $this->get(route('tickets.index', ['customer' => 'Acme', 'status' => 'on_hold']))->assertOk()
            ->assertSee('Held one')->assertDontSee('Open one');
    }

    public function test_the_list_search_and_the_global_search_find_a_ticket_by_its_customer(): void
    {
        $this->signIn();
        $this->ticket('Unrelated title', ['customer' => 'Initech Holdings']);

        $this->get(route('tickets.index', ['q' => 'Initech']))->assertOk()->assertSee('Unrelated title');
        $this->get(route('search', ['q' => 'Initech']))->assertOk()->assertSee('Unrelated title');
    }

    public function test_the_filter_box_suggests_customers_and_keeps_the_value(): void
    {
        $this->signIn();
        $this->ticket('A', ['customer' => 'Acme Co']);

        $this->get(route('tickets.index', ['customer' => 'Acme']))->assertOk()
            ->assertSee('name="customer"', false)
            ->assertSee('value="Acme"', false)
            ->assertSee('<option value="Acme Co">', false);
    }

    public function test_the_client_page_never_shows_the_customer(): void
    {
        $ticket = $this->ticket('Shared one', ['customer' => 'Acme Hidden Co']);
        $ticket = app(TicketShareService::class)->share($ticket, null, 'en');

        $this->get(route('public-ticket', ['token' => $ticket->share_token]))->assertOk()->assertDontSee('Acme Hidden Co');
    }

    // --------------------------------------------------------------------- tabs

    public function test_the_tabs_show_how_many_tickets_each_type_has(): void
    {
        $this->signIn();
        Ticket::factory()->count(3)->create(['needs_tech' => true]);
        Ticket::factory()->count(2)->create(['needs_tech' => false]);

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('data-type-tabs', false)
            ->assertSee('data-type-count="all">5<', false)
            ->assertSee('data-type-count="technical">3<', false)
            ->assertSee('data-type-count="operations">2<', false);
    }

    public function test_each_tab_lists_only_its_own_tickets(): void
    {
        $this->signIn();
        $this->ticket('Technical thing', ['needs_tech' => true]);
        $this->ticket('Operations thing', ['needs_tech' => false]);

        $this->get(route('tickets.index', ['type' => 'technical']))->assertOk()
            ->assertSee('Technical thing')->assertDontSee('Operations thing');

        $this->get(route('tickets.index', ['type' => 'operations']))->assertOk()
            ->assertSee('Operations thing')->assertDontSee('Technical thing');

        $this->get(route('tickets.index'))->assertOk()->assertSee('Technical thing')->assertSee('Operations thing');
    }

    /** The opening <a ...> tag of one tab link. */
    private function tabLink(string $html, string $tab): string
    {
        $start = strpos($html, 'data-type-tab="'.$tab.'"');
        $this->assertNotFalse($start, "tab $tab is missing");

        return substr($html, $start, strpos($html, '>', $start) - $start);
    }

    public function test_the_active_tab_is_marked(): void
    {
        $this->signIn();

        $html = $this->get(route('tickets.index', ['type' => 'technical']))->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->tabLink($html, 'technical'));
        $this->assertStringNotContainsString('aria-current', $this->tabLink($html, 'operations'));
        $this->assertStringNotContainsString('aria-current', $this->tabLink($html, 'all'));

        $all = $this->get(route('tickets.index'))->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->tabLink($all, 'all'));
    }

    public function test_the_counts_follow_the_other_filters_but_not_the_tab(): void
    {
        $this->signIn();
        $this->ticket('A', ['needs_tech' => true, 'status' => TicketStatus::Open]);
        $this->ticket('B', ['needs_tech' => true, 'status' => TicketStatus::OnHold]);
        $this->ticket('C', ['needs_tech' => false, 'status' => TicketStatus::OnHold]);

        foreach ([['status' => 'on_hold'], ['status' => 'on_hold', 'type' => 'technical']] as $query) {
            $this->get(route('tickets.index', $query))->assertOk()
                ->assertSee('data-type-count="all">2<', false)
                ->assertSee('data-type-count="technical">1<', false)
                ->assertSee('data-type-count="operations">1<', false);
        }
    }

    public function test_the_tab_links_keep_the_other_filters_and_drop_the_page(): void
    {
        $this->signIn();
        Ticket::factory()->count(12)->create();

        $this->get(route('tickets.index', ['status' => 'open', 'page' => 2]))->assertOk()
            ->assertSee(e(route('tickets.index', ['status' => 'open', 'type' => 'technical'])), false)
            ->assertSee(e(route('tickets.index', ['status' => 'open', 'type' => 'operations'])), false);
    }

    public function test_searching_inside_a_tab_stays_in_the_tab(): void
    {
        $this->signIn();

        $this->get(route('tickets.index', ['type' => 'operations']))->assertOk()
            ->assertSee('<input type="hidden" name="type" value="operations">', false);
    }

    public function test_an_unknown_tab_is_rejected(): void
    {
        $this->signIn();

        $this->get(route('tickets.index', ['type' => 'hack']))->assertSessionHasErrors('type');
    }

    public function test_the_tabs_and_the_customer_label_are_translated_in_arabic(): void
    {
        $this->signIn()->update(['locale' => 'ar']);

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('ticket_list.tabs.technical', [], 'ar'))
            ->assertSee(__('ticket_list.tabs.operations', [], 'ar'))
            ->assertSee(__('ticket_list.customer', [], 'ar'));
    }

    public function test_the_customer_validation_message_is_translated(): void
    {
        $this->signIn()->update(['locale' => 'ar']);

        $this->post(route('tickets.store'), $this->payload(['customer' => str_repeat('a', 151)]))
            ->assertSessionHasErrors(['customer']);

        $message = session('errors')->first('customer');
        $this->assertStringContainsString('العميل', $message);
    }
}
