<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\UserEventAction;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class ActivityFeedScopeTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $filters */
    private function feed(array $filters): LengthAwarePaginator
    {
        $rows = $this->get(route('activity.index', $filters))->assertOk()->viewData('rows');

        $this->assertInstanceOf(LengthAwarePaginator::class, $rows);

        return $rows;
    }

    public function test_a_ticket_of_another_team_has_no_row_in_the_stream(): void
    {
        $world = $this->qaWorld();
        $world->ticket;

        $this->actingAs($world->outsider);
        $this->assertSame(0, $this->feed(['subject_type' => 'ticket'])->total());

        $this->actingAs($world->creator);
        $this->assertGreaterThan(0, $this->feed(['subject_type' => 'ticket'])->total());
    }

    public function test_a_task_of_another_team_has_no_row_in_the_stream(): void
    {
        $world = $this->qaWorld();
        $world->task;

        $this->actingAs($world->outsider);
        $this->assertSame(0, $this->feed(['subject_type' => 'task'])->total());

        $this->actingAs($world->assignee);
        $this->assertGreaterThan(0, $this->feed(['subject_type' => 'task'])->total());
    }

    public function test_account_events_are_read_only_by_whoever_may_list_accounts(): void
    {
        $world = $this->qaWorld();

        UserEvent::query()->delete();
        UserEvent::query()->create([
            'user_id' => $world->teammate->id,
            'actor_id' => $world->admin->id,
            'action' => UserEventAction::RoleChanged,
            'meta' => ['from' => 'technical_team_member', 'to' => 'technical_team_member'],
        ]);

        $this->actingAs($world->teammate);
        $this->assertSame(0, $this->feed(['subject_type' => 'user'])->total());

        $this->actingAs($world->admin);
        $this->assertSame(1, $this->feed(['subject_type' => 'user'])->total());
    }
}
