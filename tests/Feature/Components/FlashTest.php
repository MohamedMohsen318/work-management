<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-flash>: prints the success, status and error messages of the session, each dismissible. */
class FlashTest extends ComponentTestCase
{
    public function test_without_messages_it_prints_nothing(): void
    {
        $this->assertSame('', trim($this->render('<x-flash />')));
    }

    public function test_a_success_message_is_a_polite_status(): void
    {
        session()->put('success', 'Saved');

        $html = $this->render('<x-flash />');

        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('>Saved</span>', $html);
        $this->assertStringContainsString('bg-lime-soft', $html);
    }

    public function test_an_error_is_an_alert_with_red_colours(): void
    {
        session()->put('error', 'Failed');

        $html = $this->render('<x-flash />');

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('bg-red-50', $html);
    }

    public function test_all_three_kinds_can_show_together_in_a_fixed_order(): void
    {
        session()->put(['error' => 'E-MSG', 'success' => 'S-MSG', 'status' => 'T-MSG']);

        $html = $this->render('<x-flash />');

        $this->assertSame(3, substr_count($html, 'x-data="{ show: true }"'));
        $this->assertLessThan(strpos($html, 'T-MSG'), strpos($html, 'S-MSG'));
        $this->assertLessThan(strpos($html, 'E-MSG'), strpos($html, 'T-MSG'));
    }

    public function test_the_message_is_escaped(): void
    {
        session()->put('success', '<script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $this->render('<x-flash />'));
    }

    public function test_each_message_has_a_close_button(): void
    {
        session()->put('success', 'Saved');

        $this->assertStringContainsString('@click="show = false"', $this->render('<x-flash />'));
    }

    #[Group('after-change')]
    public function test_the_close_button_is_labelled_in_the_current_language(): void
    {
        session()->put('success', 'Saved');

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);

            $this->assertStringContainsString('aria-label="'.__('ui.common.close').'"', $this->render('<x-flash />'));
        }

        $this->assertStringNotContainsString('aria-label="Close"', $this->render('<x-flash />'));
    }
}
