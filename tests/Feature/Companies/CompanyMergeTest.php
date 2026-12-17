<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Enums\ActivityEvent;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanyMerge;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Company merge (document 2.2 and 2.9): the tickets move, the ledger records it, the source name is free again. */
class CompanyMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_merge_moves_the_tickets_writes_the_ledger_and_frees_the_name(): void
    {
        $from = Company::factory()->create(['name' => 'Acme Co', 'slug' => 'acme-co']);
        $into = Company::factory()->create(['name' => 'Acme Corporation', 'slug' => 'acme-corporation']);
        $a = Ticket::factory()->create(['company_id' => $from->id]);
        $b = Ticket::factory()->create(['company_id' => $from->id]);

        $this->actingAs($this->makeUser('admin'))
            ->post(route('companies.merge', $from), ['into_company_id' => $into->id])
            ->assertRedirect(route('companies.edit', $into));

        $this->assertSame($into->id, $a->refresh()->company_id);
        $this->assertSame($into->id, $b->refresh()->company_id);
        $this->assertSoftDeleted('companies', ['id' => $from->id]);

        $merge = CompanyMerge::query()->firstOrFail();
        $this->assertSame($from->id, $merge->from_company_id);
        $this->assertSame($into->id, $merge->into_company_id);
        $this->assertSame('Acme Co', $merge->from_name);
        $this->assertSame('acme-co', $merge->from_slug);
        $this->assertSame(2, $merge->tickets_moved);
        $this->assertSame(0, $merge->clusters_moved);
        $this->assertNotNull($merge->merged_at);

        // The freed name can be used by a new company in the same breath (active_key turns NULL on the soft delete).
        $this->actingAs($this->makeUser('admin'))
            ->post(route('companies.store'), ['name' => 'Acme Co', 'status' => 'active'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Company::query()->where('name', 'Acme Co')->count());
    }

    public function test_the_contact_details_move_only_where_the_survivor_has_none(): void
    {
        $from = Company::factory()->create(['contact_name' => 'Old Contact', 'contact_email' => 'old@acme.test', 'contact_phone' => '+201111111111']);
        $into = Company::factory()->create(['contact_name' => 'New Contact', 'contact_email' => null, 'contact_phone' => null]);

        $this->actingAs($this->makeUser('admin'))
            ->post(route('companies.merge', $from), ['into_company_id' => $into->id])
            ->assertSessionHasNoErrors();

        $into->refresh();

        $this->assertSame('New Contact', $into->contact_name, 'a known contact is never overwritten');
        $this->assertSame('old@acme.test', $into->contact_email);
        $this->assertSame('+201111111111', $into->contact_phone);
    }

    public function test_every_moved_ticket_records_a_company_changed_activity_row(): void
    {
        $from = Company::factory()->create(['name' => 'Acme Co']);
        $into = Company::factory()->create(['name' => 'Globex']);
        $ticket = Ticket::factory()->create(['company_id' => $from->id]);

        $this->actingAs($this->makeUser('admin'))
            ->post(route('companies.merge', $from), ['into_company_id' => $into->id])
            ->assertSessionHasNoErrors();

        $log = ActivityLog::query()
            ->where('subject_type', 'ticket')
            ->where('subject_id', $ticket->id)
            ->where('event', ActivityEvent::CompanyChanged->value)
            ->firstOrFail();

        $this->assertSame('Acme Co', $log->properties['from']);
        $this->assertSame('Globex', $log->properties['to']);
    }

    public function test_a_company_cannot_be_merged_into_itself(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->makeUser('admin'));

        $this->post(route('companies.merge', $company), ['into_company_id' => $company->id])
            ->assertSessionHasErrors('into_company_id');

        $this->assertNotSoftDeleted('companies', ['id' => $company->id]);
        $this->assertSame(0, CompanyMerge::query()->count());
    }

    public function test_a_member_cannot_merge_and_nothing_moves(): void
    {
        $from = Company::factory()->create();
        $into = Company::factory()->create();
        $ticket = Ticket::factory()->create(['company_id' => $from->id]);

        $this->actingAs($this->makeUser(null))
            ->post(route('companies.merge', $from), ['into_company_id' => $into->id])
            ->assertForbidden();

        $this->assertSame($from->id, $ticket->refresh()->company_id);
        $this->assertSame(0, CompanyMerge::query()->count());
    }

    public function test_merging_never_changes_a_ticket_status(): void
    {
        $from = Company::factory()->create();
        $into = Company::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::InProgress)->create(['company_id' => $from->id]);

        $this->actingAs($this->makeUser('admin'))
            ->post(route('companies.merge', $from), ['into_company_id' => $into->id])
            ->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::InProgress, $ticket->refresh()->status);
    }
}
