<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Jobs\SendWeeklyReport;
use App\Mail\WeeklyReportMail;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\Reports\WeeklySummary;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WeeklyReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Sunday 8 March 2026, 08:00 in Cairo: the week is 1 to 7 March.
        $this->travelTo($this->cairo('2026-03-08 08:00'));
    }

    private function cairo(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Africa/Cairo')->setTimezone(config('app.timezone'));
    }

    public function test_it_counts_the_seven_full_days_before_today(): void
    {
        $user = $this->makeUser(null, null, ['name' => 'Worker One']);
        $later = now()->addDays(30);
        $inside = Ticket::factory()->resolved()->create(['created_at' => $this->cairo('2026-03-01 00:10'), 'resolved_at' => $this->cairo('2026-03-07 23:50'), 'due_date' => $later]);
        $inside->assignees()->attach($user);
        $today = Ticket::factory()->resolved()->create(['created_at' => $this->cairo('2026-03-08 01:00'), 'resolved_at' => $this->cairo('2026-03-08 01:00'), 'due_date' => $later]);
        $today->assignees()->attach($user);
        Ticket::factory()->create(['status' => TicketStatus::Draft, 'created_at' => $this->cairo('2026-03-03 12:00'), 'due_date' => $later]);
        $task = Task::factory()->create(['status' => TaskStatus::Completed, 'completed_at' => $this->cairo('2026-03-02 12:00')]);
        $task->assignees()->attach($user);

        $summary = app(WeeklySummary::class)->build();

        $this->assertSame(['2026-03-01', '2026-03-07'], [$summary['from'], $summary['to']]);
        $this->assertSame([1, 1, 1], [$summary['created'], $summary['resolved'], $summary['completed']]);
        $this->assertSame([['name' => 'Worker One', 'tickets' => 1, 'tasks' => 1, 'total' => 2]], $summary['employees']);
    }

    public function test_only_active_admins_who_accept_email_receive_it(): void
    {
        Mail::fake();
        $admin = $this->makeUser('admin');
        $this->makeUser('admin', null, ['notify_by_email' => false]);
        $this->makeUser('admin', null, ['is_active' => false]);
        $this->makeUser('projectManager');
        $this->makeUser();

        SendWeeklyReport::dispatchSync();

        Mail::assertQueued(WeeklyReportMail::class, 1);
        Mail::assertQueued(WeeklyReportMail::class, fn (WeeklyReportMail $mail): bool => $mail->hasTo($admin->email));
    }

    public function test_the_email_renders_names_as_plain_text(): void
    {
        $summary = ['from' => '2026-03-01', 'to' => '2026-03-07', 'created' => 3, 'resolved' => 2, 'completed' => 1, 'overdue_tickets' => 0, 'overdue_tasks' => 0,
            'employees' => [['name' => '<b>Eve</b>', 'tickets' => 1, 'tasks' => 0, 'total' => 1]]];

        $html = (new WeeklyReportMail('Admin', $summary))->render();

        $this->assertStringContainsString('&lt;b&gt;Eve&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Eve</b>', $html);
    }
}
