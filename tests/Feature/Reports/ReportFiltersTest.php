<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TicketCategory;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** One test per derived filter set, with a fixed clock. */
class ReportFiltersTest extends TestCase
{
    private function filters(array $input = []): ReportFilters
    {
        return ReportFilters::fromArray($input + ['date_from' => '2026-11-11', 'date_to' => '2026-12-10'], CarbonImmutable::parse('2026-12-10 12:00'));
    }

    public function test_the_default_period_is_the_30_days_ending_at_the_clock(): void
    {
        $f = ReportFilters::fromArray([], CarbonImmutable::parse('2026-12-10 12:00'));

        $this->assertSame('2026-11-11 00:00:00', $f->from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 23:59:59', $f->to->format('Y-m-d H:i:s'));
        $this->assertSame(30, $f->days());
    }

    public function test_previous_is_the_equally_long_period_just_before(): void
    {
        $p = $this->filters(['team_id' => '4'])->previous();

        $this->assertSame('2026-10-12 00:00:00', $p->from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-10 23:59:59', $p->to->format('Y-m-d H:i:s'));
        $this->assertSame(30, $p->days());
        $this->assertSame(4, $p->teamId, 'the other filters are kept');
    }

    public function test_for_team_replaces_only_the_team(): void
    {
        $f = $this->filters(['team_id' => '4', 'priority' => 'high', 'assignee_id' => '9']);
        $t = $f->forTeam(0);

        $this->assertSame(0, $t->teamId);
        $this->assertSame([4, 'high', 9], [$f->teamId, $f->priority, $f->assigneeId], 'the original is not changed');
        $this->assertSame(['high', 9], [$t->priority, $t->assigneeId]);
        $this->assertTrue($t->from->equalTo($f->from));
    }

    public function test_without_sprint_drops_the_sprint_and_its_comparison_only(): void
    {
        $f = $this->filters(['sprint_id' => '7', 'compare_sprint_id' => '6', 'team_id' => '2']);
        $w = $f->withoutSprint();

        $this->assertSame([null, null, 2], [$w->sprintId, $w->compareSprintId, $w->teamId]);
        $this->assertSame([7, 6], [$f->sprintId, $f->compareSprintId]);
    }

    public function test_the_category_is_the_enum_and_an_unknown_value_is_ignored(): void
    {
        $this->assertSame(TicketCategory::Bug, $this->filters(['category' => 'bug'])->category);
        $this->assertSame(TicketCategory::Support, $this->filters(['category' => TicketCategory::Support])->category);
        $this->assertNull($this->filters(['category' => 'nonsense'])->category);
        $this->assertNull($this->filters(['category' => ''])->category);
    }

    public function test_between_has_no_other_filter(): void
    {
        $f = ReportFilters::between(CarbonImmutable::parse('2026-12-01 15:00'), CarbonImmutable::parse('2026-12-03 02:00'));

        $this->assertSame(3, $f->days());
        $this->assertSame([null, null, null, null], [$f->teamId, $f->category, $f->priority, $f->sprintId]);
    }
}
