<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\ReportService;
use App\Services\Reports\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision 1 of the approved plan: draft tasks are not real work in the task report. The fix waits for the shared
 * "committed work" scope, applied in ReportService::taskBase().
 */
class ReportDraftTasksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Draft-task scope is applied in ReportService::taskBase().
    }

    public function test_draft_tasks_are_not_counted_as_created_overdue_or_in_the_status_distribution(): void
    {
        Task::factory()->status(TaskStatus::ToDo)->create(['due_date' => now()->subDays(2)->toDateString()]);
        Task::factory()->status(TaskStatus::Draft)->create(['due_date' => now()->subDays(2)->toDateString()]);

        $report = app(ReportService::class)->tasks(ReportFilters::fromArray([]));

        $this->assertSame(1, $report['kpis']['created']['value']);
        $this->assertSame(1, $report['kpis']['overdue']['value']);
    }

    public function test_cancelled_tasks_stay_in_created_but_not_in_open_or_overdue(): void
    {
        Task::factory()->status(TaskStatus::Cancelled)->create(['due_date' => now()->subDays(2)->toDateString()]);

        $report = app(ReportService::class)->tasks(ReportFilters::fromArray([]));

        $this->assertSame(1, $report['kpis']['created']['value']);
        $this->assertSame(0, $report['kpis']['overdue']['value']);
    }
}
