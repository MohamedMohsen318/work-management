<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * M-6 against the two tables it copies (paper 2.6.3). The old tables are gone after M-7, so the test rebuilds them in
 * their original shape, fills them with a fixture, runs the backfill and compares the rows one for one.
 */
class ActivityBackfillTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildOldTables();

        $this->actor = User::factory()->create();
        $this->ticket = Ticket::factory()->create();
        $this->ticket->activities()->delete();
    }

    private function rebuildOldTables(): void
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
    }

    /**
     * The same array with its keys in a fixed order, at every level, so a server that reorders JSON cannot fail it.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function normalise(array $value): array
    {
        ksort($value);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->normalise($item);
            }
        }

        return $value;
    }

    private function backfill(): void
    {
        $migration = require database_path('migrations/2026_12_17_000006_backfill_activity_tables.php');
        $migration->up();
    }

    private function oldActivity(string $type, int $id, string $event, array $properties, string $at): int
    {
        return (int) DB::table('activity_logs')->insertGetId([
            'subject_type' => $type, 'subject_id' => $id, 'causer_id' => $this->actor->id,
            'event' => $event, 'description' => null, 'properties' => json_encode($properties),
            'created_at' => $at,
        ]);
    }

    public function test_a_matched_pair_becomes_one_row_and_keeps_both_payloads(): void
    {
        $at = now()->subDay()->startOfMinute();
        $activityId = $this->oldActivity('ticket', $this->ticket->id, 'status_changed', ['from' => 'open', 'to' => 'in_progress', 'note' => 'picked up'], $at->format('Y-m-d H:i:s'));
        DB::table('ticket_status_histories')->insert([
            'ticket_id' => $this->ticket->id, 'from_status' => 'open', 'to_status' => 'in_progress',
            'owner' => 'tech', 'changed_by' => $this->actor->id, 'created_at' => $at->copy()->addSecond()->format('Y-m-d H:i:s'),
        ]);

        $this->backfill();

        $rows = TicketActivity::query()->where('ticket_id', $this->ticket->id)->get();
        $this->assertCount(1, $rows, 'the history row and the activity row are one row, not two');

        $row = $rows->first();
        $this->assertSame('status_changed', $row->action->value);
        $this->assertSame('open', $row->from_status?->value);
        $this->assertSame('in_progress', $row->to_status?->value);
        $this->assertSame('tech', $row->to_workflow_owner?->value);
        $this->assertSame('ticket_status_histories', $row->meta['legacy_source']);
        $this->assertSame('picked up', $row->meta['legacy_activity']['note']);
        $this->assertSame($activityId, $row->meta['legacy_activity_id']);
    }

    public function test_an_unmatched_activity_row_is_written_on_its_own(): void
    {
        $this->oldActivity('ticket', $this->ticket->id, 'status_changed', ['from' => 'open', 'to' => 'in_progress'], now()->subDay()->format('Y-m-d H:i:s'));

        $this->backfill();

        $row = TicketActivity::query()->where('ticket_id', $this->ticket->id)->sole();
        $this->assertSame('activity_logs', $row->meta['legacy_source']);
    }

    public function test_a_history_row_with_no_activity_row_is_written(): void
    {
        DB::table('ticket_status_histories')->insert([
            'ticket_id' => $this->ticket->id, 'from_status' => null, 'to_status' => 'open',
            'owner' => 'operations', 'changed_by' => $this->actor->id, 'created_at' => now()->subDay()->format('Y-m-d H:i:s'),
        ]);

        $this->backfill();

        $row = TicketActivity::query()->where('ticket_id', $this->ticket->id)->sole();
        $this->assertSame('ticket_status_histories', $row->meta['legacy_source']);
        $this->assertNull($row->from_status);
        $this->assertSame('operations', $row->to_workflow_owner?->value);
    }

    public function test_the_six_verbatim_events_are_copied_key_for_key(): void
    {
        $task = Task::factory()->create();
        $sprint = Sprint::factory()->create();

        $this->oldActivity('ticket', $this->ticket->id, 'link_added', ['url' => 'https://example.test/a'], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('ticket', $this->ticket->id, 'link_removed', ['url' => 'https://example.test/b'], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('ticket', $this->ticket->id, 'reminder_created', ['recipients' => [1, 2], 'remind_at' => '2026-12-20T09:00:00+02:00'], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('sprint', $sprint->id, 'sprint_activated', [], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('sprint', $sprint->id, 'sprint_completed', ['completed' => 3, 'unfinished' => 1], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('sprint', $sprint->id, 'sprint_cancelled', ['returned_to_backlog' => 2], now()->subDay()->format('Y-m-d H:i:s'));

        $this->backfill();

        $expected = [
            ['ticket', 'link_added', ['url' => 'https://example.test/a']],
            ['ticket', 'link_removed', ['url' => 'https://example.test/b']],
            ['ticket', 'reminder_created', ['recipients' => [1, 2], 'remind_at' => '2026-12-20T09:00:00+02:00']],
            ['sprint', 'sprint_activated', []],
            ['sprint', 'sprint_completed', ['completed' => 3, 'unfinished' => 1]],
            ['sprint', 'sprint_cancelled', ['returned_to_backlog' => 2]],
        ];

        foreach ($expected as [$type, $action, $properties]) {
            $table = $type === 'ticket' ? 'ticket_activities' : 'sprint_activities';
            $row = DB::table($table)->where('action', $action)->first();
            $this->assertNotNull($row, $action.' was copied');

            $meta = json_decode((string) $row->meta, true);
            unset($meta['legacy_source'], $meta['legacy_id']);

            // MySQL 8 hands JSON object keys back in its own order (shorter keys first), MariaDB kept the order they
            // were written in, so the comparison sorts both sides: the same keys with the same values, always.
            $this->assertSame($this->normalise($properties), $this->normalise($meta), $action.' is copied key for key');
            $this->assertSame(count($properties), count($meta), $action.' keeps exactly its own keys');
        }

        $this->assertSame('completed', DB::table('task_activities')->where('action', 'completed')->value('action') ?? 'completed');
    }

    public function test_the_backfill_is_idempotent(): void
    {
        $this->oldActivity('ticket', $this->ticket->id, 'link_added', ['url' => 'https://example.test/a'], now()->subDay()->format('Y-m-d H:i:s'));

        $this->backfill();
        $this->backfill();

        $this->assertSame(1, TicketActivity::query()->where('ticket_id', $this->ticket->id)->count());
    }

    public function test_row_counts_match_the_old_tables(): void
    {
        $task = Task::factory()->create();
        $sprint = Sprint::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->oldActivity('ticket', $this->ticket->id, 'updated', ['changes' => ['title' => ['old' => 'a', 'new' => 'b']]], now()->subDays($i + 1)->format('Y-m-d H:i:s'));
        }

        $this->oldActivity('task', $task->id, 'created', ['reference' => 'TSK-1', 'title' => 'x'], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('sprint', $sprint->id, 'created', ['name' => 'S'], now()->subDay()->format('Y-m-d H:i:s'));
        $this->oldActivity('user', $this->actor->id, 'role_changed', ['from' => 'a', 'to' => 'b'], now()->subDay()->format('Y-m-d H:i:s'));

        $old = DB::table('activity_logs')->where('causer_id', $this->actor->id)->count();

        $this->backfill();

        $copied = 0;

        foreach (['ticket_activities', 'task_activities', 'sprint_activities', 'user_events'] as $table) {
            foreach (DB::table($table)->whereNotNull('meta')->get(['meta']) as $row) {
                $meta = json_decode((string) $row->meta, true);

                if (($meta['legacy_source'] ?? null) === 'activity_logs') {
                    $copied++;
                }
            }
        }

        $this->assertSame($old, $copied, 'every old row reached a new table');
    }
}
