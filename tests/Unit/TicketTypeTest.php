<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TicketType;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class TicketTypeTest extends TestCase
{
    public function test_a_ticket_that_needs_tech_is_technical_and_every_other_one_is_operations(): void
    {
        $this->assertSame(TicketType::Technical, TicketType::fromNeedsTech(true));
        $this->assertSame(TicketType::Operations, TicketType::fromNeedsTech(false));
    }

    public function test_the_type_maps_back_to_the_needs_tech_flag(): void
    {
        $this->assertTrue(TicketType::Technical->needsTech());
        $this->assertFalse(TicketType::Operations->needsTech());
    }

    public function test_the_values_are_the_query_string_words(): void
    {
        $this->assertSame(['technical', 'operations'], TicketType::values());
        $this->assertSame(TicketType::Technical, TicketType::from('technical'));
        $this->assertNull(TicketType::tryFrom('hack'));
    }

    public function test_every_case_has_a_real_label_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            App::setLocale($locale);

            foreach (TicketType::cases() as $case) {
                $this->assertNotSame('ticket_list.type.'.$case->value, $case->label(), "$locale/{$case->value} is not translated");
                $this->assertNotSame('', $case->label());
            }
        }
    }

    public function test_the_translation_files_have_the_same_keys(): void
    {
        $en = require lang_path('en/ticket_list.php');
        $ar = require lang_path('ar/ticket_list.php');

        $this->assertSame(array_keys($en), array_keys($ar));
        $this->assertSame(array_keys($en['tabs']), array_keys($ar['tabs']));
        $this->assertSame(array_keys($en['type']), array_keys($ar['type']));
    }
}
