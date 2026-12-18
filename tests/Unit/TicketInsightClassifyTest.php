<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Tech\Tickets\TicketInsightService;
use Carbon\Carbon;
use Tests\TestCase;

/** The deadline rule of the tickets widgets: a moment is compared as a moment, a date-only deadline lasts all day. */
class TicketInsightClassifyTest extends TestCase
{
    private function now(): Carbon
    {
        return Carbon::parse('2026-12-11 15:30:00');
    }

    private function state(?string $due): string
    {
        return TicketInsightService::classify($due === null ? null : Carbon::parse($due), $this->now());
    }

    public function test_the_numbers_agree_with_the_tasks_area(): void
    {
        $this->assertSame(3, TicketInsightService::SOON_DAYS);
        $this->assertSame(20, TicketInsightService::AT_RISK_OVERDUE_PERCENT);
        $this->assertSame(7, TicketInsightService::LONG_STALLED_DAYS);
    }

    public function test_no_due_date_is_no_deadline(): void
    {
        $this->assertSame('no_deadline', $this->state(null));
    }

    public function test_a_deadline_with_a_time_is_compared_as_a_moment(): void
    {
        $this->assertSame('overdue', $this->state('2026-12-11 15:29:59'), 'one second ago, same day');
        $this->assertSame('soon', $this->state('2026-12-11 15:30:00'), 'right now is not overdue yet');
        $this->assertSame('soon', $this->state('2026-12-11 23:00:00'), 'later today');
        $this->assertSame('overdue', $this->state('2026-12-11 09:00:00'), 'earlier today: the date alone would say today');
    }

    public function test_a_date_only_deadline_lasts_until_the_end_of_that_day(): void
    {
        $this->assertSame('soon', $this->state('2026-12-11'), 'due today, it is 15:30');
        $this->assertSame('overdue', $this->state('2026-12-10'), 'due yesterday');
    }

    public function test_the_soon_window_ends_with_the_last_second_of_today_plus_three_days(): void
    {
        $this->assertSame('soon', $this->state('2026-12-14'), 'date-only, today + 3');
        $this->assertSame('soon', $this->state('2026-12-14 23:59:59'));
        $this->assertSame('on_time', $this->state('2026-12-15'), 'date-only, today + 4');
        $this->assertSame('on_time', $this->state('2026-12-15 00:01:00'));
        $this->assertSame('on_time', $this->state('2027-01-20'));
    }
}
