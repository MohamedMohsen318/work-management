<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M-9 (architecture paper 2.7.2): an attachment names its parent with a foreign key instead of a morph pair.
 *
 * Four parent columns, because a file hangs on a ticket, a task, a ticket comment or a task comment. A CHECK says
 * exactly one of them is set, which is what the morph pair could only say by convention.
 *
 * One trap, written down because MySQL enforces it and the error (3823) does not explain itself: a column that a CHECK
 * constraint reads may not carry ON DELETE SET NULL or ON UPDATE SET NULL. deleted_by is the only SET NULL column here
 * and it is deliberately kept out of the CHECK. The cascade columns may be read by the CHECK; the nulling one may not.
 *
 * A row whose old attachable was a comment is re-pointed at the comment's new table, which is why the copy of the
 * comments runs first (M-8) and why the comment ids are preserved there. A row that names neither a ticket, a task nor
 * a comment aborts the migration: an attachment nobody can open is still a record of a file that was uploaded.
 *
 * deleted_at arrives with this migration because a deleted comment soft-deletes the files it holds; the file on the
 * disk outlives the row until somebody empties the bin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table): void {
            $table->foreignId('ticket_id')->nullable()->after('id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->after('ticket_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('ticket_comment_id')->nullable()->after('task_id')->constrained('ticket_comments')->cascadeOnDelete();
            $table->foreignId('task_comment_id')->nullable()->after('ticket_comment_id')->constrained('task_comments')->cascadeOnDelete();
            $table->foreignId('deleted_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });

        $this->copyParentsAcross();

        DB::statement(
            'alter table `attachments` add constraint `attachments_one_parent_check` '
            .'check ((`ticket_id` is not null) + (`task_id` is not null) + (`ticket_comment_id` is not null) '
            .'+ (`task_comment_id` is not null) = 1)',
        );

        Schema::table('attachments', function (Blueprint $table): void {
            $table->dropMorphs('attachable');
        });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table): void {
            $table->morphs('attachable');
        });

        DB::table('attachments')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                [$type, $id] = match (true) {
                    $row->ticket_id !== null => ['ticket', (int) $row->ticket_id],
                    $row->task_id !== null => ['task', (int) $row->task_id],
                    $row->ticket_comment_id !== null => ['comment', (int) $row->ticket_comment_id],
                    $row->task_comment_id !== null => ['comment', (int) $row->task_comment_id],
                    default => throw new RuntimeException('Attachment '.$row->id.' names no parent, so it cannot be re-pointed.'),
                };

                DB::table('attachments')->where('id', $row->id)->update([
                    'attachable_type' => $type,
                    'attachable_id' => $id,
                ]);
            }
        });

        DB::statement('alter table `attachments` drop check `attachments_one_parent_check`');

        Schema::table('attachments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ticket_id');
            $table->dropConstrainedForeignId('task_id');
            $table->dropConstrainedForeignId('ticket_comment_id');
            $table->dropConstrainedForeignId('task_comment_id');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
        });
    }

    private function copyParentsAcross(): void
    {
        $unknown = [];

        DB::table('attachments')->orderBy('id')->chunkById(500, function ($rows) use (&$unknown): void {
            foreach ($rows as $row) {
                $column = $this->parentColumn((string) $row->attachable_type, (int) $row->attachable_id);

                if ($column === null) {
                    $unknown[] = $row->id.' ('.$row->attachable_type.')';

                    continue;
                }

                DB::table('attachments')->where('id', $row->id)->update([$column => (int) $row->attachable_id]);
            }
        });

        if ($unknown !== []) {
            throw new RuntimeException(
                'M-9 cannot place attachment row(s) '.implode(', ', $unknown).': the old attachable is neither a ticket, '
                .'a task nor a comment this phase copied. Fix the rows, then run the migration again.',
            );
        }
    }

    /** Which of the four columns the old morph pair becomes, or null when it names nothing this phase knows. */
    private function parentColumn(string $type, int $id): ?string
    {
        return match ($type) {
            'ticket' => 'ticket_id',
            'task' => 'task_id',
            'comment' => match (true) {
                DB::table('ticket_comments')->where('id', $id)->exists() => 'ticket_comment_id',
                DB::table('task_comments')->where('id', $id)->exists() => 'task_comment_id',
                default => null,
            },
            default => null,
        };
    }
};
