<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M-6 (architecture paper 2.6.3): fill the four tables from activity_logs and ticket_status_histories.
 *
 * The dedupe rule, exactly as the paper states it:
 *   1. every ticket_status_histories row becomes a ticket_activities row with action status_changed, both statuses, both
 *      workflow owners, the actor and the original created_at;
 *   2. a status_changed activity row whose ticket, from, to and actor match a history row inside a two-second window is
 *      NOT written a second time: its properties are copied into the surviving row as meta.legacy_activity;
 *   3. an unmatched status_changed activity row is written on its own with meta.legacy_source = activity_logs.
 *
 * The migration is idempotent: a row is skipped when a row with the same meta.legacy_source and meta.legacy_id is
 * already there, so a half-finished run can be repeated.
 */
return new class extends Migration
{
    /** The action names each table accepts; task_completed is the one name the split renames (paper 2.6.2). */
    private const TICKET = [
        'created', 'updated', 'deleted', 'status_changed', 'priority_changed', 'resolved', 'reopened',
        'assignees_changed', 'follower_added', 'follower_removed', 'comment_added', 'attachment_added',
        'attachment_removed', 'link_added', 'link_removed', 'reminder_created', 'company_changed',
        'share_created', 'share_rotated', 'share_revoked',
    ];

    private const TASK = [
        'created', 'updated', 'deleted', 'status_changed', 'priority_changed', 'assignees_changed',
        'checklist_updated', 'comment_added', 'attachment_added', 'attachment_removed', 'link_added', 'link_removed',
        'reminder_created', 'moved_to_sprint', 'moved_to_backlog', 'task_completed', 'completed',
    ];

    private const SPRINT = ['created', 'updated', 'deleted', 'sprint_completed', 'sprint_activated', 'sprint_cancelled'];

    private const USER = ['role_changed'];

    /** The two-second window of paper 2.6.3, rule 2. */
    private const WINDOW_SECONDS = 2;

    /** @var array<string, array<int, true>> */
    private array $seen = [];

    /** @var array<int, true> the status_changed rows a history row already absorbed */
    private array $used = [];

    public function up(): void
    {
        $this->seen = $this->seenLegacyRows();

        /** @var list<array<string, mixed>> $pending */
        $pending = [];
        $buffer = ['ticket' => [], 'task' => [], 'sprint' => [], 'user' => []];

        DB::table('activity_logs')->orderBy('id')->chunkById(500, function ($rows) use (&$pending, &$buffer): void {
            foreach ($rows as $row) {
                // M-4 wrote the class name rather than the morph alias, so both spellings name the same table here.
                $type = $this->type((string) ($row->subject_type ?? ''));
                $event = (string) $row->event;

                if ($type === null || $row->subject_id === null) {
                    continue; // a row with no subject of a known type cannot be placed in any of the four tables
                }

                if ($type === 'ticket' && $event === 'status_changed') {
                    $pending[] = $this->pendingStatusRow($row);

                    continue;
                }

                $action = $this->action($type, $event);

                if ($action === null || isset($this->seen[$type][(int) $row->id])) {
                    continue;
                }

                $buffer[$type][] = $this->activityRow($type, $row, $action);
            }

            $this->flush($buffer);
        });

        $this->flush($buffer);
        $this->backfillHistories($pending);
        $this->insertUnmatched($pending);
    }

    /**
     * M-6 deletes only the rows it wrote: the four tables belong to M-5, which drops them on the way down.
     */
    public function down(): void
    {
        foreach (['ticket' => 'ticket_activities', 'task' => 'task_activities', 'sprint' => 'sprint_activities', 'user' => 'user_events'] as $table) {
            DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table): void {
                $ids = [];

                foreach ($rows as $row) {
                    $meta = $this->decode($row->meta);

                    if (isset($meta['legacy_source'])) {
                        $ids[] = $row->id;
                    }
                }

                if ($ids !== []) {
                    DB::table($table)->whereIn('id', $ids)->delete();
                }
            });
        }
    }

    /**
     * The history rows, matched against the status_changed activity rows that are still waiting.
     *
     * @param  list<array<string, mixed>>  $pending
     */
    private function backfillHistories(array &$pending): void
    {
        $index = [];

        foreach ($pending as $position => $row) {
            $index[$this->matchKey($row['ticket_id'], $row['from'], $row['to'], $row['actor_id'])][] = $position;
        }

        $this->used = [];
        $buffer = [];
        $previous = []; // ticket_id => owner of the previous history row, which is this row's from_workflow_owner

        DB::table('ticket_status_histories')->orderBy('ticket_id')->orderBy('created_at')->orderBy('id')
            ->chunk(500, function ($rows) use (&$buffer, &$previous, $index, $pending): void {
                foreach ($rows as $row) {
                    $ticketId = (int) $row->ticket_id;
                    $from = $row->from_status === null ? null : (string) $row->from_status;
                    $to = (string) $row->to_status;
                    $actor = $row->changed_by === null ? null : (int) $row->changed_by;
                    $createdAt = CarbonImmutable::parse((string) $row->created_at);
                    $fromOwner = $previous[$ticketId] ?? null;
                    $previous[$ticketId] = $row->owner === null ? null : (string) $row->owner;

                    $meta = ['legacy_source' => 'ticket_status_histories', 'legacy_id' => (int) $row->id];
                    $match = $this->match($index, $pending, $this->used, $ticketId, $from, $to, $actor, $createdAt);

                    if ($match !== null) {
                        $this->used[$match] = true;
                        $meta['legacy_activity'] = $pending[$match]['properties'];
                        $meta['legacy_activity_id'] = $pending[$match]['id'];
                    }

                    $buffer[] = [
                        'ticket_id' => $ticketId,
                        'actor_id' => $actor,
                        'action' => 'status_changed',
                        'from_status' => $from,
                        'to_status' => $to,
                        'from_workflow_owner' => $fromOwner,
                        'to_workflow_owner' => $row->owner === null ? null : (string) $row->owner,
                        'from_team_id' => null,
                        'to_team_id' => null,
                        'meta' => json_encode($meta, JSON_THROW_ON_ERROR),
                        'created_at' => $createdAt->format('Y-m-d H:i:s'),
                    ];
                }

                $this->insert('ticket', $buffer);
                $buffer = [];
            });
    }

    /**
     * @param  list<array<string, mixed>>  $pending
     */
    private function insertUnmatched(array &$pending): void
    {
        $buffer = [];

        foreach ($pending as $position => $row) {
            if (isset($this->seen['ticket'][$row['id']]) || isset($this->used[$position])) {
                continue;
            }

            $buffer[] = [
                'ticket_id' => $row['ticket_id'],
                'actor_id' => $row['actor_id'],
                'action' => 'status_changed',
                'from_status' => $row['from'],
                'to_status' => $row['to'],
                'from_workflow_owner' => $row['from_owner'],
                'to_workflow_owner' => $row['to_owner'],
                'from_team_id' => $row['from_team_id'],
                'to_team_id' => $row['to_team_id'],
                'meta' => json_encode($row['meta'], JSON_THROW_ON_ERROR),
                'created_at' => $row['created_at'],
            ];
        }

        $this->insert('ticket', $buffer);
    }

    /**
     * The first unused status_changed row of the same ticket, the same pair and the same actor, within the window.
     *
     * @param  array<string, list<int>>  $index
     * @param  list<array<string, mixed>>  $pending
     * @param  array<int, true>  $used
     */
    private function match(array $index, array $pending, array $used, int $ticketId, ?string $from, string $to, ?int $actor, CarbonImmutable $at): ?int
    {
        foreach ($index[$this->matchKey($ticketId, $from, $to, $actor)] ?? [] as $position) {
            if (isset($used[$position])) {
                continue;
            }

            if (abs($pending[$position]['seconds'] - $at->getTimestamp()) <= self::WINDOW_SECONDS) {
                return $position;
            }
        }

        return null;
    }

    private function matchKey(int $ticketId, ?string $from, string $to, ?int $actor): string
    {
        return $ticketId.'|'.($from ?? '').'|'.$to.'|'.($actor ?? 0);
    }

    /** @return array<string, mixed> */
    private function pendingStatusRow(object $row): array
    {
        $properties = $this->decode($row->properties);
        $meta = $properties;
        $meta['legacy_source'] = 'activity_logs';
        $meta['legacy_id'] = (int) $row->id;

        if ($row->description !== null) {
            $meta['legacy_description'] = (string) $row->description;
        }

        return [
            'id' => (int) $row->id,
            'ticket_id' => (int) $row->subject_id,
            'from' => isset($properties['from']) ? (string) $properties['from'] : null,
            'to' => isset($properties['to']) ? (string) $properties['to'] : null,
            'actor_id' => $row->causer_id === null ? null : (int) $row->causer_id,
            'from_owner' => isset($properties['from_owner']) ? (string) $properties['from_owner'] : null,
            'to_owner' => isset($properties['to_owner']) ? (string) $properties['to_owner'] : null,
            'from_team_id' => isset($properties['from_team_id']) ? (int) $properties['from_team_id'] : null,
            'to_team_id' => isset($properties['to_team_id']) ? (int) $properties['to_team_id'] : null,
            'properties' => $properties,
            'meta' => $meta,
            'seconds' => CarbonImmutable::parse((string) $row->created_at)->getTimestamp(),
            'created_at' => CarbonImmutable::parse((string) $row->created_at)->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * One activity_logs row as the row of its own table.
     *
     * @return array<string, mixed>
     */
    private function activityRow(string $type, object $row, string $action): array
    {
        $properties = $this->decode($row->properties);
        $meta = $properties;
        $meta['legacy_source'] = 'activity_logs';
        $meta['legacy_id'] = (int) $row->id;

        if ($row->description !== null) {
            $meta['legacy_description'] = (string) $row->description;
        }

        $common = [
            'actor_id' => $row->causer_id === null ? null : (int) $row->causer_id,
            'action' => $action,
            'meta' => json_encode($meta, JSON_THROW_ON_ERROR),
            'created_at' => CarbonImmutable::parse((string) $row->created_at)->format('Y-m-d H:i:s'),
        ];

        return match ($type) {
            'ticket' => $common + [
                'ticket_id' => (int) $row->subject_id,
                'from_status' => $properties['from'] ?? null,
                'to_status' => $properties['to'] ?? null,
                'from_workflow_owner' => $properties['from_owner'] ?? null,
                'to_workflow_owner' => $properties['to_owner'] ?? null,
                'from_team_id' => $properties['from_team_id'] ?? null,
                'to_team_id' => $properties['to_team_id'] ?? null,
            ],
            'task' => $common + [
                'task_id' => (int) $row->subject_id,
                'from_status' => $properties['from'] ?? null,
                'to_status' => $properties['to'] ?? null,
                'sprint_id' => $properties['sprint_id'] ?? null,
            ],
            'sprint' => $common + ['sprint_id' => (int) $row->subject_id],
            'user' => $common + ['user_id' => (int) $row->subject_id],
            default => throw new RuntimeException('Unsupported activity subject type ['.$type.'].'),
        };
    }

    /** The subject type of a row as the four tables name it, whichever spelling the old row used. */
    private function type(string $raw): ?string
    {
        return match ($raw) {
            'ticket', 'App\Models\Ticket' => 'ticket',
            'task', 'App\Models\Task' => 'task',
            'sprint', 'App\Models\Sprint' => 'sprint',
            'user', 'App\Models\User' => 'user',
            default => null,
        };
    }

    /** The name the target table uses, or null when the old event has no home there. */
    private function action(string $type, string $event): ?string
    {
        $name = $type === 'task' && $event === 'task_completed' ? 'completed' : $event;

        $allowed = match ($type) {
            'ticket' => self::TICKET,
            'task' => self::TASK,
            'sprint' => self::SPRINT,
            'user' => self::USER,
            default => [],
        };

        return in_array($name, $allowed, true) ? $name : null;
    }

    /**
     * The legacy ids already present in each table, so a repeated run writes nothing twice.
     *
     * @return array<string, array<int, true>>
     */
    private function seenLegacyRows(): array
    {
        $seen = ['ticket' => [], 'task' => [], 'sprint' => [], 'user' => []];

        foreach ($seen as $type => $_) {
            DB::table($this->table($type))->whereNotNull('meta')->orderBy('id')->select(['id', 'meta'])
                ->chunk(500, function ($rows) use (&$seen, $type): void {
                    foreach ($rows as $row) {
                        $meta = $this->decode($row->meta);

                        if (isset($meta['legacy_id']) && ($meta['legacy_source'] ?? null) === 'activity_logs') {
                            $seen[$type][(int) $meta['legacy_id']] = true;
                        }
                    }
                });
        }

        return $seen;
    }

    /** @param array<string, list<array<string, mixed>>> $buffer */
    private function flush(array &$buffer): void
    {
        foreach ($buffer as $type => $rows) {
            $this->insert($type, $rows);
        }

        $buffer = ['ticket' => [], 'task' => [], 'sprint' => [], 'user' => []];
    }

    /** @param list<array<string, mixed>> $rows */
    private function insert(string $type, array $rows): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table($this->table($type))->insert($chunk);
        }
    }

    private function table(string $type): string
    {
        return match ($type) {
            'ticket' => 'ticket_activities',
            'task' => 'task_activities',
            'sprint' => 'sprint_activities',
            'user' => 'user_events',
            default => throw new RuntimeException('Unsupported activity subject type ['.$type.'].'),
        };
    }

    /** @return array<string, mixed> */
    private function decode(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }
};
