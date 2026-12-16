<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\ReportMetrics;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** The report arithmetic with a fixed clock (every "now" is passed in) and no database. */
class ReportCalculationsTest extends TestCase
{
    private function at(string $moment): CarbonImmutable
    {
        return CarbonImmutable::parse($moment, 'UTC');
    }

    public function test_points_are_signed_percentage_point_differences(): void
    {
        $this->assertSame('+25.0 pp', ReportMetrics::points(75.0, 50.0));
        $this->assertSame('-2.5 pp', ReportMetrics::points(40.0, 42.5));
        $this->assertSame('+2.3 pp', ReportMetrics::points(2.34, 0.0));
        $this->assertNull(ReportMetrics::points(0.0, 0.0));
    }

    public function test_deltas(): void
    {
        $this->assertSame(['value' => 4, 'delta' => '+100%'], ReportMetrics::delta(4, 2));
        $this->assertSame(['value' => 3, 'delta' => null], ReportMetrics::delta(3, 0));
        $this->assertSame('+1.5', ReportMetrics::dayDelta(5.0, 3.5));
        $this->assertSame('-1.5', ReportMetrics::dayDelta(2.0, 3.5));
        $this->assertNull(ReportMetrics::dayDelta(2.0, 0.0));
    }

    public function test_aging_puts_each_open_ticket_in_one_bucket_and_flags_the_oldest(): void
    {
        $now = $this->at('2026-12-10 12:00');
        // ages in days: 0, 3, 20, 8, 14, 15
        $created = array_map(fn (string $m) => $this->at($m), ['2026-12-10 07:00', '2026-12-07 12:00', '2026-11-20 12:00', '2026-12-02 12:00', '2026-11-26 12:00', '2026-11-25 12:00']);

        $aging = ReportMetrics::aging($created, $now);

        $this->assertSame([1, 1, 0, 2, 2], array_column($aging, 'count'));
        $this->assertSame([16.7, 16.7, 0.0, 33.3, 33.3], array_column($aging, 'percent'));
        $this->assertSame([false, false, false, false, true], array_column($aging, 'danger'));
        $this->assertSame(array_fill(0, 5, 0), array_column(ReportMetrics::aging([], $now), 'count'));
    }

    public function test_forecast_of_a_running_sprint_projects_the_pace_so_far(): void
    {
        $start = $this->at('2026-12-01 00:00');
        $now = $this->at('2026-12-05 12:00'); // day 5 of 14

        $behind = ReportMetrics::forecast(10, 3, $start, 14, false, $now);
        $this->assertSame(['percent' => 80.0, 'done' => 8, 'total' => 10, 'on_track' => false], $behind);

        $ahead = ReportMetrics::forecast(10, 4, $start, 14, false, $now);
        $this->assertSame(['percent' => 100.0, 'done' => 10, 'total' => 10, 'on_track' => true], $ahead);

        $empty = ReportMetrics::forecast(0, 0, $start, 14, false, $now);
        $this->assertSame(['percent' => 0.0, 'done' => 0, 'total' => 0, 'on_track' => true], $empty);
    }

    public function test_forecast_of_a_closed_sprint_is_what_it_delivered(): void
    {
        $forecast = ReportMetrics::forecast(10, 7, $this->at('2026-12-01 00:00'), 14, true, $this->at('2027-02-01 00:00'));

        $this->assertSame(['percent' => 70.0, 'done' => 7, 'total' => 10, 'on_track' => false], $forecast);
    }

    public function test_burndown_of_a_running_sprint_stops_at_today(): void
    {
        $done = [$this->at('2026-12-02 10:00'), $this->at('2026-12-03 09:00')];

        $b = ReportMetrics::burndown($this->at('2026-12-01 00:00'), $this->at('2026-12-05 00:00'), 4, $done, null, $this->at('2026-12-03 15:00'));

        $this->assertSame(['Dec 1', 'Dec 2', 'Dec 3', 'Dec 4', 'Dec 5'], $b['labels']);
        $this->assertEquals([4, 3, 2, 1, 0], $b['ideal']);
        $this->assertSame([4, 3, 2], $b['actual']);
    }

    public function test_burndown_of_a_closed_sprint_stops_at_the_day_it_was_closed(): void
    {
        $done = [$this->at('2026-12-02 10:00'), $this->at('2026-12-03 09:00')];

        $b = ReportMetrics::burndown($this->at('2026-12-01 00:00'), $this->at('2026-12-05 00:00'), 4, $done, $this->at('2026-12-04 08:00'), $this->at('2026-12-20 00:00'));

        $this->assertSame([4, 3, 2, 2], $b['actual']);
    }

    public function test_burndown_after_the_end_of_an_unclosed_sprint_stops_at_its_last_day(): void
    {
        $b = ReportMetrics::burndown($this->at('2026-12-01 00:00'), $this->at('2026-12-05 00:00'), 4, [], null, $this->at('2026-12-20 00:00'));

        $this->assertSame([4, 4, 4, 4, 4], $b['actual']);
    }
}
