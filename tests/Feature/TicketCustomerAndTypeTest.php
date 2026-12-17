<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The company of a ticket (column + filter + search + forms) and the Technical / Operations tabs. The general ticket
 * - no company at all - has its own end-to-end test in tests/Feature/Companies/TicketWithoutCompanyTest.php.
 */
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
            'category' => TicketCategory::Bug->value,
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            'assignee_ids' => [$this->makeUser('operationsMember', auth()->user()?->team)->id],
        ];
    }

    private function ticket(string $title, array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + ['title' => $title, 'needs_tech' => false]);
    }

    // ----------------------------------------------------------------- company

    public function test_the_company_is_optional_and_saved_when_it_is_chosen(): void
    {
        $this->signInIntake();
        $company = Company::factory()->create();

        $this->post(route('tickets.store'), $this->payload(['company_id' => $company->id]))->assertSessionHasNoErrors();
        $this->assertSame($company->id, Ticket::query()->firstOrFail()->company_id);

        $this->post(route('tickets.store'), $this->payload(['title' => 'Second', 'company_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull(Ticket::query()->where('title', 'Second')->firstOrFail()->company_id);
    }

    public function test_an_unknown_or_deleted_company_is_refused(): void
    {
        $this->signInIntake();
        $deleted = Company::factory()->create();
        $deleted->delete();

        $this->post(route('tickets.store'), $this->payload(['company_id' => 999999]))->assertSessionHasErrors('company_id');
        $this->post(route('tickets.store'), $this->payload(['company_id' => $deleted->id]))->assertSessionHasErrors('company_id');

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_the_company_can_be_changed_and_cleared_without_touching_other_fields(): void
    {
        $this->signIn('admin');
        $first = Company::factory()->create();
        $second = Company::factory()->create();
        $ticket = $this->ticket('Keep my title', ['company_id' => $first->id]);

        $this->put(route('tickets.update', $ticket), ['company_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame($second->id, $ticket->refresh()->company_id);
        $this->assertSame('Keep my title', $ticket->title);

        $this->put(route('tickets.update', $ticket), ['priority' => 'critical'])->assertSessionHasNoErrors();
        $this->assertSame($second->id, $ticket->refresh()->company_id, 'an update that does not send it leaves it alone');

        $this->put(route('tickets.update', $ticket), ['company_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($ticket->refresh()->company_id);
    }

    public function test_the_forms_offer_every_live_company_and_the_general_choice(): void
    {
        $this->signIn('admin');
        Company::factory()->create(['name' => 'Acme Co']);
        Company::factory()->create(['name' => 'Globex']);
        Company::factory()->create(['name' => 'Ghost Inc'])->delete();

        $this->get(route('tickets.create'))->assertOk()
            ->assertSee('name="company_id"', false)
            ->assertSee('<option value="">'.e(__('company.general')).'</option>', false)
            ->assertSee('Acme Co')
            ->assertSee('Globex')
            ->assertDontSee('Ghost Inc');
    }

    public function test_the_ticket_page_shows_the_company_and_the_edit_form_is_prefilled(): void
    {
        $this->signIn('admin');
        $company = Company::factory()->create(['name' => 'Acme Co']);
        $with = $this->ticket('With company', ['company_id' => $company->id]);
        $without = $this->ticket('Without company');

        $this->get(route('tickets.show', $with))->assertOk()
            ->assertSee('data-company', false)
            ->assertSee('Acme Co')
            ->assertSee('value="'.$company->id.'" selected', false);

        $this->get(route('tickets.show', $without))->assertOk()
            ->assertSee('data-company', false)
            ->assertSee(e(__('company.general')), false);
    }

    public function test_the_list_filters_by_company_with_a_partial_case_insensitive_match(): void
    {
        $this->signInIntake();
        $acme = Company::factory()->create(['name' => 'Acme Corporation']);
        $globex = Company::factory()->create(['name' => 'Globex']);
        $this->ticket('Alpha ticket', ['company_id' => $acme->id]);
        $this->ticket('Beta ticket', ['company_id' => $globex->id]);
        $this->ticket('Gamma ticket');

        $this->get(route('tickets.index', ['company' => 'acme']))->assertOk()
            ->assertSee('Alpha ticket')->assertDontSee('Beta ticket')->assertDontSee('Gamma ticket')
            ->assertSee('data-company', false);
    }

    public function test_the_company_filter_combines_with_the_other_filters(): void
    {
        $this->signInIntake();
        $acme = Company::factory()->create(['name' => 'Acme']);
        $this->ticket('Open one', ['company_id' => $acme->id, 'status' => TicketStatus::Open]);
        $this->ticket('Held one', ['company_id' => $acme->id, 'status' => TicketStatus::OnHold]);

        $this->get(route('tickets.index', ['company' => 'Acme', 'status' => 'on_hold']))->assertOk()
            ->assertSee('Held one')->assertDontSee('Open one');
    }

    public function test_the_list_search_and_the_global_search_find_a_ticket_by_its_company(): void
    {
        $this->signInIntake();
        $company = Company::factory()->create(['name' => 'Initech Holdings']);
        $this->ticket('Unrelated title', ['company_id' => $company->id]);

        $this->get(route('tickets.index', ['q' => 'Initech']))->assertOk()->assertSee('Unrelated title');
        $this->get(route('search', ['q' => 'Initech']))->assertOk()->assertSee('Unrelated title');
    }

    public function test_the_filter_box_suggests_companies_and_keeps_the_value(): void
    {
        $this->signInIntake();
        $acme = Company::factory()->create(['name' => 'Acme Co']);
        $this->ticket('A', ['company_id' => $acme->id]);

        $this->get(route('tickets.index', ['company' => 'Acme']))->assertOk()
            ->assertSee('name="company"', false)
            ->assertSee('value="Acme"', false)
            ->assertSee('<option value="Acme Co">', false);
    }

    public function test_the_client_page_never_shows_the_company(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Hidden Co']);
        $ticket = $this->ticket('Shared one', ['company_id' => $company->id]);
        $ticket = app(TicketShareService::class)->share($ticket, null, 'en');

        $this->get(route('public-ticket', ['token' => $ticket->share_token]))->assertOk()->assertDontSee('Acme Hidden Co');
    }

    // --------------------------------------------------------------------- tabs

    public function test_the_tabs_show_how_many_tickets_each_type_has(): void
    {
        $this->signInIntake();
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
        $this->signInIntake();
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
        $this->signInIntake();

        $html = $this->get(route('tickets.index', ['type' => 'technical']))->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->tabLink($html, 'technical'));
        $this->assertStringNotContainsString('aria-current', $this->tabLink($html, 'operations'));
        $this->assertStringNotContainsString('aria-current', $this->tabLink($html, 'all'));

        $all = $this->get(route('tickets.index'))->getContent();

        $this->assertStringContainsString('aria-current="page"', $this->tabLink($all, 'all'));
    }

    public function test_the_counts_follow_the_other_filters_but_not_the_tab(): void
    {
        $this->signInIntake();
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
        $this->signInIntake();
        Ticket::factory()->count(12)->create();

        $this->get(route('tickets.index', ['status' => 'open', 'page' => 2]))->assertOk()
            ->assertSee(e(route('tickets.index', ['status' => 'open', 'type' => 'technical'])), false)
            ->assertSee(e(route('tickets.index', ['status' => 'open', 'type' => 'operations'])), false);
    }

    public function test_searching_inside_a_tab_stays_in_the_tab(): void
    {
        $this->signInIntake();

        $this->get(route('tickets.index', ['type' => 'operations']))->assertOk()
            ->assertSee('<input type="hidden" name="type" value="operations">', false);
    }

    public function test_an_unknown_tab_is_rejected(): void
    {
        $this->signInIntake();

        $this->get(route('tickets.index', ['type' => 'hack']))->assertSessionHasErrors('type');
    }

    public function test_the_tabs_and_the_company_label_are_translated_in_arabic(): void
    {
        $this->signIn()->update(['locale' => 'ar']);

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('ticket_list.tabs.technical', [], 'ar'))
            ->assertSee(__('ticket_list.tabs.operations', [], 'ar'))
            ->assertSee(__('ticket_list.company', [], 'ar'));
    }

    public function test_the_company_validation_message_is_translated(): void
    {
        $this->signInIntake()->update(['locale' => 'ar']);

        $this->post(route('tickets.store'), $this->payload(['company_id' => 999999]))
            ->assertSessionHasErrors(['company_id']);

        $message = session('errors')->first('company_id');
        $this->assertStringContainsString('الشركة', $message);
    }
}
