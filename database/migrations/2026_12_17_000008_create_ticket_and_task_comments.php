<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M-8 (architecture paper 2.7.1): one comments table per subject, plus the mention rows.
 *
 * Why the split: a task comment is internal by definition and a ticket comment may be shown to the customer, so a
 * shared table would carry a visibility column that can hold only one value for half of its rows. Two tables say
 * that once, and each one is a plain foreign key instead of a morph.
 *
 * The copy keeps the old ids, because ticket_activities.meta.comment_id points at them and the timeline's dedupe rule
 * resolves those ids against the live comments. A row whose old commentable was neither a ticket nor a task aborts the
 * migration instead of being dropped: this is an audit trail, and a silently skipped row is a lost record.
 *
 * The old `comments` table is dropped at the end of up(), so no second writer survives this phase; down() recreates it
 * and copies every row back, so the phase reverses without data loss.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createTicketComments();
        $this->createTaskComments();
        $this->createCommentMentions();

        $this->copyCommentsAcross();

        Schema::drop('comments');
    }

    public function down(): void
    {
        $this->recreateComments();

        $this->copyCommentsBack();

        Schema::dropIfExists('comment_mentions');
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('ticket_comments');
    }

    private function createTicketComments(): void
    {
        Schema::create('ticket_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('visibility', 12)->default('internal');
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            // The timeline (ticket, created_at, id), and the two threads the page renders side by side.
            $table->index(['ticket_id', 'created_at', 'id']);
            $table->index(['ticket_id', 'visibility']);
        });
    }

    private function createTaskComments(): void
    {
        Schema::create('task_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['task_id', 'created_at', 'id']);
        });
    }

    private function createCommentMentions(): void
    {
        Schema::create('comment_mentions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ticket_comment_id')->nullable()->constrained('ticket_comments')->cascadeOnDelete();
            $table->foreignId('task_comment_id')->nullable()->constrained('task_comments')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'ticket_comment_id']);
            $table->unique(['user_id', 'task_comment_id']);
        });

        // Exactly one comment column is set: a mention belongs to one comment, in one of the two tables.
        DB::statement(
            'alter table `comment_mentions` add constraint `comment_mentions_one_parent_check` '
            .'check ((`ticket_comment_id` is null) <> (`task_comment_id` is null))',
        );
    }

    private function copyCommentsAcross(): void
    {
        $unknown = [];

        DB::table('comments')->orderBy('id')->chunkById(500, function ($rows) use (&$unknown): void {
            $tickets = [];
            $tasks = [];

            foreach ($rows as $row) {
                $type = (string) $row->commentable_type;

                if ($type === 'ticket') {
                    $tickets[] = $this->ticketCommentRow($row);
                } elseif ($type === 'task') {
                    $tasks[] = $this->taskCommentRow($row);
                } else {
                    $unknown[] = $row->id.' ('.$type.')';
                }
            }

            if ($tickets !== []) {
                DB::table('ticket_comments')->insert($tickets);
            }

            if ($tasks !== []) {
                DB::table('task_comments')->insert($tasks);
            }
        });

        if ($unknown !== []) {
            throw new RuntimeException(
                'M-8 cannot place comment row(s) '.implode(', ', $unknown).': the old commentable was neither a ticket nor '
                .'a task, and dropping them would delete history. Fix the rows, then run the migration again.',
            );
        }
    }

    /** @return array<string, mixed> */
    private function ticketCommentRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'ticket_id' => (int) $row->commentable_id,
            'author_id' => $row->user_id === null ? null : (int) $row->user_id,
            'body' => (string) $row->body,
            // Every comment in the old tree was staff-only; the customer thread starts empty, which is the honest state.
            'visibility' => 'internal',
            'edited_at' => null,
            'deleted_by' => null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
            'deleted_at' => $row->deleted_at,
        ];
    }

    /** @return array<string, mixed> */
    private function taskCommentRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'task_id' => (int) $row->commentable_id,
            'author_id' => $row->user_id === null ? null : (int) $row->user_id,
            'body' => (string) $row->body,
            'edited_at' => null,
            'deleted_by' => null,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
            'deleted_at' => $row->deleted_at,
        ];
    }

    /**
     * The 2025_01_01_000007 shape, with one difference that the phase forces: user_id is nullable, because the new
     * tables keep a comment when its author is deleted (author_id is SET NULL) and the old column could not hold that
     * row. Reversing the phase therefore loses no comment.
     */
    private function recreateComments(): void
    {
        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->morphs('commentable');
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function copyCommentsBack(): void
    {
        DB::table('ticket_comments')->orderBy('id')->chunkById(500, function ($rows): void {
            DB::table('comments')->insert(array_map(fn (object $row): array => [
                'id' => (int) $row->id,
                'commentable_type' => 'ticket',
                'commentable_id' => (int) $row->ticket_id,
                'user_id' => $row->author_id === null ? null : (int) $row->author_id,
                'body' => (string) $row->body,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
                'deleted_at' => $row->deleted_at,
            ], $rows->all()));
        });

        DB::table('task_comments')->orderBy('id')->chunkById(500, function ($rows): void {
            DB::table('comments')->insert(array_map(fn (object $row): array => [
                'id' => (int) $row->id,
                'commentable_type' => 'task',
                'commentable_id' => (int) $row->task_id,
                'user_id' => $row->author_id === null ? null : (int) $row->author_id,
                'body' => (string) $row->body,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
                'deleted_at' => $row->deleted_at,
            ], $rows->all()));
        });
    }
};
