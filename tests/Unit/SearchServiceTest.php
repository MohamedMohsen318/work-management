<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Task;
use App\Models\Ticket;
use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rules of SearchService: grouping, caps, totals and who may find users. */
class SearchServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): SearchService
    {
        return app(SearchService::class);
    }

    public function test_it_returns_separate_groups_with_their_totals(): void
    {
        Ticket::factory()->create(['title' => 'Alpha ticket']);
        Task::factory()->count(2)->create(['title' => 'Alpha task']);
        Ticket::factory()->create(['title' => 'Something else']);

        $result = $this->service()->search('Alpha', $this->makeUser('admin'));

        $this->assertSame(1, $result['tickets']['total']);
        $this->assertSame(2, $result['tasks']['total']);
        $this->assertSame(3, $result['total']);
        $this->assertSame('Alpha ticket', $result['tickets']['items']->first()->title);
    }

    public function test_the_search_text_is_trimmed(): void
    {
        Ticket::factory()->create(['title' => 'Alpha ticket']);

        $result = $this->service()->search('  Alpha  ', $this->makeUser('admin'));

        $this->assertSame('Alpha', $result['term']);
        $this->assertSame(1, $result['tickets']['total']);
    }

    public function test_items_are_capped_per_group_but_the_total_is_real(): void
    {
        Ticket::factory()->count(SearchService::PER_GROUP + 2)->create(['title' => 'Capprobe']);

        $result = $this->service()->search('Capprobe', $this->makeUser('admin'));

        $this->assertCount(SearchService::PER_GROUP, $result['tickets']['items']);
        $this->assertSame(SearchService::PER_GROUP + 2, $result['tickets']['total']);
    }

    public function test_only_admins_get_the_user_group(): void
    {
        $this->makeUser(null, null, ['name' => 'Zed Finder']);

        $this->assertNull($this->service()->search('Finder', $this->makeUser())['users']);
        $this->assertNull($this->service()->search('Finder', $this->makeUser('projectManager'))['users']);
        $this->assertNull($this->service()->search('Finder', $this->makeUser('stakeholder'))['users']);

        $admin = $this->service()->search('Finder', $this->makeUser('admin'));

        $this->assertSame(1, $admin['users']['total']);
        $this->assertSame('Zed Finder', $admin['users']['items']->first()->name);
        $this->assertSame(1, $admin['total'], 'users count in the grand total');
    }

    public function test_users_are_found_by_name_username_or_email(): void
    {
        $target = $this->makeUser(null, null, ['name' => 'Plain Name', 'username' => 'uniqueuser77', 'email' => 'mail77@example.test']);
        $admin = $this->makeUser('admin');

        foreach (['Plain Name', 'uniqueuser77', 'mail77@example'] as $term) {
            $found = $this->service()->search($term, $admin)['users']['items']->pluck('id')->all();
            $this->assertContains($target->id, $found, "term: $term");
        }
    }

    public function test_it_finds_nothing_for_an_unknown_term(): void
    {
        Ticket::factory()->create();

        $result = $this->service()->search('zzzz-no-such-thing', $this->makeUser('admin'));

        $this->assertSame(0, $result['total']);
        $this->assertCount(0, $result['tickets']['items']);
    }
}
