<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M-7 (architecture paper 2.6.4, 8.1): the two old tables are dropped, and only after M-6 can prove it copied them.
 *
 * The gate is a row count, not a promise: every representable activity_logs row must have a row in one of the four
 * tables (either its own, or the history row it was merged into), and every ticket_status_histories row must have
 * one too. A count that comes up short means M-6 did not finish, and the migration refuses rather than lose history.
 *
 * down() rebuilds both tables in their original shape and fills them back from the four new tables, so the phase
 * reverses without losing what the new tables hold. The one thing a rollback cannot reproduce is the merge: a history
 * row and its matching status_changed activity row are two rows again only if both existed, and the payload of the
 * activity row survives inside the history row's meta.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->assertBackfilled();

        Schema::drop('ticket_status_histories');
        Schema::drop('activity_logs');
    }

    public function down(): void
    {
        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->nullableMorphs('subject');
            $table->foreignId('causer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40)->index();
            $table->string('description')->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('ticket_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('owner', 20)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ticket_id', 'created_at']);
        });

        $this->rebuildActivityLogs();
        $this->rebuildStatusHistories();
    }

    /**
     * Every old row has a home in the new tables, or this migration refuses to drop anything.
     */
    private function assertBackfilled(): void
    {
        $activities = DB::table('activity_logs')->whereIn('subject_type', ['ticket', 'task', 'sprint', 'user', 'App\Models\Ticket', 'App\Models\Task', 'App\Models\Sprint', 'App\Models\User'])
            ->whereNotNull('subject_id')->count();

        $histories = DB::table('ticket_status_histories')->count();

        $represented = 0;
        $merged = 0;
        $representedHistories = 0;

        foreach (['ticket' => 'ticket_activities', 'task' => 'task_activities', 'sprint' => 'sprint_activities', 'user' => 'user_events'] as $table) {
            DB::table($table)->whereNotNull('meta')->orderBy('id')->select(['id', 'meta'])
                ->chunk(500, function ($rows) use (&$represented, &$merged, &$representedHistories): void {
                    foreach ($rows as $row) {
                        $meta = json_decode((string) $row->meta, true);
                        $meta = is_array($meta) ? $meta : [];
                        $source = $meta['legacy_source'] ?? null;

                        if ($source === 'activity_logs') {
                            $represented++;
                        } elseif ($source === 'ticket_status_histories') {
                            $representedHistories++;
                        }

                        if (isset($meta['legacy_activity_id'])) {
                            $merged++;
                        }
                    }
                });
        }

        // A merged row carries one history row and one activity row at once, so it counts on both sides.
        $activitiesRepresented = $represented + $merged;

        if ($activitiesRepresented < $activities) {
            throw new RuntimeException(sprintf(
                'M-7 refuses to drop activity_logs: %d of %d rows reached the new tables. Run the M-6 backfill again.',
                $activitiesRepresented,
                $activities,
            ));
        }

        if ($representedHistories < $histories) {
            throw new RuntimeException(sprintf(
                'M-7 refuses to drop ticket_status_histories: %d of %d rows reached ticket_activities. Run the M-6 backfill again.',
                $representedHistories,
                $histories,
            ));
        }
    }

    private function rebuildActivityLogs(): void
    {
        foreach (['ticket' => 'ticket_activities', 'task' => 'task_activities', 'sprint' => 'sprint_activities', 'user' => 'user_events'] as $type => $table) {
            $buffer = [];

            DB::table($table)->orderBy('id')->chunk(500, function ($rows) use (&$buffer, $type): void {
                foreach ($rows as $row) {
                    $meta = json_decode((string) ($row->meta ?? 'null'), true);
                    $meta = is_array($meta) ? $meta : [];
                    $activity = $meta['legacy_activity'] ?? null;
                    unset($meta['legacy_source'], $meta['legacy_id'], $meta['legacy_activity'], $meta['legacy_activity_id']);

                    $description = $meta['legacy_description'] ?? null;
                    unset($meta['legacy_description']);

                    $properties = is_array($activity) && $activity !== [] ? $activity : $meta;

                    $buffer[] = [
                        'subject_type' => $type,
                        'subject_id' => (int) ($row->ticket_id ?? $row->task_id ?? $row->sprint_id ?? $row->user_id),
                        'causer_id' => $row->actor_id === null ? null : (int) $row->actor_id,
                        'event' => $this->oldEventName($type, (string) $row->action),
                        'description' => $description,
                        'properties' => $properties === [] ? null : json_encode($properties, JSON_THROW_ON_ERROR),
                        'created_at' => (string) $row->created_at,
                    ];
                }

                foreach (array_chunk($buffer, 200) as $chunk) {
                    DB::table('activity_logs')->insert($chunk);
                }

                $buffer = [];
            });
        }
    }

    private function rebuildStatusHistories(): void
    {
        DB::table('ticket_activities')->where('action', 'status_changed')->orderBy('id')
            ->chunk(500, function ($rows): void {
                $buffer = [];

                foreach ($rows as $row) {
                    $buffer[] = [
                        'ticket_id' => (int) $row->ticket_id,
                        'from_status' => $row->from_status,
                        'to_status' => (string) $row->to_status,
                        'owner' => $row->to_workflow_owner,
                        'changed_by' => $row->actor_id === null ? null : (int) $row->actor_id,
                        'created_at' => (string) $row->created_at,
                    ];
                }

                if ($buffer !== []) {
                    DB::table('ticket_status_histories')->insert($buffer);
                }
            });
    }

    /** The name the old table used for a new action (paper 2.6.2, the one rename). */
    private function oldEventName(string $type, string $action): string
    {
        return $type === 'task' && $action === 'completed' ? 'task_completed' : $action;
    }
};
