<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sprint;
use App\Models\Team;
use App\Models\User;
use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class SearchSprintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_finds_sprints_by_name_or_team_name_and_counts_them(): void
    {
        $pm = $this->signIn('projectManager');
        // search follows the scope rule, so both sprints have to be inside the searcher's own team
        Sprint::factory()->create(['name' => 'Release train', 'team_id' => $pm->team_id]);
        Sprint::factory()->create(['name' => 'Hardening', 'team_id' => $pm->team_id]);
        Team::query()->whereKey($pm->team_id)->update(['name' => 'Zephyr squad']);

        $this->get(route('search', ['q' => 'Release train']))->assertOk()
            ->assertSee('data-group="sprints"', false)
            ->assertSee('data-search-total="1"', false)
            ->assertSee('Release train')->assertDontSee('Hardening');

        $this->get(route('search', ['q' => 'Zephyr']))->assertOk()->assertSee('Hardening');
    }

    public function test_deleted_sprints_are_not_found(): void
    {
        Sprint::factory()->create(['name' => 'Ghost sprint'])->delete();

        $result = app(SearchService::class)->search('Ghost', $this->makeUser());

        $this->assertSame(0, $result['sprints']['total']);
    }

    public function test_the_group_is_capped_and_links_to_the_sprint_list(): void
    {
        // one sprint per team: a team holds one sprint of a given name, and only the owner sees every team's
        $this->signIn('admin');
        Sprint::factory()->count(SearchService::PER_GROUP + 2)->create(['name' => 'Capprobe']);

        $this->get(route('search', ['q' => 'Capprobe']))->assertOk()
            ->assertSee('data-search-total="12"', false)
            ->assertSee(route('sprints.index', ['q' => 'Capprobe']), false);
    }

    public function test_the_group_follows_the_sprint_view_permission(): void
    {
        Gate::policy(Sprint::class, NoSprintAccess::class);
        Sprint::factory()->create(['name' => 'Secret sprint']);
        $this->signIn();

        $this->get(route('search', ['q' => 'Secret']))->assertOk()
            ->assertDontSee('data-group="sprints"', false)->assertDontSee('Secret sprint');
    }

    public function test_the_page_header_is_translated(): void
    {
        $this->signIn();

        $this->get(route('search'))->assertOk()
            ->assertSee(__('search.subtitle'))
            ->assertDontSee('search.subtitle');
    }
}

class NoSprintAccess
{
    public function viewAny(User $user): bool
    {
        return false;
    }
}
