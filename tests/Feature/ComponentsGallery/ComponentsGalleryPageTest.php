<?php

declare(strict_types=1);

namespace Tests\Feature\ComponentsGallery;

use App\Services\Presentation\ComponentsGallery\SectionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The admin-only gallery page: access, both languages, all sections, nothing unescaped. */
class ComponentsGalleryPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Until bootstrap/app.php loads routes/components.php, load it here with the same "web" group.
        if (! Route::has('components.index')) {
            Route::middleware('web')->group(base_path('routes/components.php'));
            app('router')->getRoutes()->refreshNameLookups();
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('components.index'))->assertRedirect(route('login'));
    }

    public function test_only_admins_can_open_the_gallery(): void
    {
        foreach ([null, 'projectManager', 'outsider'] as $state) {
            $this->actingAs($this->makeUser($state));
            $this->get(route('components.index'))->assertForbidden();
        }

        $this->actingAs($this->makeUser('admin'));
        $this->get(route('components.index'))->assertOk();
    }

    public function test_every_component_has_a_section_with_the_three_blocks_in_both_languages(): void
    {
        $admin = $this->makeUser('admin');

        foreach (['en' => 'ltr', 'ar' => 'rtl'] as $locale => $dir) {
            $admin->update(['locale' => $locale]);
            $this->actingAs($admin->fresh());

            $response = $this->get(route('components.index'))->assertOk()->assertSee('dir="'.$dir.'"', false);
            $html = $response->getContent();
            app()->setLocale($locale);

            foreach (SectionRegistry::keys() as $key) {
                $this->assertStringContainsString('id="c-'.$key.'"', $html, "[$locale] section $key");
                $this->assertStringContainsString('&lt;x-'.$key, $html, "[$locale] usage code of $key is shown escaped");
            }

            $this->assertSame(count(SectionRegistry::keys()), substr_count($html, '1. '.__('components_gallery.page.usage')), "[$locale] usage blocks");
            $this->assertSame(count(SectionRegistry::keys()), substr_count($html, '2. '.__('components_gallery.page.empty')), "[$locale] empty blocks");
            $this->assertSame(count(SectionRegistry::keys()), substr_count($html, '3. '.__('components_gallery.page.data')), "[$locale] data blocks");
            $this->assertStringNotContainsString('components_gallery.', $html, "[$locale] a translation key leaked");
        }
    }

    public function test_the_page_counts_all_twenty_four_components_including_the_subfolder_ones(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $this->get(route('components.index'))->assertOk()
            ->assertSee(__('components_gallery.page.count', ['count' => 24]))
            ->assertSee('id="c-tasks.health-card"', false)
            ->assertSee('id="c-tickets.countdown"', false)
            ->assertSee('id="c-avatar"', false)
            ->assertSee('id="c-empty-state.row"', false)
            ->assertSee('id="c-health-card"', false);
    }

    public function test_demo_wrappers_follow_the_direction_switch(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $this->get(route('components.index'))->assertOk()->assertSee(':dir="dir === ', false)->assertSee('dir="ltr"', false);
    }

    public function test_hostile_rich_text_is_sanitised_and_its_source_is_escaped(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $this->get(route('components.index'))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('href="javascript:', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_the_real_flash_message_survives_the_demos(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $response = $this->withSession(['success' => 'REAL-FLASH-MESSAGE'])->get(route('components.index'))->assertOk();

        $html = $response->getContent();
        $this->assertGreaterThanOrEqual(1, substr_count($html, 'REAL-FLASH-MESSAGE'), 'the real flash message disappeared from the page');
    }

    public function test_the_query_string_drives_the_filter_and_the_reopened_dialog(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $plain = $this->get(route('components.index'))->assertOk();
        $this->assertStringNotContainsString('show: true }" x-on:open-modal.window', $plain->getContent(), 'a dialog is open without ?modal=reopen');

        $this->get(route('components.index', ['modal' => 'reopen']))->assertOk()->assertSee('show: true }" x-on:open-modal.window', false);
        $this->get(route('components.index', ['demo_priority' => 'high']))->assertOk()->assertSee('<option value="high" selected>', false);
    }
}
