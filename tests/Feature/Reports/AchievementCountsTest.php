<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\Reports\AchievementCounts;
use App\Services\Reports\AchievementReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AchievementCountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 10)->setTime(15, 0)->setTimezone(config('app.timezone')));
    }

    public function test_counts_by_period_and_assignment_and_matches_the_exported_report(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $edge = now('Africa/Cairo')->startOfDay()->subDays(6)->setTimezone(config('app.timezone'));

        $inWeek = Ticket::factory()->resolved()->create(['resolved_at' => $edge]);
        $inMonth = Ticket::factory()->resolved()->create(['resolved_at' => $edge->copy()->subSecond()]);
        $tooOld = Ticket::factory()->resolved()->create(['resolved_at' => $edge->copy()->subDays(40)]);
        $deleted = Ticket::factory()->resolved()->create();
        $task = Task::factory()->status(TaskStatus::Completed)->create(['completed_at' => now()->subDay()]);

        $user->assignedTickets()->attach([$inWeek->id, $inMonth->id, $tooOld->id, $deleted->id]);
        $user->assignedTasks()->attach($task->id);
        $other->assignedTasks()->attach($task->id);
        $deleted->delete();

        $counts = app(AchievementCounts::class)->forUsers([$user->id, $other->id]);

        $this->assertSame(['tickets' => 1, 'tasks' => 1, 'total' => 2], $counts[$user->id][7]);
        $this->assertSame(['tickets' => 2, 'tasks' => 1, 'total' => 3], $counts[$user->id][30]);
        $this->assertSame(1, $counts[$other->id][7]['total']);

        foreach (AchievementCounts::PERIODS as $days) {
            $report = app(AchievementReportBuilder::class)->build($user, $days);
            $this->assertSame($counts[$user->id][$days]['total'], $report->figures->ticketsDone + $report->figures->tasksDone);
        }
    }

    public function test_the_users_page_shows_both_columns(): void
    {
        $this->signIn('admin');

        $response = $this->get(route('users.index'))->assertOk()
            ->assertSee(__('achievement.last_7'))->assertSee(__('achievement.last_30'));

        $this->assertSame(0, $response->viewData('achievements')[auth()->id()][7]['total']);
    }
}
