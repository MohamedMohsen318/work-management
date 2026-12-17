<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Services\LookupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** LookupService::openSprints($viewer) applies Sprint::visibleTo, and so does every page that feeds a sprint picker with it. */
class LookupServiceScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $a;

    private Team $b;

    private Sprint $plannedA;

    private Sprint $activeA;

    private Sprint $plannedB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Team::factory()->create();
        $this->b = Team::factory()->create();
        $this->plannedA = Sprint::factory()->create(['team_id' => $this->a->id, 'start_date' => '2031-02-02', 'end_date' => '2031-02-15']);
        $this->activeA = Sprint::factory()->active()->create(['team_id' => $this->a->id, 'start_date' => '2031-01-05', 'end_date' => '2031-01-18']);
        $this->plannedB = Sprint::factory()->create(['team_id' => $this->b->id, 'start_date' => '2031-02-02', 'end_date' => '2031-02-15']);
        Sprint::factory()->completed()->create(['team_id' => $this->a->id, 'start_date' => '2030-12-01', 'end_date' => '2030-12-14']);
    }

    /** @return list<int> */
    private function ids(mixed $sprints): array
    {
        return collect($sprints)->pluck('id')->sort()->values()->all();
    }

    public function test_a_member_gets_the_open_sprints_of_their_team_only(): void
    {
        $lookups = app(LookupService::class);

        $this->assertSame($this->ids([$this->plannedA, $this->activeA]), $this->ids($lookups->openSprints($this->makeUser(null, $this->a))));
        $this->assertSame([], $this->ids($lookups->openSprints($this->makeUser(null, Team::factory()->create()))));
    }

    public function test_the_owner_gets_every_open_sprint_and_a_manager_their_own_team(): void
    {
        // Phase 2: the sprint lookups follow the same scope rule as everything else, and only the owner is outside it.
        $lookups = app(LookupService::class);

        $this->assertSame($this->ids([$this->plannedA, $this->activeA, $this->plannedB]), $this->ids($lookups->openSprints($this->makeUser('admin', $this->a))));
        $this->assertSame($this->ids([$this->plannedA, $this->activeA]), $this->ids($lookups->openSprints($this->makeUser('projectManager', $this->a))));
        $this->assertSame($this->ids([$this->plannedA, $this->activeA]), $this->ids($lookups->openSprints($this->makeUser('outsider', $this->a))));
    }

    public function test_a_sprint_the_member_created_is_offered_even_from_another_team(): void
    {
        $member = $this->makeUser(null, $this->a);
        $mine = Sprint::factory()->create(['team_id' => $this->b->id, 'created_by' => $member->id, 'start_date' => '2031-03-02', 'end_date' => '2031-03-15']);

        $this->assertContains($mine->id, $this->ids(app(LookupService::class)->openSprints($member)));
    }

    public function test_the_task_pages_offer_a_member_only_their_visible_sprints(): void
    {
        $this->actingAs($this->makeUser(null, $this->a));
        $expected = $this->ids([$this->plannedA, $this->activeA]);

        $this->assertSame($expected, $this->ids($this->get(route('tasks.index'))->assertOk()->viewData('sprints')));
        // the create page is a manager's now (a member plans nothing), so the sprint field there is asserted for a
        // manager in TaskTeamScopeTest::test_the_create_page_lists_everything_for_the_owner_and_their_own_team_for_a_manager

        $task = Task::factory()->create(['team_id' => $this->a->id]);
        $this->assertSame($expected, $this->ids($this->get(route('tasks.show', $task))->assertOk()->viewData('sprints')));
    }

    public function test_the_backlog_offers_sprints_to_managers_inside_their_own_team(): void
    {
        $this->actingAs($this->makeUser(null, $this->a));
        $this->assertCount(0, $this->get(route('backlog.index'))->viewData('sprints'));

        $this->actingAs($this->makeUser('projectManager', $this->a));
        $this->assertSame($this->ids([$this->plannedA, $this->activeA]), $this->ids($this->get(route('backlog.index'))->viewData('sprints')));

        $this->actingAs($this->makeUser('admin', $this->a));
        $this->assertSame($this->ids([$this->plannedA, $this->activeA, $this->plannedB]), $this->ids($this->get(route('backlog.index'))->viewData('sprints')));
    }
}
