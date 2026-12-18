<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Services\Reports\Percent;
use PHPUnit\Framework\Attributes\Group;

/** <x-stat-card>: a number with a label, an optional change chip, a hint and a slot. */
class StatCardTest extends ComponentTestCase
{
    public function test_it_prints_label_value_icon_and_hint(): void
    {
        $html = $this->render('<x-stat-card label="Open" :value="18" icon="ticket" hint="Last 7 days" />');

        $this->assertStringContainsString('>Open</div>', $html);
        $this->assertStringContainsString('>18</span>', $html);
        $this->assertStringContainsString('data-lucide="ticket"', $html);
        $this->assertStringContainsString('Last 7 days', $html);
    }

    public function test_the_tone_picks_the_background(): void
    {
        $this->assertStringContainsString('bg-white', $this->render('<x-stat-card label="L" :value="1" />'));
        $this->assertStringContainsString('bg-red-50', $this->render('<x-stat-card label="L" :value="1" tone="danger" />'));
        $this->assertStringContainsString('bg-amber-50', $this->render('<x-stat-card label="L" :value="1" tone="warn" />'));
        $this->assertStringContainsString('bg-brand-50', $this->render('<x-stat-card label="L" :value="1" tone="good" />'));
        $this->assertStringContainsString('bg-white', $this->render('<x-stat-card label="L" :value="1" tone="nonsense" />'));
    }

    public function test_the_size_class_applies_to_the_number(): void
    {
        $this->assertStringContainsString('text-2xl font-bold', $this->render('<x-stat-card label="L" :value="1" size="text-2xl" />'));
    }

    public function test_the_slot_prints_below_the_hint(): void
    {
        $this->assertStringContainsString('<em>extra</em>', $this->render('<x-stat-card label="L" :value="1"><em>extra</em></x-stat-card>'));
    }

    public function test_a_rise_is_good_and_a_fall_is_bad_by_default(): void
    {
        $up = $this->render('<x-stat-card label="L" :value="1" delta="+6.8%" />');
        $down = $this->render('<x-stat-card label="L" :value="1" delta="-12%" />');

        $this->assertStringContainsString('▲ +6.8%', $up);
        $this->assertStringContainsString('bg-lime-soft', $up);
        $this->assertStringContainsString('▼ -12%', $down);
        $this->assertStringContainsString('bg-red-100', $down);
    }

    public function test_lower_is_better_flips_the_colours_not_the_arrows(): void
    {
        $up = $this->render('<x-stat-card label="L" :value="1" delta="+5%" :lower-is-better="true" />');
        $down = $this->render('<x-stat-card label="L" :value="1" delta="−5%" :lower-is-better="true" />');

        $this->assertStringContainsString('▲', $up);
        $this->assertStringContainsString('bg-red-100', $up);
        $this->assertStringContainsString('▼', $down);
        $this->assertStringContainsString('bg-lime-soft', $down);
    }

    public function test_the_percent_helper_output_works_as_a_delta(): void
    {
        $this->assertStringContainsString('▲ '.Percent::change(42, 36), $this->render('<x-stat-card label="L" :value="42" :delta="$d" />', ['d' => Percent::change(42, 36)]));
    }

    public function test_no_delta_means_no_chip(): void
    {
        $this->assertStringNotContainsString('▲', $this->render('<x-stat-card label="L" :value="1" />'));
        $this->assertStringNotContainsString('▼', $this->render('<x-stat-card label="L" :value="1" :delta="null" />'));
    }

    #[Group('after-change')]
    public function test_a_numeric_delta_gets_a_sign_and_a_label(): void
    {
        $up = $this->render('<x-stat-card label="L" :value="1" :delta="4.5" delta-label="vs last week" />');
        $down = $this->render('<x-stat-card label="L" :value="1" :delta="-3" />');

        $this->assertStringContainsString('▲ +4.5 vs last week', $up);
        $this->assertStringContainsString('▼ -3', $down);
    }

    #[Group('after-change')]
    public function test_a_zero_delta_is_neutral_in_both_forms(): void
    {
        foreach (['<x-stat-card label="L" :value="1" :delta="0" />', '<x-stat-card label="L" :value="1" delta="0" />', '<x-stat-card label="L" :value="1" delta="+0%" />', '<x-stat-card label="L" :value="1" :delta="0.0" :lower-is-better="true" />'] as $blade) {
            $html = $this->render($blade);

            $this->assertStringNotContainsString('▲', $html, $blade);
            $this->assertStringNotContainsString('▼', $html, $blade);
            $this->assertStringContainsString('data-delta="flat"', $html, $blade);
            $this->assertStringContainsString('bg-gray-100 text-gray-600', $html, $blade);
            $this->assertStringNotContainsString('bg-red-100', $html, $blade);
        }
    }

    #[Group('after-change')]
    public function test_a_card_can_be_a_link(): void
    {
        $html = $this->render('<x-stat-card label="Backlog" :value="3" href="/backlog" />');

        $this->assertStringContainsString('<a href="/backlog" class="block hover:opacity-90" aria-label="Backlog">', $html);
        $this->assertStringNotContainsString('<a ', $this->render('<x-stat-card label="Backlog" :value="3" />'));
    }
}
