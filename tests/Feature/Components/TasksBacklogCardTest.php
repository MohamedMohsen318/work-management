<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\Operations\Work\TaskInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\LoadsTaskAreaRoutes;

/** <x-tasks.backlog-card>: the backlog counter. A wrapper around the shared counter card. */
class TasksBacklogCardTest extends ComponentTestCase
{
    use LoadsTaskAreaRoutes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadTaskAreaRoutes();
    }

    public function test_it_links_to_the_backlog_and_shows_the_counters(): void
    {
        $this->signIn('admin');
        Task::factory()->status(TaskStatus::Draft)->create();

        $html = $this->render('<x-tasks.backlog-card />');

        $this->assertStringContainsString('href="'.route('backlog.index').'"', $html);
        $this->assertStringContainsString('aria-label="Backlog"', $html);
        $this->assertStringContainsString('data-lucide="clipboard-check"', $html);
        $this->assertMatchesRegularExpression('/\d+ drafts · \d+ critical · \d+ unassigned · \d+ overdue/', $html);
    }

    public function test_an_empty_backlog_shows_zero(): void
    {
        $this->signIn('admin');

        $this->assertStringContainsString('>0</span>', $this->render('<x-tasks.backlog-card />'));
    }

    #[Group('after-change')]
    public function test_the_wrapper_prints_exactly_what_the_shared_counter_card_prints(): void
    {
        $this->signIn('admin');
        Task::factory()->status(TaskStatus::Draft)->create();

        $stats = app(TaskInsightService::class)->forViewer(auth()->user())->backlogCard();
        $wrapper = $this->render('<x-tasks.backlog-card />');
        $shared = $this->render('<x-stat-card :href="route(\'backlog.index\')" :label="__(\'task_planning.backlog_card.title\')" :value="$s[\'total\']" icon="clipboard-check" tone="good" :hint="__(\'task_planning.backlog_card.hint\', $s)" />', ['s' => $stats]);

        $this->assertSame($this->normalised($shared), $this->normalised($wrapper));
    }
}
