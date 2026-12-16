<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

/** <x-page-header>: title, optional subtitle, badge and meta slots and an actions area. */
class PageHeaderTest extends ComponentTestCase
{
    public function test_the_title_is_the_page_heading(): void
    {
        $html = $this->render('<x-page-header title="Tickets" />');

        $this->assertMatchesRegularExpression('/<h1[^>]*>\s*Tickets/', $html);
    }

    public function test_the_subtitle_is_optional(): void
    {
        $this->assertStringContainsString('Everything open', $this->render('<x-page-header title="T" subtitle="Everything open" />'));
        $this->assertStringNotContainsString('text-sm text-gray-500 mt-1', $this->render('<x-page-header title="T" />'));
    }

    public function test_the_default_slot_holds_the_actions(): void
    {
        $html = $this->render('<x-page-header title="T"><a href="/new" class="btn-primary">New</a></x-page-header>');

        $this->assertStringContainsString('<div class="flex flex-wrap gap-2"><a href="/new" class="btn-primary">New</a></div>', $html);
    }

    public function test_the_badge_slot_sits_inside_the_heading_and_meta_below_it(): void
    {
        $html = $this->render('<x-page-header title="T"><x-slot:badge><b>BADGE</b></x-slot:badge><x-slot:meta><p>META</p></x-slot:meta></x-page-header>');

        $this->assertStringContainsString('<b>BADGE</b>', $html);
        $this->assertLessThan(strpos($html, '</h1>'), strpos($html, 'BADGE'));
        $this->assertGreaterThan(strpos($html, '</h1>'), strpos($html, 'META'));
    }

    public function test_the_title_is_escaped(): void
    {
        $this->assertStringNotContainsString('<u>', $this->render('<x-page-header :title="$t" />', ['t' => '<u>x</u>']));
    }
}
