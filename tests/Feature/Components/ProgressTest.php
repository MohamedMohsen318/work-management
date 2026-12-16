<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

/** <x-progress>: a bar with an optional percentage next to it. */
class ProgressTest extends ComponentTestCase
{
    public function test_the_bar_and_the_label_show_the_value(): void
    {
        $html = $this->render('<x-progress :value="35" />');

        $this->assertStringContainsString('style="width: 35%"', $html);
        $this->assertStringContainsString('>35%</span>', $html);
    }

    public function test_nothing_given_means_zero(): void
    {
        $html = $this->render('<x-progress />');

        $this->assertStringContainsString('style="width: 0%"', $html);
        $this->assertStringContainsString('>0%</span>', $html);
    }

    public function test_a_full_bar_is_one_hundred(): void
    {
        $this->assertStringContainsString('style="width: 100%"', $this->render('<x-progress :value="100" />'));
    }

    public function test_the_bar_never_leaves_its_track(): void
    {
        $this->assertStringContainsString('style="width: 100%"', $this->render('<x-progress :value="150" />'));
        $this->assertStringContainsString('style="width: 0%"', $this->render('<x-progress :value="-10" />'));
    }

    public function test_the_label_can_be_hidden(): void
    {
        $this->assertStringNotContainsString('tabular-nums', $this->render('<x-progress :value="60" :label="false" />'));
    }

    public function test_width_and_colour_are_configurable(): void
    {
        $html = $this->render('<x-progress :value="55" w="w-48" tone="bg-amber-500" />');

        $this->assertStringContainsString('w-48', $html);
        $this->assertStringContainsString('bg-amber-500', $html);
        $this->assertStringNotContainsString('w-24', $html);
    }

    public function test_a_fraction_is_kept(): void
    {
        $this->assertStringContainsString('>33.3%</span>', $this->render('<x-progress :value="33.3" />'));
    }
}
