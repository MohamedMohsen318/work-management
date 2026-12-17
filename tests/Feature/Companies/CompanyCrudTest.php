<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Enums\CompanyStatus;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The companies screen: who may change it, what the form saves, and the delete rule of document 2.9. */
class CompanyCrudTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Acme Co',
            'contact_name' => 'Dana Smith',
            'contact_email' => 'dana@acme.test',
            'contact_phone' => '+201234567890',
            'status' => CompanyStatus::Active->value,
            'notes' => 'Signed the yearly contract.',
        ];
    }

    public function test_a_manager_creates_a_company_and_the_slug_comes_from_the_name(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $this->post(route('companies.store'), $this->payload())->assertSessionHasNoErrors();

        $company = Company::query()->firstOrFail();

        $this->assertSame('Acme Co', $company->name);
        $this->assertSame('acme-co', $company->slug);
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertSame('dana@acme.test', $company->contact_email);
    }

    public function test_the_name_is_trimmed_and_inner_spaces_are_collapsed(): void
    {
        // companies are the operations side's to change (paper 3.3), not the technical manager's
        $this->actingAs($this->makeUser('operationsManager'));

        $this->post(route('companies.store'), $this->payload(['name' => '  Acme   Co  ']))->assertSessionHasNoErrors();

        $this->assertSame('Acme Co', Company::query()->firstOrFail()->name);
    }

    public function test_a_second_live_company_with_the_same_name_is_refused(): void
    {
        Company::factory()->create(['name' => 'Acme Co', 'slug' => 'acme-co']);
        $this->actingAs($this->makeUser('admin'));

        $this->post(route('companies.store'), $this->payload())->assertSessionHasErrors('name');
        $this->assertSame(1, Company::query()->count());
    }

    public function test_a_soft_deleted_company_does_not_block_the_name(): void
    {
        Company::factory()->create(['name' => 'Acme Co', 'slug' => 'acme-co'])->delete();
        $this->actingAs($this->makeUser('admin'));

        $this->post(route('companies.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, Company::query()->count());
    }

    /**
     * Paper 3.3: every role reads a company, and the owner and the operations manager change one. The old test made
     * the read-only client the refused one; that role is gone, so the refused ones are the technical side and the two
     * members, which is what the policy really says.
     */
    public function test_every_role_reads_the_list_but_only_the_owner_and_the_operations_manager_change_a_company(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Co']);

        foreach (['admin', 'operationsManager', 'projectManager', 'outsider', null] as $state) {
            $this->actingAs($this->makeUser($state));

            $this->get(route('companies.index'))->assertOk();
            $this->get(route('companies.edit', $company))->assertOk();
        }

        foreach (['projectManager', 'outsider', null] as $state) {
            $user = $this->makeUser($state);

            $this->actingAs($user)->get(route('companies.create'))->assertForbidden();
            $this->actingAs($user)->post(route('companies.store'), $this->payload())->assertForbidden();
            $this->actingAs($user)->put(route('companies.update', $company), ['name' => 'Nope'])->assertForbidden();
            $this->actingAs($user)->patch(route('companies.status', $company), ['status' => 'ended'])->assertForbidden();
            $this->actingAs($user)->delete(route('companies.destroy', $company))->assertForbidden();
        }

        $this->assertSame('Acme Co', $company->refresh()->name);
        $this->assertNotSame(CompanyStatus::Ended, $company->status);
    }

    public function test_the_status_can_be_ended_and_paused(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->makeUser('admin'));

        $this->patch(route('companies.status', $company), ['status' => CompanyStatus::Ended->value])->assertSessionHasNoErrors();
        $this->assertSame(CompanyStatus::Ended, $company->refresh()->status);

        $this->patch(route('companies.status', $company), ['status' => CompanyStatus::Paused->value])->assertSessionHasNoErrors();
        $this->assertSame(CompanyStatus::Paused, $company->refresh()->status);
    }

    public function test_an_unknown_status_is_refused_by_the_check_vocabulary(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->makeUser('admin'));

        $this->patch(route('companies.status', $company), ['status' => 'deleted'])->assertSessionHasErrors('status');
    }

    public function test_a_company_with_a_ticket_that_is_not_archived_cannot_be_deleted(): void
    {
        $company = Company::factory()->create();
        Ticket::factory()->create(['company_id' => $company->id, 'status' => TicketStatus::Open]);
        $this->actingAs($this->makeUser('admin'));

        $this->delete(route('companies.destroy', $company))->assertForbidden();
        $this->assertNotSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_a_company_whose_tickets_are_all_archived_can_be_deleted_and_they_keep_it(): void
    {
        $company = Company::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Archived)->create(['company_id' => $company->id]);
        $this->actingAs($this->makeUser('admin'));

        $this->delete(route('companies.destroy', $company))->assertRedirect(route('companies.index'));

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
        $this->assertSame($company->id, $ticket->refresh()->company_id);
        $this->assertSame($company->name, $ticket->company?->name, 'an archived ticket still names its deleted company');
    }

    public function test_the_edit_form_shows_the_company_and_its_tickets(): void
    {
        $company = Company::factory()->create(['name' => 'Globex', 'contact_name' => 'Omar Saad']);
        Ticket::factory()->create(['company_id' => $company->id, 'title' => 'A Globex ticket']);
        $this->actingAs($this->makeUser('admin'));

        $this->get(route('companies.edit', $company))->assertOk()
            ->assertSee('Globex')
            ->assertSee('Omar Saad')
            ->assertSee('A Globex ticket')
            ->assertSee(route('companies.update', $company), false);
    }

    public function test_the_list_search_finds_a_company_by_its_contact(): void
    {
        Company::factory()->create(['name' => 'Acme Co', 'contact_name' => 'Dana Smith']);
        Company::factory()->create(['name' => 'Globex', 'contact_name' => 'Omar Saad']);
        $this->actingAs($this->makeUser('admin'));

        $this->get(route('companies.index', ['q' => 'Dana']))->assertOk()
            ->assertSee('Acme Co')
            ->assertDontSee('Globex');
    }
}
