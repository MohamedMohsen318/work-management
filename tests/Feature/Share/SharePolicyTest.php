<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * sharing narrows to the owner and to operations. The same ability creates, replaces and revokes a link
 * (`share` and `unshare`), and "no expiry" is one ability more, for the owner only (Q-14b).
 */
class SharePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_may_share_any_published_ticket(): void
    {
        $owner = $this->makeUser('owner');
        $ticket = Ticket::factory()->create(['team_id' => Team::factory()->technical()->create()->id]);

        $this->assertTrue($owner->can('share', $ticket));
        $this->assertTrue($owner->can('unshare', $ticket));
        $this->assertTrue($owner->can('shareWithoutExpiry', $ticket));
    }

    public function test_the_operations_manager_of_the_holding_team_may_share_and_may_not_choose_no_expiry(): void
    {
        $team = Team::factory()->operations()->create();
        $manager = $this->makeUser('operationsManager', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);

        $this->assertTrue($manager->can('share', $ticket));
        $this->assertTrue($manager->can('unshare', $ticket));
        $this->assertFalse($manager->can('shareWithoutExpiry', $ticket));
    }

    public function test_the_assigned_operations_member_may_share(): void
    {
        $team = Team::factory()->operations()->create();
        $member = $this->makeUser('operationsMember', $team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $ticket->assignees()->attach($member->id);

        $this->assertTrue($member->can('share', $ticket));
    }

    public function test_another_teams_operations_manager_and_the_technical_side_may_not(): void
    {
        $team = Team::factory()->operations()->create();
        $other = Team::factory()->operations()->create();
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);

        $this->assertFalse($this->makeUser('operationsManager', $other)->can('share', $ticket));
        $this->assertFalse($this->makeUser('technicalManager', Team::factory()->technical()->create())->can('share', $ticket));
        $this->assertFalse($this->makeUser('technicalMember', Team::factory()->technical()->create())->can('share', $ticket));
        $this->assertFalse($this->makeUser('outsider')->can('share', $ticket));
    }

    public function test_a_draft_is_not_shareable_even_by_the_owner(): void
    {
        $owner = $this->makeUser('owner');
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Draft]);

        $this->assertFalse($owner->can('share', $ticket));
    }

    public function test_revoking_through_the_route_needs_the_same_ability(): void
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');

        // a ticket outside the person's scope answers 404 before the ability is even asked (A-2)
        $this->actingAs($this->makeUser('outsider'));
        $this->delete(route('tickets.unshare', $link->ticket))->assertNotFound();
        $this->get($link->url())->assertOk();
    }
}
