<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\Group;

/** <x-badge>: a coloured pill whose text and colour come from the value. */
class BadgeTest extends ComponentTestCase
{
    public function test_an_enum_prints_its_translated_label_with_its_colour(): void
    {
        $html = $this->render('<x-badge :value="$v" />', ['v' => TicketStatus::InProgress]);

        $this->assertStringContainsString('>In Progress</span>', $html);
        $this->assertContains('bg-blue-100', $this->classesOf($html));
        $this->assertContains('text-blue-700', $this->classesOf($html));
    }

    public function test_every_case_of_every_enum_renders_a_label(): void
    {
        foreach ([TicketStatus::class, Priority::class, TaskStatus::class, SprintStatus::class, UserRole::class, ResolutionResult::class] as $enum) {
            foreach ($enum::cases() as $case) {
                $html = $this->render('<x-badge :value="$v" />', ['v' => $case]);

                $this->assertStringContainsString('>'.e($case->label()).'</span>', $html, $enum.'::'.$case->name);
            }
        }
    }

    public function test_known_values_keep_their_colours(): void
    {
        $expected = [
            'blocked' => 'bg-red-100 text-red-700',
            'high' => 'bg-red-100 text-red-600',
            'critical' => 'bg-red-200 text-red-800',
            'resolved' => 'bg-green-100 text-green-700',
            'on_hold' => 'bg-amber-100 text-amber-700',
            'waiting_for_customer_response' => 'bg-purple-100 text-purple-700',
            'planned' => 'bg-sky-100 text-sky-700',
            'fixed' => 'bg-lime-soft text-brand-900',
            'cancelled' => 'bg-gray-200 text-gray-600',
        ];

        foreach ($expected as $value => $classes) {
            $html = $this->render('<x-badge :value="$v" />', ['v' => $value]);

            foreach (explode(' ', $classes) as $class) {
                $this->assertContains($class, $this->classesOf($html), "$value should have $class");
            }
        }
    }

    public function test_the_icon_prop_adds_an_arrow_for_priorities_only(): void
    {
        $this->assertStringContainsString('<b>⇈</b>', $this->render('<x-badge :value="$v" :icon="true" />', ['v' => Priority::Critical]));
        $this->assertStringContainsString('<b>=</b>', $this->render('<x-badge :value="$v" :icon="true" />', ['v' => Priority::Medium]));
        $this->assertStringContainsString('<b>↓</b>', $this->render('<x-badge :value="$v" :icon="true" />', ['v' => Priority::Low]));
        $this->assertStringNotContainsString('<b>', $this->render('<x-badge :value="$v" />', ['v' => Priority::Critical]));
        $this->assertStringNotContainsString('<b>', $this->render('<x-badge :value="$v" :icon="true" />', ['v' => TicketStatus::Open]));
    }

    public function test_extra_classes_are_merged_not_replaced(): void
    {
        $html = $this->render('<x-badge value="open" class="ring-1 ring-brand-900" />');

        $this->assertContains('ring-1', $this->classesOf($html));
        $this->assertContains('rounded-full', $this->classesOf($html));
    }

    public function test_an_unknown_value_is_neutral(): void
    {
        $html = $this->render('<x-badge value="something_new" />');

        $this->assertContains('bg-gray-100', $this->classesOf($html));
        $this->assertContains('text-gray-700', $this->classesOf($html));
    }

    public function test_an_empty_value_renders_an_empty_pill_without_failing(): void
    {
        $html = $this->render('<x-badge value="" />');

        $this->assertStringContainsString('</span>', $html);
        $this->assertContains('bg-gray-100', $this->classesOf($html));
    }

    #[Group('after-change')]
    public function test_an_unknown_value_gets_a_humanised_label_and_the_neutral_tone(): void
    {
        $html = $this->render('<x-badge value="custom_key" />');

        $this->assertStringContainsString('>Custom Key</span>', $html);
        $this->assertStringContainsString('data-tone="neutral"', $html);
    }

    #[Group('after-change')]
    public function test_a_tone_and_a_label_can_be_forced(): void
    {
        $html = $this->render('<x-badge value="whatever" tone="danger" label="Late" />');

        $this->assertStringContainsString('>Late</span>', $html);
        $this->assertStringContainsString('data-tone="danger"', $html);
        $this->assertContains('bg-red-100', $this->classesOf($html));
    }

    #[Group('after-change')]
    public function test_an_unknown_tone_falls_back_to_neutral(): void
    {
        $this->assertStringContainsString('data-tone="neutral"', $this->render('<x-badge value="open" tone="rainbow" />'));
    }
}
