<?php

declare(strict_types=1);

namespace Tests\Feature\ComponentsGallery;

use App\Services\Operations\Work\TaskInsightService;
use App\Services\Tech\Tickets\TicketInsightService;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\Gallery;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;
use App\Services\Presentation\ComponentsGallery\Section;
use App\Services\Presentation\ComponentsGallery\SectionDefinition;
use App\Services\Presentation\ComponentsGallery\SectionRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Rules of the feature: coverage of every component, texts only in lang, no unescaped output, no comments, no queries. */
class ComponentsGalleryConventionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function galleryFiles(): array
    {
        return array_merge(
            glob(resource_path('views/components-gallery/*.blade.php')) ?: [],
            glob(app_path('Support/ComponentsGallery/*.php')) ?: [],
            glob(app_path('Support/ComponentsGallery/Sections/*.php')) ?: [],
            [app_path('Http/Controllers/ComponentsGalleryController.php'), base_path('routes/components.php')],
        );
    }

    private function context(): GalleryContext
    {
        return GalleryContext::fromRequest(Request::create('/components'));
    }

    /** @return list<string> */
    private function flatKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            if (is_array($value) && ! array_is_list($value)) {
                $keys = array_merge($keys, $this->flatKeys($value, $prefix.$key.'.'));
            } else {
                $keys[] = $prefix.$key;
            }
        }

        return $keys;
    }

    /** @return list<string> the dotted relative path of every component file, subfolders included */
    private function componentKeysOnDisk(): array
    {
        $root = resource_path('views/components');
        $keys = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getPathname(), '.blade.php')) {
                $relative = substr($file->getPathname(), strlen($root) + 1, -strlen('.blade.php'));
                $keys[] = str_replace(DIRECTORY_SEPARATOR, '.', $relative);
            }
        }

        sort($keys);

        return $keys;
    }

    /** @return array<string, Demo> every rendered demo of one component, by id */
    private function renderedDemos(string $key): array
    {
        $section = Gallery::sections($this->context());
        $found = array_values(array_filter($section, fn (Section $s): bool => $s->key === $key));
        $this->assertCount(1, $found, $key);

        $demos = [];

        foreach ($found[0]->demos() as $demo) {
            $demos[$demo->id] = $demo;
        }

        return $demos;
    }

    public function test_the_registry_covers_exactly_the_component_files_including_the_subfolders(): void
    {
        $keys = SectionRegistry::keys();
        sort($keys);

        $this->assertSame($this->componentKeysOnDisk(), $keys, 'A component was added or removed: update App\Services\Presentation\ComponentsGallery\SectionRegistry.');
        $this->assertCount(24, $keys);
        $this->assertContains('tasks.backlog-card', $keys);
        $this->assertContains('tasks.health-card', $keys);
        $this->assertContains('tickets.countdown', $keys);
        $this->assertContains('tickets.health-card', $keys);
        $this->assertContains('tickets.open-card', $keys);
    }

    public function test_the_registry_has_no_duplicate_keys_and_every_key_resolves(): void
    {
        $keys = SectionRegistry::keys();

        $this->assertSame($keys, array_values(array_unique($keys)));
        $this->assertSame(array_keys(SectionRegistry::classes()), $keys);

        foreach ($keys as $key) {
            $section = SectionRegistry::section($key, $this->context());

            $this->assertSame($key, $section->key);
            $this->assertNotSame('', $section->usage);
            $this->assertNotSame([], $section->data, $key);
        }
    }

    public function test_every_section_class_implements_the_interface_and_reports_the_key_it_is_registered_under(): void
    {
        foreach (SectionRegistry::classes() as $key => $class) {
            $this->assertTrue(is_subclass_of($class, SectionDefinition::class), "$class must implement SectionDefinition");
            $this->assertSame($key, (new $class)->key(), "$class is registered under a different key than it reports");
        }
    }

    public function test_every_class_in_the_sections_folder_is_registered(): void
    {
        $onDisk = array_map(
            fn (string $file): string => 'App\\Services\\Presentation\\ComponentsGallery\\Sections\\'.basename($file, '.php'),
            glob(app_path('Services/Presentation/ComponentsGallery/Sections/*.php')) ?: [],
        );
        $registered = array_values(SectionRegistry::classes());
        sort($onDisk);
        sort($registered);

        $this->assertSame($registered, $onDisk, 'A section class is not registered (or a registered class has no file).');
    }

    public function test_an_unknown_key_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SectionRegistry::section('not-a-component', $this->context());
    }

    public function test_the_old_catalog_is_gone_and_nothing_refers_to_it(): void
    {
        $this->assertFileDoesNotExist(app_path('Support/ComponentsGallery/Catalog.php'));

        foreach ([app_path(), resource_path(), base_path('routes'), base_path('tests')] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || $file->getPathname() === __FILE__) {
                    continue;
                }

                $this->assertStringNotContainsString('ComponentsGallery\\Catalog', File::get($file->getPathname()), $file->getPathname());
            }
        }
    }

    public function test_the_payload_objects_are_final_and_readonly(): void
    {
        foreach ([Demo::class, Section::class, GalleryContext::class] as $class) {
            $reflection = new \ReflectionClass($class);

            $this->assertTrue($reflection->isFinal(), "$class must be final");
            $this->assertTrue($reflection->isReadOnly(), "$class must be readonly");
        }
    }

    public function test_the_context_is_read_once_from_the_request(): void
    {
        $context = GalleryContext::fromRequest(Request::create('/components', 'GET', ['demo_priority' => 'high', 'demo_status' => '', 'modal' => 'reopen']));

        $this->assertSame('high', $context->priority);
        $this->assertNull($context->status);
        $this->assertTrue($context->reopen);
        $this->assertStringEndsWith('#c-filter-select', $context->action);
        $this->assertStringEndsWith('?modal=reopen#c-modal', $context->reopenUrl);
        $this->assertFalse($this->context()->reopen);
    }

    public function test_the_page_data_is_objects_never_string_keyed_arrays(): void
    {
        $sections = Gallery::sections($this->context());

        $this->assertContainsOnlyInstancesOf(Section::class, $sections);

        foreach ($sections as $section) {
            $this->assertContainsOnlyInstancesOf(Demo::class, $section->demos());
            $this->assertNotNull($section->empty->html);
        }
    }

    public function test_render_returns_a_new_demo_and_leaves_the_original_without_html(): void
    {
        $original = SectionRegistry::section('badge', $this->context())->empty;
        $rendered = Gallery::render($original);

        $this->assertNull($original->html);
        $this->assertNotSame($original, $rendered);
        $this->assertNotNull($rendered->html);
        $this->assertSame($original->id, $rendered->id);
        $this->assertSame($original->code, $rendered->code);
        $this->assertStringContainsString('<span', (string) $rendered->html);
    }

    public function test_english_and_arabic_have_the_same_keys_and_no_empty_text(): void
    {
        $en = require base_path('lang/en/components_gallery.php');
        $ar = require base_path('lang/ar/components_gallery.php');

        $this->assertSame($this->flatKeys($en), $this->flatKeys($ar));

        foreach ([$en, $ar] as $lines) {
            array_walk_recursive($lines, fn ($text, $key) => $this->assertNotSame('', trim((string) $text), "empty text: $key"));
        }
    }

    public function test_sample_texts_are_safe_inside_code_snippets(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $sample = (require base_path("lang/$locale/components_gallery.php"))['sample'];

            foreach ($sample as $key => $text) {
                $this->assertSame(0, preg_match('/[<>"\'&@{}]/u', $text), "[$locale] sample.$key has a character that breaks a snippet");
            }
        }
    }

    public function test_every_lang_key_used_in_the_code_exists_in_both_languages(): void
    {
        $lines = [];

        foreach (['en', 'ar'] as $locale) {
            $lines[$locale] = $this->flatKeys(require base_path("lang/$locale/components_gallery.php"));
        }

        foreach ($this->galleryFiles() as $file) {
            preg_match_all("/__\('components_gallery\.([a-z0-9_.\-]+)'/", File::get($file), $found);

            foreach ($found[1] as $key) {
                if (str_ends_with($key, '.') || str_ends_with($key, '_')) {
                    continue;
                }

                foreach (['en', 'ar'] as $locale) {
                    $this->assertContains($key, $lines[$locale], basename($file)." uses components_gallery.$key which is missing in $locale");
                }
            }
        }
    }

    public function test_every_section_and_demo_has_its_texts_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $lines = $this->flatKeys(require base_path("lang/$locale/components_gallery.php"));

            foreach (SectionRegistry::keys() as $key) {
                foreach (['title', 'summary', 'props'] as $part) {
                    $this->assertContains("sections.$key.$part", $lines, "[$locale] sections.$key.$part");
                }

                $section = SectionRegistry::section($key, $this->context());

                foreach ($section->demos() as $demo) {
                    $this->assertContains('demos.'.$demo->id, $lines, "[$locale] demos.{$demo->id}");
                }
            }
        }
    }

    public function test_the_feature_never_uses_unescaped_output_or_the_sanitiser_directly(): void
    {
        foreach ($this->galleryFiles() as $file) {
            $code = File::get($file);

            $this->assertStringNotContainsString('{!!', $code, basename($file));
            $this->assertStringNotContainsString('RichText::render(', $code, basename($file));
        }
    }

    public function test_the_gallery_views_contain_no_comments_at_all(): void
    {
        foreach (glob(resource_path('views/components-gallery/*.blade.php')) ?: [] as $file) {
            $code = File::get($file);

            $this->assertStringNotContainsString('{{--', $code, basename($file));
            $this->assertStringNotContainsString('<!--', $code, basename($file));
            $this->assertSame(0, preg_match('#/\*|(?<!:)//#', $code), basename($file).' has a script or style comment');
        }
    }

    public function test_every_snippet_compiles_to_valid_php(): void
    {
        $expected = 0;

        foreach (SectionRegistry::keys() as $key) {
            $expected += 2 + count(SectionRegistry::section($key, $this->context())->data); // the usage sample, the empty state, every data demo
        }

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);

            $codes = [];

            foreach (SectionRegistry::keys() as $key) {
                $section = SectionRegistry::section($key, $this->context());
                $codes = [...$codes, $section->usage, ...array_map(fn (Demo $demo): string => $demo->code, $section->demos())];
            }

            $this->assertCount($expected, $codes, "[$locale] a snippet is missing from the list that gets compiled");

            foreach ($codes as $i => $code) {
                $compiled = Blade::compileString($code);

                $this->assertNotSame('', trim($compiled), "[$locale] snippet #$i compiled to nothing");
                $this->assertStringNotContainsString('<x-', $compiled, "[$locale] snippet #$i left a component tag uncompiled:\n$code");
                $this->assertDoesNotMatchRegularExpression('/@(?:if|elseif|else|endif|foreach|endforeach|forelse|empty|endforelse|php|endphp|include)\b/', $compiled, "[$locale] snippet #$i left a directive uncompiled:\n$code");

                if (str_contains($code, '<x-') || str_contains($code, '@include')) {
                    $this->assertStringContainsString('<?php', $compiled, "[$locale] snippet #$i has a component tag or include but no compiled PHP:\n$code");
                }

                try {
                    $tokens = token_get_all($compiled, TOKEN_PARSE);
                } catch (\ParseError $e) {
                    $this->fail("[$locale] snippet #$i does not compile: ".$e->getMessage()."\n".$code);
                }

                $this->assertNotEmpty($tokens, "[$locale] snippet #$i produced no PHP tokens");
            }
        }
    }

    public function test_all_sections_render_in_both_languages_without_touching_the_database(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $sections = Gallery::sections($this->context());

            $this->assertSame(SectionRegistry::keys(), array_map(fn (Section $s): string => $s->key, $sections));
            $this->assertCount(24, $sections);

            foreach ($sections as $section) {
                $this->assertStringContainsString('<x-'.$section->key, $section->usage);
                $this->assertNotSame([], $section->props);
                $this->assertGreaterThanOrEqual(2, count($section->data), $section->key);

                $everything = [$section->title, $section->summary, $section->usage, ...$section->props];

                foreach ($section->demos() as $demo) {
                    $everything = [...$everything, $demo->title, (string) $demo->note, $demo->code, (string) $demo->html];
                }

                foreach ($everything as $text) {
                    $this->assertStringNotContainsString('components_gallery.', $text, "[$locale] {$section->key} leaks a key");
                    $this->assertStringNotContainsString('{t:', $text, "[$locale] {$section->key} has an unreplaced token");
                }

                foreach ($section->data as $demo) {
                    $this->assertNotSame('', trim((string) $demo->html), "[$locale] {$demo->id} rendered nothing");
                }
            }
        }

        $this->assertSame([], DB::getQueryLog(), 'The gallery must run on in-memory samples only, the five subfolder sections included.');
    }

    public function test_samples_are_unsaved_models_with_usable_data(): void
    {
        $this->assertCount(6, Samples::users());
        $this->assertSame('MA', Samples::users()[0]->initials);
        $this->assertCount(4, Samples::edgeUsers());
        $this->assertCount(6, Samples::logs());
        $this->assertFalse(Samples::users()[0]->exists);
        $this->assertSame(array_keys(Samples::userOptions()), range(1, 6));
    }

    public function test_the_card_samples_have_exactly_the_keys_the_services_return(): void
    {
        $stats = ['critical', 'drafts', 'overdue', 'total', 'unassigned'];
        $health = ['level', 'long_stalled', 'no_deadline', 'on_time', 'overdue', 'overdue_percent', 'soon', 'total'];

        foreach ([Samples::counterStats(), Samples::emptyCounterStats(), Samples::largeCounterStats()] as $sample) {
            $keys = array_keys($sample);
            sort($keys);
            $this->assertSame($stats, $keys);
        }

        foreach ([Samples::healthyHealth(), Samples::atRiskHealth(), Samples::emptyHealth()] as $sample) {
            $keys = array_keys($sample);
            sort($keys);
            $this->assertSame($health, $keys);
            $this->assertSame($sample['on_time'] + $sample['soon'] + $sample['overdue'] + $sample['no_deadline'], $sample['total']);
        }

        $this->assertSame('healthy', Samples::healthyHealth()['level']);
        $this->assertSame('at_risk', Samples::atRiskHealth()['level']);
        $this->assertSame(['soonDays' => 3, 'riskPercent' => 20, 'stalledDays' => 7], Samples::thresholds('tasks'));
        $this->assertSame(['soonDays' => 3, 'riskPercent' => 20, 'stalledDays' => 7], Samples::thresholds('tickets'));
        $this->assertSame(TaskInsightService::SOON_DAYS, Samples::thresholds('tasks')['soonDays']);
        $this->assertSame(TicketInsightService::AT_RISK_OVERDUE_PERCENT, Samples::thresholds('tickets')['riskPercent']);
    }

    public function test_the_countdown_samples_are_unsaved_and_cover_every_case(): void
    {
        $tickets = Samples::countdownTickets();

        $this->assertSame(['overdue', 'soon', 'on_time', 'date_only', 'resolved', 'draft'], array_keys($tickets));

        foreach ($tickets as $ticket) {
            $this->assertFalse($ticket->exists);
            $this->assertNotNull($ticket->due_date);
        }

        $this->assertSame('00:00:00', $tickets['date_only']->due_date->format('H:i:s'));
        $this->assertTrue($tickets['resolved']->status->isClosed());
        $this->assertTrue($tickets['draft']->status->isDraft());
    }

    public function test_the_five_subfolder_sections_print_their_sample_numbers_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);

            foreach (['tasks.backlog-card' => 'task_planning.backlog_card', 'tickets.open-card' => 'ticket_insights.open_card'] as $key => $lang) {
                $demos = $this->renderedDemos($key);
                $counts = (string) $demos[$key.'.counts']->html;
                $hint = __($lang.'.hint', ['drafts' => 4, 'critical' => 3, 'unassigned' => 5, 'overdue' => 2]);

                $this->assertStringContainsString('>18<', preg_replace('/\s+/', '', $counts), "[$locale] $key total");
                $this->assertStringContainsString(e($hint), $counts, "[$locale] $key hint");
                $this->assertStringContainsString(e(__($lang.'.title')), $counts, "[$locale] $key title");
                $this->assertStringContainsString('>1280<', (string) $demos[$key.'.large_numbers']->html, "[$locale] $key large");
                $this->assertStringContainsString('>0<', preg_replace('/\s+/', '', (string) $demos[$key.'.empty']->html), "[$locale] $key empty");
            }

            foreach (['tasks.health-card' => 'task_planning.health', 'tickets.health-card' => 'ticket_insights.health'] as $key => $lang) {
                $demos = $this->renderedDemos($key);
                $healthy = (string) $demos[$key.'.healthy']->html;
                $atRisk = (string) $demos[$key.'.at_risk']->html;

                $this->assertStringContainsString('data-health-level="healthy"', $healthy, "[$locale] $key");
                $this->assertStringContainsString(e(__($lang.'.level.healthy')), $healthy);
                $this->assertStringContainsString(e(__($lang.'.rule', ['percent' => 20, 'now' => 6])), $healthy, "[$locale] $key rule");
                $this->assertStringNotContainsString(e(__($lang.'.stalled', ['count' => 0, 'days' => 7])), $healthy);

                $this->assertStringContainsString('data-health-level="at_risk"', $atRisk, "[$locale] $key");
                $this->assertStringContainsString(e(__($lang.'.level.at_risk')), $atRisk);
                $this->assertStringContainsString(e(__($lang.'.rule', ['percent' => 20, 'now' => 36])), $atRisk, "[$locale] $key rule");
                $this->assertStringContainsString(e(__($lang.'.stalled', ['count' => 2, 'days' => 7])), $atRisk, "[$locale] $key stalled");
                $this->assertStringContainsString(e(__($lang.'.soon_hint', ['days' => 3])), $atRisk, "[$locale] $key soon hint");

                $this->assertStringContainsString('data-health-level="healthy"', (string) $demos[$key.'.empty']->html);
            }
        }
    }

    public function test_the_countdown_prints_a_state_for_overdue_soon_and_on_time_and_nothing_for_resolved_and_draft(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 15:30:00'));

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $demos = $this->renderedDemos('tickets.countdown');
            $states = (string) $demos['tickets.countdown.states']->html;

            $this->assertSame(3, substr_count($states, 'data-countdown'), "[$locale]");
            $this->assertStringContainsString('data-state="overdue"', $states);
            $this->assertStringContainsString('data-state="soon"', $states);
            $this->assertStringContainsString('data-state="on_time"', $states);
            $this->assertStringContainsString('data-date-only="0"', $states);

            $dateOnly = (string) $demos['tickets.countdown.date_only']->html;
            $this->assertSame(1, substr_count($dateOnly, 'data-countdown'));
            $this->assertStringContainsString('data-date-only="1"', $dateOnly);

            $closed = (string) $demos['tickets.countdown.closed_and_draft']->html;
            $this->assertStringNotContainsString('data-countdown', $closed, "[$locale] resolved and draft must print nothing");
            $this->assertStringContainsString(__('components_gallery.sample.cd_resolved'), $closed);
            $this->assertStringContainsString(__('components_gallery.sample.cd_draft'), $closed);

            $this->assertSame('', trim((string) $demos['tickets.countdown.nothing']->html), "[$locale]");
        }
    }

    public function test_a_demo_that_fakes_the_session_puts_the_real_one_back(): void
    {
        session()->put('success', 'REAL');
        session()->put('keep', 'ME');

        $flash = SectionRegistry::section('flash', $this->context())->data[0];
        $html = (string) Gallery::render($flash)->html;

        $this->assertStringContainsString(__('components_gallery.sample.flash_saved'), $html);
        $this->assertStringNotContainsString('REAL', $html);
        $this->assertSame('REAL', session('success'));
        $this->assertSame('ME', session('keep'));
    }
}
