<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Enums\TicketActivityAction;
use App\Services\Activity\Timeline;
use App\Services\Presentation\ComponentsGallery\Samples;
use PHPUnit\Framework\Attributes\Group;

class ActivityFeedTest extends ComponentTestCase
{
    public function test_every_row_has_a_sentence_an_icon_and_a_date(): void
    {
        $html = $this->render('<x-activity-feed :activities="$logs" />', ['logs' => Samples::logs(app(Timeline::class))]);

        $this->assertSame(6, substr_count($html, '<li class="flex gap-3 items-start">'));
        $this->assertSame(6, substr_count($html, 'data-lucide='));
        $this->assertStringContainsString('Mona Adel created this item', $html);
        $this->assertStringContainsString('changed the status from Open to In Progress', $html);
        $this->assertStringContainsString('Dec 8, 2026 · 09:30', $html);
    }

    public function test_rows_keep_the_order_they_were_given(): void
    {
        $html = $this->render('<x-activity-feed :activities="$logs" />', ['logs' => Samples::logs(app(Timeline::class))]);

        $this->assertLessThan(strpos($html, 'created this item'), strpos($html, 'resolved the ticket'), 'newest first, as the sample is ordered');
    }

    public function test_a_row_without_a_person_is_attributed_to_the_system(): void
    {
        $this->assertStringContainsString('System resolved the ticket', $this->render('<x-activity-feed :activities="$logs" />', ['logs' => Samples::logs(app(Timeline::class))]));
    }

    public function test_the_dates_follow_the_language(): void
    {
        app()->setLocale('ar');

        $html = $this->render('<x-activity-feed :activities="$logs" />', ['logs' => Samples::oneLog(app(Timeline::class))]);

        $this->assertStringNotContainsString('Dec', $html);
    }

    public function test_texts_are_escaped(): void
    {
        $log = Samples::oneLog(app(Timeline::class))->first();
        $log->meta = ['excerpt' => '<script>alert(1)</script>'];
        $log->event = TicketActivityAction::CommentAdded;

        $this->assertStringNotContainsString('<script>', $this->render('<x-activity-feed :activities="$logs" />', ['logs' => [$log]]));
    }

    public function test_nothing_to_show_prints_the_empty_text(): void
    {
        $html = $this->render('<x-activity-feed :activities="[]" />');

        $this->assertStringContainsString(__('ui.common.no_results'), $html);
        $this->assertStringContainsString('<ol', $html);
    }

    #[Group('after-change')]
    public function test_the_empty_state_sits_inside_a_list_item(): void
    {
        $html = $this->render('<x-activity-feed :activities="[]" />');

        $this->assertMatchesRegularExpression('/<ol[^>]*>\s*<li>\s*<div [^>]*data-empty-state="block"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<ol[^>]*>\s*<div/', $html, 'a div directly inside an ordered list is invalid HTML');
    }
}
