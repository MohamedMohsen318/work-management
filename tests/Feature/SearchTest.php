<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Task;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('search', ['q' => 'gateway']))->assertRedirect(route('login'));
    }

    public function test_without_a_query_the_page_shows_the_prompt(): void
    {
        $this->signIn();

        $this->get(route('search'))->assertOk()->assertSee(__('search.prompt', ['min' => 2]))->assertDontSee('data-group=', false);
    }

    public function test_it_finds_tickets_and_tasks_and_groups_them(): void
    {
        $pm = $this->signIn('projectManager');
        Ticket::factory()->create(['title' => 'Payment gateway down']);
        Ticket::factory()->create(['title' => 'Typo on login page']);
        // search follows the scope rule, so the task has to sit in the searcher's team
        Task::factory()->create(['title' => 'Gateway retry job', 'team_id' => $pm->team_id]);

        $this->get(route('search', ['q' => 'gateway']))->assertOk()
            ->assertSee('data-search-total="2"', false)
            ->assertSee('data-group="tickets"', false)->assertSee('data-group="tasks"', false)
            ->assertSee('Payment gateway down')->assertSee('Gateway retry job')
            ->assertDontSee('Typo on login page');
    }

    public function test_it_matches_a_reference(): void
    {
        $this->signIn();
        $ticket = Ticket::factory()->create(['title' => 'Unrelated title']);

        $this->get(route('search', ['q' => $ticket->reference]))->assertOk()->assertSee('Unrelated title');
    }

    public function test_the_user_group_is_hidden_from_non_admins_and_shown_to_admins(): void
    {
        $this->makeUser(null, null, ['name' => 'Zed Finder']);

        $this->signIn();
        $this->get(route('search', ['q' => 'Finder']))->assertOk()->assertDontSee('Zed Finder')->assertDontSee('data-group="users"', false);

        $this->signIn('outsider');
        $this->get(route('search', ['q' => 'Finder']))->assertOk()->assertDontSee('Zed Finder');

        $this->signIn('admin');
        $this->get(route('search', ['q' => 'Finder']))->assertOk()->assertSee('data-group="users"', false)->assertSee('Zed Finder');
    }

    public function test_a_too_short_query_goes_back_to_the_search_page_with_an_error(): void
    {
        $this->signIn();

        $this->from(route('tickets.index'))->get(route('search', ['q' => 'a']))
            ->assertRedirect(route('search'))
            ->assertSessionHasErrors('q');
    }

    public function test_each_group_is_capped_but_shows_the_real_total_and_a_link_to_the_full_list(): void
    {
        $this->signIn();
        Ticket::factory()->count(12)->create(['title' => 'Capprobe']);

        $this->get(route('search', ['q' => 'Capprobe']))->assertOk()
            ->assertSee('data-search-total="12"', false)
            ->assertSee(route('tickets.index', ['q' => 'Capprobe']), false);
    }

    public function test_the_header_search_box_posts_to_the_search_page(): void
    {
        $this->signIn();

        $this->get(route('overview'))->assertOk()->assertSee('action="'.route('search').'"', false);
    }

    public function test_the_page_is_translated_and_rtl_in_arabic(): void
    {
        $this->signIn()->update(['locale' => 'ar']);
        Ticket::factory()->create(['title' => 'Payment gateway down']);

        $this->get(route('search', ['q' => 'gateway']))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('search.title', [], 'ar'))
            ->assertSee('Payment gateway down');
    }
}
