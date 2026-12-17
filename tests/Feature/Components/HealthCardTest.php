<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-health-card>: the one deadline-health card behind the tickets and tasks wrappers. */
#[Group('after-change')]
class HealthCardTest extends ComponentTestCase
{
    /** @return array<string, mixed> */
    private function health(array $override = []): array
    {
        return $override + ['on_time' => 6, 'soon' => 2, 'overdue' => 2, 'no_deadline' => 0, 'total' => 10, 'overdue_percent' => 20, 'level' => 'at_risk', 'long_stalled' => 0];
    }

    private function card(array $health, string $lang = 'ticket_insights.health'): string
    {
        return $this->render('<x-health-card :health="$h" :lang="$l" :soon-days="3" :risk-percent="20" :stalled-days="7" />', ['h' => $health, 'l' => $lang]);
    }

    public function test_it_prints_title_level_rows_and_rule(): void
    {
        $html = $this->card($this->health());

        $this->assertStringContainsString('data-health-level="at_risk"', $html);
        $this->assertStringContainsString('Ticket health', $html);
        $this->assertStringContainsString('At risk', $html);
        $this->assertStringContainsString('within 3 days', $html);
        $this->assertStringContainsString('At risk when 20% or more', $html);
        $this->assertSame(4, substr_count($html, 'data-health-row='));
    }

    public function test_bars_show_each_rows_share_of_the_total(): void
    {
        $html = $this->card($this->health());

        $this->assertStringContainsString('style="width: 60%"', $html);
        $this->assertSame(2, substr_count($html, 'style="width: 20%"'));
        $this->assertStringContainsString('style="width: 0%"', $html);
    }

    public function test_a_zero_total_does_not_divide_by_zero(): void
    {
        $html = $this->card($this->health(['on_time' => 0, 'soon' => 0, 'overdue' => 0, 'total' => 0, 'overdue_percent' => 0, 'level' => 'healthy']));

        $this->assertSame(4, substr_count($html, 'style="width: 0%"'));
        $this->assertStringContainsString('data-tone="success"', $html);
    }

    public function test_the_level_badge_uses_the_danger_or_success_tone(): void
    {
        $this->assertStringContainsString('data-tone="danger"', $this->card($this->health()));
        $this->assertStringContainsString('data-tone="success"', $this->card($this->health(['level' => 'healthy'])));
    }

    public function test_the_stalled_line_only_shows_when_something_is_stalled(): void
    {
        $this->assertStringNotContainsString('have been waiting', $this->card($this->health()));
        $this->assertStringContainsString('4 ticket(s) have been waiting for 7 days', $this->card($this->health(['long_stalled' => 4])));
    }

    public function test_the_lang_prefix_selects_the_texts(): void
    {
        $html = $this->card($this->health(), 'task_planning.health');

        $this->assertStringContainsString('Task health', $html);
        $this->assertStringNotContainsString('Ticket health', $html);
    }
}
