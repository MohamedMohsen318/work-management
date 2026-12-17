<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TaskStatus;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\AchievementReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ExportRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 10)->setTime(15, 0)->setTimezone(config('app.timezone')));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $user = $this->makeUser();

        $this->get(route('reports.achievement.export', [$user, 'pdf']))->assertRedirect(route('login'));
        $this->get(route('reports.tickets.export.file', 'xlsx'))->assertRedirect(route('login'));
    }

    public function test_only_the_owner_and_admins_may_export_an_achievement_report(): void
    {
        $owner = $this->makeUser();

        foreach (['admin' => 200, 'projectManager' => 403, 'outsider' => 403] as $state => $status) {
            $this->actingAs($this->makeUser($state))
                ->get(route('reports.achievement.export', [$owner, 'xlsx']))->assertStatus($status);
        }

        $this->actingAs($this->makeUser())->get(route('reports.achievement.export', [$owner, 'pdf']))->assertForbidden();
        $this->actingAs($owner)->get(route('reports.achievement.export', [$owner, 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_an_export_is_logged_and_an_unknown_period_means_seven_days(): void
    {
        $user = $this->signIn();

        $this->get(route('reports.achievement.export', [$user, 'pdf', 'days' => 90]))->assertOk();

        $log = ReportExport::query()->sole();
        $this->assertSame(7, (int) $log->period_days);
        $this->assertSame('achievement', $log->report);
    }

    public function test_the_period_starts_at_cairo_midnight_and_only_assigned_work_counts(): void
    {
        $user = $this->makeUser();
        $edge = now('Africa/Cairo')->startOfDay()->subDays(6)->setTimezone(config('app.timezone'));

        $inside = Ticket::factory()->resolved()->create(['resolved_at' => $edge, 'due_date' => $edge->copy()->addDay()]);
        $before = Ticket::factory()->resolved()->create(['resolved_at' => $edge->copy()->subSecond()]);
        $earlier = Ticket::factory()->resolved()->create(['resolved_at' => $edge->copy()->subDays(3)]);
        Ticket::factory()->resolved()->create(); // not assigned to the user
        $late = Task::factory()->status(TaskStatus::Completed)->create([
            'completed_at' => now()->subDay(), 'due_date' => now()->subDays(3)->toDateString(),
        ]);

        $user->assignedTickets()->attach([$inside->id, $before->id, $earlier->id]);
        $user->assignedTasks()->attach($late->id);

        $report = app(AchievementReportBuilder::class)->build($user, 7);

        $this->assertSame(1, $report->figures->ticketsDone);
        $this->assertSame(1, $report->figures->tasksDone);
        $this->assertSame(1, $report->figures->previousDone);
        $this->assertSame(0.5, $report->figures->onTimeRate);
    }

    public function test_an_empty_report_has_no_rates(): void
    {
        $report = app(AchievementReportBuilder::class)->build($this->makeUser(), 30);

        $this->assertNull($report->figures->onTimeRate);
        $this->assertNull($report->figures->averageHours);
        $this->assertSame([], $report->items);
    }

    public function test_ticket_excel_follows_the_filters_and_exports_the_description_as_text(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', $team);
        Ticket::factory()->create(['team_id' => $team->id, 'description' => '<p>Payment <strong>failed</strong></p>']);
        Ticket::factory()->create(['title' => 'Other team ticket', 'team_id' => Team::factory()->create()->id]);

        $response = $this->get(route('reports.tickets.export.file', ['format' => 'xlsx', 'team_id' => $team->id]));
        $response->assertOk()->assertDownload();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        $this->assertStringContainsString('Payment failed', $xml);
        $this->assertStringNotContainsString('&lt;strong&gt;', $xml);
        $this->assertStringNotContainsString('Other team ticket', $xml);
    }

    public function test_ticket_pdf_is_downloaded(): void
    {
        $this->signIn('projectManager');
        Ticket::factory()->create(['title' => 'مشكلة في الدفع']);

        $response = $this->get(route('reports.tickets.export.file', 'pdf'));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_the_profile_and_users_pages_link_to_the_achievement_export(): void
    {
        $member = $this->signIn();
        $this->get(route('profile.edit'))->assertOk()->assertSee('/reports/achievement/'.$member->id.'/pdf', false);

        $this->signIn('admin');
        $this->get(route('users.index'))->assertOk()->assertSee('/reports/achievement/'.$member->id.'/xlsx', false);
    }

    public function test_the_ticket_report_page_offers_both_buttons(): void
    {
        $this->signIn('projectManager');

        $this->get(route('reports.tickets'))->assertOk()
            ->assertSee(route('reports.tickets.export.file', 'pdf'), false)
            ->assertSee(route('reports.tickets.export.file', 'xlsx'), false);
    }
}
