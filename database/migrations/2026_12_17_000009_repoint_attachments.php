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
