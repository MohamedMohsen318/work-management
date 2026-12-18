<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Enums\NotificationType;
use App\Models\CommentMention;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Tech\Tickets\TicketCommentService;
use App\Services\Comments\MentionParser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mentions are rows: written once at write time, re-synced when the words change, and still announced
 * through the existing UserMentioned event. A handle nobody has is silently ignored, and a person who cannot see the
 * item is not recorded and not told.
 */
class MentionRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_parser_reads_the_token_form_and_ignores_a_glued_at(): void
    {
        $parser = new MentionParser;

        $this->assertSame(['sara.khalid', 'omar'], $parser->handles('ping @Sara.Khalid and @omar, not mail@host or @@nobody'));
        $this->assertSame([], $parser->handles('nothing here'));
        $this->assertSame(['once'], $parser->handles('@once and @once again'));
    }

    public function test_a_mention_becomes_a_row_and_a_notification(): void
    {
        $author = $this->signIn();
        $mate = $this->makeUser(attributes: ['username' => 'sara.khalid', 'team_id' => $author->team_id]);
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => 'Please check @sara.khalid'])->assertSessionHasNoErrors();

        $comment = TicketComment::query()->firstOrFail();

        $this->assertSame([$mate->id], CommentMention::query()->where('ticket_comment_id', $comment->id)->pluck('user_id')->all());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $mate->id, 'type' => NotificationType::Mentioned->value]);
        // The comment itself still writes no activity row; only its visibility change ever will.
        $this->assertDatabaseMissing('ticket_activities', ['action' => 'comment_added']);
    }

    public function test_an_unknown_handle_is_ignored_without_an_error(): void
    {
        $author = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => 'Hello @ghost.user'])->assertSessionHasNoErrors();

        $this->assertSame(0, CommentMention::query()->count());
        $this->assertSame(1, TicketComment::query()->count());
    }

    public function test_a_person_who_cannot_see_the_item_is_not_recorded_and_not_told(): void
    {
        $author = $this->signIn();
        $outsider = $this->makeUser(attributes: ['username' => 'outside.eyes', 'team_id' => Team::factory()->create()->id]);
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => 'cc @outside.eyes'])->assertSessionHasNoErrors();

        $this->assertSame(0, CommentMention::query()->count());
        $this->assertSame(0, $outsider->inAppNotifications()->count());
    }

    public function test_the_author_never_mentions_themselves(): void
    {
        $author = $this->signIn(null, null, ['username' => 'self.mention']);
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tickets.comments.store', $ticket), ['body' => 'note to @self.mention'])->assertSessionHasNoErrors();

        $this->assertSame(0, CommentMention::query()->count());
    }

    public function test_editing_a_comment_re_syncs_its_mentions(): void
    {
        $author = $this->signIn();
        $first = $this->makeUser(attributes: ['username' => 'first.person', 'team_id' => $author->team_id]);
        $second = $this->makeUser(attributes: ['username' => 'second.person', 'team_id' => $author->team_id]);
        $ticket = Ticket::factory()->create(['team_id' => $author->team_id]);

        $comment = app(TicketCommentService::class)->add($ticket, 'ping @first.person', $author);

        $this->assertSame([$first->id], CommentMention::query()->where('ticket_comment_id', $comment->id)->pluck('user_id')->all());

        app(TicketCommentService::class)->edit($comment, 'ping @second.person', $author);

        $this->assertSame([$second->id], CommentMention::query()->where('ticket_comment_id', $comment->id)->pluck('user_id')->all());
        $this->assertNotNull($comment->fresh()?->edited_at);
    }

    public function test_a_task_mention_lands_on_the_task_comment_row(): void
    {
        $author = $this->signIn();
        $mate = $this->makeUser(attributes: ['username' => 'task.mate', 'team_id' => $author->team_id]);
        $task = Task::factory()->create(['team_id' => $author->team_id]);

        $this->post(route('tasks.comments.store', $task), ['body' => 'over to you @task.mate'])->assertSessionHasNoErrors();

        $comment = TaskComment::query()->firstOrFail();

        $this->assertSame(1, CommentMention::query()->where('task_comment_id', $comment->id)->where('user_id', $mate->id)->count());
        $this->assertSame(0, CommentMention::query()->whereNotNull('ticket_comment_id')->count());
    }

    public function test_a_mention_row_needs_exactly_one_comment(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id]);

        $this->expectException(QueryException::class);

        // The CHECK refuses a row that names no comment at all.
        CommentMention::query()->create(['user_id' => $user->id]);
    }
}
