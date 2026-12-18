<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Models\User;
use App\Services\Presentation\ComponentsGallery\Samples;
use PHPUnit\Framework\Attributes\Group;

/** <x-avatars>: overlapping initials circles with a "+N" overflow chip. */
class AvatarsTest extends ComponentTestCase
{
    public function test_it_prints_initials_and_the_full_name_as_title(): void
    {
        $html = $this->render('<x-avatars :users="$u" />', ['u' => [$this->person(1, 'Mona Ali')]]);

        $this->assertStringContainsString('>MA</span>', $html);
        $this->assertStringContainsString('title="Mona Ali"', $html);
    }

    public function test_the_first_three_people_keep_their_colours(): void
    {
        $html = $this->render('<x-avatars :users="$u" />', ['u' => Samples::users()->take(3)]);

        $this->assertStringContainsString('bg-lime-soft text-brand-900', $html);
        $this->assertStringContainsString('bg-indigo-100 text-indigo-800', $html);
        $this->assertStringContainsString('bg-amber-100 text-amber-800', $html);
    }

    public function test_only_max_people_are_shown_and_the_rest_is_counted(): void
    {
        $users = Samples::users();

        $default = $this->render('<x-avatars :users="$u" />', ['u' => $users]);
        $this->assertSame(3, substr_count($default, 'title="'));
        $this->assertStringContainsString('+3', $default);

        $five = $this->render('<x-avatars :users="$u" :max="5" />', ['u' => $users]);
        $this->assertSame(5, substr_count($five, 'title="'));
        $this->assertStringContainsString('+1', $five);

        $all = $this->render('<x-avatars :users="$u" :max="9" />', ['u' => $users]);
        $this->assertStringNotContainsString('+', strip_tags($all));
    }

    public function test_it_accepts_plain_arrays_collections_and_nothing(): void
    {
        $this->assertSame(1, substr_count($this->render('<x-avatars :users="$u" />', ['u' => [$this->person(2, 'Sara Nour')]]), 'title="'));
        $this->assertSame(0, substr_count($this->render('<x-avatars :users="[]" />'), 'title="'));
    }

    public function test_one_word_and_long_names_use_at_most_two_initials(): void
    {
        $html = $this->render('<x-avatars :users="$u" />', ['u' => [$this->person(1, 'Madonna'), $this->person(2, 'Anna Maria Louisa')]]);

        $this->assertStringContainsString('>M</span>', $html);
        $this->assertStringContainsString('>AM</span>', $html);
    }

    #[Group('after-change')]
    public function test_the_colour_follows_the_user_id_not_the_position(): void
    {
        $fifth = $this->person(5, 'Eman Eid');
        $alone = $this->render('<x-avatars :users="$u" />', ['u' => [$fifth]]);
        $last = $this->render('<x-avatars :users="$u" />', ['u' => [$this->person(1, 'A One'), $this->person(2, 'B Two'), $fifth]]);

        $this->assertStringContainsString('bg-pink-100 text-pink-800', $alone, 'id 5 is the fifth colour even when it is listed first');
        $this->assertStringContainsString('bg-pink-100 text-pink-800', $last);
        $this->assertStringNotContainsString('bg-lime-soft', $alone);
    }

    #[Group('after-change')]
    public function test_ids_wrap_around_the_palette_and_missing_ids_use_the_first_colour(): void
    {
        $this->assertStringContainsString('bg-lime-soft', $this->render('<x-avatars :users="$u" />', ['u' => [$this->person(6, 'Six Six')]]));
        $this->assertStringContainsString('bg-lime-soft', $this->render('<x-avatars :users="$u" />', ['u' => [new User(['name' => 'No Id'])]]));
    }
}
