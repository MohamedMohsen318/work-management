<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\EmployeeWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeWorkTest extends TestCase
{
    use RefreshDatabase;

    private function ticketFor(User $user, array $attributes = []): Ticket
    {
        $ticket = Ticket::factory()->create($attributes + ['due_date' => now()->addDays(30)]);
        $ticket->assignees()->attach($user);

        return $ticket;
    }

    private function taskFor(User $user, array $attributes = []): Task
    {
        $task = Task::factory()->create($attributes + ['status' => TaskStatus::ToDo, 'due_date' => now()->addDays(30)->toDateString()]);
        $task->assignees()->attach($user);

        return $task;
    }

    public function test_counters_cover_only_the_employees_own_work_without_drafts_or_cancelled_tasks(): void
    {
        $user = $this->makeUser();
        $this->ticketFor($user, ['status' => TicketStatus::Open]);
        $this->ticketFor($user, ['status' => TicketStatus::Open, 'due_date' => now()->subDays(2)]);
        $this->ticketFor($user, ['status' => TicketStatus::Resolved, 'resolved_at' => now()]);
        $this->ticketFor($user, ['status' => TicketStatus::Archived]);
        $this->ticketFor($user, ['status' => TicketStatus::Draft]);
        $this->ticketFor($this->makeUser());
        $this->taskFor($user);
        $this->taskFor($user, ['due_date' => now()->subDays(2)->toDateString()]);
        $this->taskFor($user, ['status' => TaskStatus::Completed, 'completed_at' => now()]);
        $this->taskFor($user, ['status' => TaskStatus::Cancelled]);
        $this->taskFor($user, ['status' => TaskStatus::Draft]);
        $this->taskFor($this->makeUser());

        $work = app(EmployeeWork::class)->for($user);

        $this->assertSame(['total' => 4, 'open' => 2, 'overdue' => 1, 'done' => 2], $work['counts']['tickets']);
        $this->assertSame(['total' => 3, 'open' => 2, 'overdue' => 1, 'done' => 1], $work['counts']['tasks']);
        $this->assertSame(4, $work['tickets']->total());
        $this->assertSame(3, $work['tasks']->total());
    }

    public function test_the_profile_shows_my_work_and_not_someone_elses(): void
    {
        $me = $this->signIn();
        $this->ticketFor($me, ['title' => 'My assigned ticket']);
        $this->taskFor($me, ['title' => 'My assigned task']);
        $this->ticketFor($this->makeUser(), ['title' => 'Somebody else ticket']);

        $this->get(route('profile.edit'))->assertOk()
            ->assertSee('My assigned ticket')->assertSee('My assigned task')
            ->assertDontSee('Somebody else ticket')
            ->assertSee('data-work-count="tickets-total">1<', false)
            ->assertSee('data-work-count="tasks-total">1<', false);
    }

    public function test_each_list_is_paginated_on_its_own(): void
    {
        $me = $this->signIn();
        foreach (range(1, EmployeeWork::PER_PAGE + 1) as $i) {
            $this->ticketFor($me);
        }
        $this->taskFor($me);

        $response = $this->get(route('profile.edit', ['tickets_page' => 2]))->assertOk();

        $this->assertCount(1, $response->viewData('work')['tickets']->items());
        $this->assertCount(1, $response->viewData('work')['tasks']->items());
    }

    public function test_only_admins_see_another_employees_work(): void
    {
        $employee = $this->makeUser();
        $this->ticketFor($employee, ['title' => 'Employee ticket']);

        $this->signIn('admin');
        $this->get(route('employees.work', $employee))->assertOk()->assertSee('Employee ticket');

        foreach (['projectManager', 'stakeholder', null] as $state) {
            $this->signIn($state);
            $this->get(route('employees.work', $employee))->assertForbidden();
        }

        $this->actingAs($employee);
        $this->get(route('employees.work', $employee))->assertOk();
    }
}
