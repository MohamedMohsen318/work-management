<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
