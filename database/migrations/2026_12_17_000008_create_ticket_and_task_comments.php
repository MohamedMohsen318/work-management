<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
