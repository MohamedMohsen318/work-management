<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TimelineEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The timeline is a read-time merge, and the one dedupe rule is for history (paper 2.6.1). */
class TicketTimelineMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_activities_and_comments_arrive_in_one_stream_newest_first(): void
    {
        $author = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $ticket->activities()->delete();
        $ticket->activities()->create(['action' => 'created', 'actor_id' => $author->id, 'created_at' => now()->subHour()]);
        $comment = $ticket->comments()->create(['author_id' => $author->id, 'body' => 'first words']);
        $comment->forceFill(['created_at' => now()->subMinutes(30)])->save();

        $entries = $ticket->timeline(10);

        $this->assertCount(2, $entries);
        $this->assertTrue($entries->first()->isComment());
        $this->assertStringContainsString('first words', $entries->first()->text);
        $this->assertFalse($entries->last()->isComment());
    }

    public function test_a_historical_comment_added_row_is_suppressed_while_its_comment_exists(): void
    {
        $author = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $ticket->activities()->delete();
        $comment = $ticket->comments()->create(['author_id' => $author->id, 'body' => 'old words']);
        $ticket->activities()->create([
            'action' => 'comment_added', 'actor_id' => $author->id,
            'meta' => ['comment_id' => $comment->id, 'excerpt' => 'old words'],
        ]);

        $entries = $ticket->timeline(10);

        $this->assertCount(1, $entries);
        $this->assertTrue($entries->first()->isComment());
    }

    public function test_a_comment_added_row_whose_comment_is_gone_is_kept_as_history(): void
    {
        $author = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $ticket->activities()->delete();
        $ticket->activities()->create([
            'action' => 'comment_added', 'actor_id' => $author->id,
            'meta' => ['comment_id' => 999, 'excerpt' => 'deleted words'],
        ]);

        $entries = $ticket->timeline(10);

        $this->assertCount(1, $entries);
        $this->assertFalse($entries->first()->isComment());
        $this->assertStringContainsString('deleted words', $entries->first()->text);
    }

    public function test_a_task_timeline_merges_its_own_rows_and_comments(): void
    {
        $author = User::factory()->create();
        $task = Task::factory()->create();
        $task->activities()->delete();
        $task->activities()->create(['action' => 'created', 'actor_id' => $author->id]);
        $task->comments()->create(['author_id' => $author->id, 'body' => 'a task comment']);

        $entries = $task->timeline(10);

        $this->assertCount(2, $entries);
        $this->assertInstanceOf(TimelineEntry::class, $entries->first());
    }

    public function test_the_ticket_page_renders_the_merged_timeline(): void
    {
        $this->signIn();
        $ticket = Ticket::factory()->create();
        $ticket->comments()->create(['author_id' => User::factory()->create()->id, 'body' => 'visible in the stream']);

        $this->get(route('tickets.show', $ticket))->assertOk()->assertSeeText('visible in the stream');
    }
}
