<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Ticket;
use App\Services\Reports\AchievementReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A due date without a time means "by the end of that day" (as Ticket::overdue() reads it). */
class AchievementOnTimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 10)->setTime(15, 0)->setTimezone(config('app.timezone')));
    }

    /** The onTime flag of the user's single resolved ticket (null when it has no due date). */
    private function onTime(string $due, string $resolvedCairo): ?bool
    {
        $user = $this->makeUser();
        $ticket = Ticket::factory()->resolved()->create([
            'due_date' => CarbonImmutable::parse($due, config('app.timezone')),
            'resolved_at' => CarbonImmutable::parse($resolvedCairo, 'Africa/Cairo')->setTimezone(config('app.timezone')),
        ]);
        $user->assignedTickets()->attach($ticket->id);

        return app(AchievementReportBuilder::class)->build($user, 7)->items[0]->onTime;
    }

    public function test_resolved_on_the_due_day_is_on_time_for_a_date_only_due_date(): void
    {
        $this->assertTrue($this->onTime('2026-12-10 00:00:00', '2026-12-10 12:00:00'));
    }

    public function test_resolved_the_day_after_is_late(): void
    {
        $this->assertFalse($this->onTime('2026-12-09 00:00:00', '2026-12-10 12:00:00'));
    }

    public function test_a_due_date_with_a_time_is_still_compared_to_the_minute(): void
    {
        $this->assertFalse($this->onTime('2026-12-10 09:00:00', '2026-12-10 13:00:00'));
    }
}
