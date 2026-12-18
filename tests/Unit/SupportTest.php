<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\DurationFormatter;
use App\Services\Reports\Percent;
use App\Services\Reports\ReportFilters;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupportTest extends TestCase
{
    /** @return array<string, array{0: int, 1: string}> */
    public static function englishDurations(): array
    {
        return [
            'under a minute' => [30, 'less than a minute'],
            'one minute' => [60, '1 minute'],
            'minutes' => [45 * 60, '45 minutes'],
            'four hours' => [4 * 3600, '4 hours'],
            'one day' => [86400, '1 day'],
            'hours and minutes' => [12 * 3600 + 15 * 60, '12 hours 15 minutes'],
            'two units only' => [86400 + 3 * 3600 + 20 * 60, '1 day 3 hours'],
        ];
    }

    #[DataProvider('englishDurations')]
    public function test_durations_are_humanised_in_english(int $seconds, string $expected): void
    {
        App::setLocale('en');

        $this->assertSame($expected, DurationFormatter::humanize($seconds));
    }

    public function test_durations_use_arabic_plural_forms(): void
    {
        App::setLocale('ar');

        $this->assertSame('ساعتان', DurationFormatter::humanize(2 * 3600));
        $this->assertSame('4 ساعات', DurationFormatter::humanize(4 * 3600));
        $this->assertSame('يوم', DurationFormatter::humanize(86400));
        $this->assertSame('12 ساعة و 15 دقيقة', DurationFormatter::humanize(12 * 3600 + 15 * 60));
    }

    public function test_percent_helpers(): void
    {
        $this->assertSame(87.5, Percent::of(7, 8));
        $this->assertSame(0.0, Percent::of(5, 0));
        $this->assertSame('+100%', Percent::change(4, 2));
        $this->assertSame('-12%', Percent::change(44, 50, 0));
        $this->assertSame('+6.8%', Percent::change(1068, 1000));
        $this->assertNull(Percent::change(5, 0), 'no baseline => no delta');
    }

    public function test_report_filters_default_to_the_last_30_days_and_know_their_previous_period(): void
    {
        $filters = ReportFilters::fromArray([]);

        $this->assertSame(30, $filters->days());
        $previous = $filters->previous();
        $this->assertSame(30, $previous->days());
        $this->assertTrue($previous->to->lessThan($filters->from));
        $this->assertSame(1, (int) $previous->to->diffInSeconds($filters->from));
    }

    public function test_report_filters_cast_ids_and_ignore_blanks(): void
    {
        $filters = ReportFilters::fromArray(['team_id' => '3', 'priority' => '', 'date_from' => '2030-01-01', 'date_to' => '2030-01-10']);

        $this->assertSame(3, $filters->teamId);
        $this->assertNull($filters->priority);
        $this->assertSame(10, $filters->days());
    }
}
