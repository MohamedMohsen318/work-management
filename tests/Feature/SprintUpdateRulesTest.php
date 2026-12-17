<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sprint;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** UpdateSprintRequest: overlap check, strict Y-m-d dates and name uniqueness that matches the database. */
class SprintUpdateRulesTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        // the manager and the sprint have to be in the same team, or the team rule refuses every edit
        $this->team = $this->defaultTeam();
        $this->signIn('projectManager');
    }

    /** @param array<string, mixed> $attributes */
    private function sprint(string $start, string $end, array $attributes = []): Sprint
    {
        return Sprint::factory()->create($attributes + ['team_id' => $this->team->id, 'start_date' => $start, 'end_date' => $end]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(string $start, string $end, array $overrides = []): array
    {
        return $overrides + ['name' => 'Renamed Sprint', 'goal' => 'A long enough goal sentence.', 'start_date' => $start, 'end_date' => $end];
    }

    public function test_moving_a_sprint_onto_another_open_sprint_of_the_team_is_rejected(): void
    {
        $this->sprint('2030-05-01', '2030-05-14');
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-10', '2030-05-20'))->assertSessionHasErrors('start_date');

        $this->assertSame('2030-06-01', $mine->fresh()->start_date->toDateString());
    }

    public function test_sharing_a_single_day_counts_as_an_overlap(): void
    {
        $this->sprint('2030-05-01', '2030-05-14');
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-14', '2030-05-25'))->assertSessionHasErrors('start_date');
    }

    public function test_adjacent_dates_are_accepted(): void
    {
        $this->sprint('2030-05-01', '2030-05-14');
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-15', '2030-05-28'))->assertSessionHasNoErrors();

        $this->assertSame('2030-05-15', $mine->fresh()->start_date->toDateString());
    }

    public function test_overlapping_the_active_sprint_is_rejected(): void
    {
        $this->sprint('2030-05-01', '2030-05-14', ['status' => 'active']);
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-05', '2030-05-10'))->assertSessionHasErrors('start_date');
    }

    public function test_extending_an_active_sprint_into_the_next_one_is_rejected(): void
    {
        $active = $this->sprint('2030-05-01', '2030-05-14', ['status' => 'active']);
        $this->sprint('2030-05-15', '2030-05-28');

        $this->put(route('sprints.update', $active), $this->payload('2030-05-01', '2030-05-20'))->assertSessionHasErrors('start_date');
    }

    public function test_the_sprint_never_collides_with_itself(): void
    {
        $mine = $this->sprint('2030-05-01', '2030-05-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-03', '2030-05-12'))->assertSessionHasNoErrors();
    }

    public function test_completed_other_team_and_deleted_sprints_do_not_block(): void
    {
        $this->sprint('2030-05-01', '2030-05-14', ['status' => 'completed']);
        Sprint::factory()->create(['team_id' => Team::factory()->create()->id, 'start_date' => '2030-05-01', 'end_date' => '2030-05-14']);
        $this->sprint('2030-05-01', '2030-05-14')->delete();
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-05', '2030-05-10'))->assertSessionHasNoErrors();
    }

    public function test_unchanged_dates_of_an_already_overlapping_sprint_do_not_block_other_edits(): void
    {
        $this->sprint('2030-05-01', '2030-05-14');
        $mine = $this->sprint('2030-05-10', '2030-05-20');

        $this->put(route('sprints.update', $mine), $this->payload('2030-05-10', '2030-05-20'))->assertSessionHasNoErrors();

        $this->assertSame('Renamed Sprint', $mine->fresh()->name);
    }

    public function test_a_closed_sprint_reports_its_state_error_not_an_overlap(): void
    {
        $this->sprint('2030-05-01', '2030-05-14');
        $closed = $this->sprint('2030-06-01', '2030-06-14', ['status' => 'completed']);

        $this->put(route('sprints.update', $closed), $this->payload('2030-05-05', '2030-05-10'))
            ->assertSessionHasNoErrors()->assertSessionHas('error');
    }

    public function test_dates_must_be_written_as_year_month_day(): void
    {
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        foreach (['10/03/2030', 'tomorrow', 'not-a-date', '2030-02-30'] as $bad) {
            $this->put(route('sprints.update', $mine), $this->payload($bad, '2030-06-20'))->assertSessionHasErrors('start_date');
            $this->put(route('sprints.update', $mine), $this->payload('2030-06-01', $bad))->assertSessionHasErrors('end_date');
        }

        $this->assertSame('2030-06-01', $mine->fresh()->start_date->toDateString());
    }

    public function test_a_name_held_by_a_deleted_sprint_is_a_validation_error_not_a_server_error(): void
    {
        $this->sprint('2030-05-01', '2030-05-14', ['name' => 'Old Sprint Name'])->delete();
        $mine = $this->sprint('2030-06-01', '2030-06-14');

        $this->put(route('sprints.update', $mine), $this->payload('2030-06-01', '2030-06-14', ['name' => 'Old Sprint Name']))
            ->assertSessionHasErrors('name');
    }

    public function test_keeping_its_own_name_is_fine(): void
    {
        $mine = $this->sprint('2030-06-01', '2030-06-14', ['name' => 'Keep This Name']);

        $this->put(route('sprints.update', $mine), $this->payload('2030-06-01', '2030-06-14', ['name' => 'Keep This Name']))->assertSessionHasNoErrors();
    }
}
