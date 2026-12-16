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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The counters are one query, and they are the numbers EmployeeWorkTest has always expected. */
class EmployeeWorkQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private function seedWork(User $user): void
    {
        foreach ([
            [TicketStatus::Open, now()->addDays(30)], [TicketStatus::Open, now()->subDays(2)], [TicketStatus::Resolved, now()->addDays(30)],
            [TicketStatus::Archived, now()->addDays(30)], [TicketStatus::Draft, now()->addDays(30)],
        ] as [$status, $due]) {
            Ticket::factory()->create(['status' => $status, 'due_date' => $due, 'resolved_at' => $status === TicketStatus::Resolved ? now() : null])->assignees()->attach($user);
        }

        foreach ([
            [TaskStatus::ToDo, 30], [TaskStatus::ToDo, -2], [TaskStatus::Completed, 30], [TaskStatus::Cancelled, 30], [TaskStatus::Draft, 30],
        ] as [$status, $days]) {
            Task::factory()->create(['status' => $status, 'due_date' => now()->addDays($days)->toDateString(), 'completed_at' => $status === TaskStatus::Completed ? now() : null])->assignees()->attach($user);
        }

        Ticket::factory()->create()->assignees()->attach($this->makeUser()); // somebody else's
    }

    public function test_the_counters_are_the_same_numbers(): void
    {
        $user = $this->makeUser();
        $this->seedWork($user);

        $counts = app(EmployeeWork::class)->counts($user);

        $this->assertSame(['total' => 4, 'open' => 2, 'overdue' => 1, 'done' => 2], $counts['tickets']);
        $this->assertSame(['total' => 3, 'open' => 2, 'overdue' => 1, 'done' => 1], $counts['tasks']);
        $this->assertSame($counts, app(EmployeeWork::class)->for($user)['counts']);
    }

    public function test_all_eight_counters_come_from_one_query(): void
    {
        $user = $this->makeUser();
        $this->seedWork($user);
        $work = app(EmployeeWork::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $work->counts($user);
        $counting = count(DB::getQueryLog());

        DB::flushQueryLog();
        $work->for($user);
        $whole = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(1, $counting);
        // the counters (1) + for each list: its page count, its page and the teams of its rows (3)
        $this->assertSame(7, $whole);
    }
}
