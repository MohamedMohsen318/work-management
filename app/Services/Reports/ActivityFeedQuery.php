<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The read side of the activity page (architecture paper 2.6.1): the four tables are one stream, newest first, with
 * one query per table unioned in SQL so the page can filter and paginate across all of them.
 *
 * The rows are plain objects: subject_type, subject_id, id, actor_id, action, meta, created_at. Two rows from different
 * tables can share an id, so a row is identified by its type and its id together.
 */
class ActivityFeedQuery
{
    public const PER_PAGE = 25;

    /** table => the column holding the subject id. */
    public const TABLES = [
        'ticket' => ['ticket_activities', 'ticket_id'],
        'task' => ['task_activities', 'task_id'],
        'sprint' => ['sprint_activities', 'sprint_id'],
        'user' => ['user_events', 'user_id'],
    ];

    /** @param array<string, mixed> $filters */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $union = null;

        foreach (self::TABLES as $type => [$table, $column]) {
            if (isset($filters['subject_type']) && $filters['subject_type'] !== $type) {
                continue;
            }

            if (! Schema::hasTable($table)) {
                continue;
            }

            $part = DB::table($table)
                ->selectRaw('? as subject_type', [$type])
                ->selectRaw($column.' as subject_id')
                ->addSelect(['id', 'actor_id', 'action', 'meta', 'created_at'])
                ->when($filters['event'] ?? null, fn ($q, string $v) => $q->where('action', $v))
                ->when($filters['causer_id'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
                // The dates are Cairo days; the column is stored in the application time zone.
                ->when($filters['date_from'] ?? null, fn ($q, string $v) => $q->where('created_at', '>=', $this->day($v)->startOfDay()->setTimezone(config('app.timezone'))))
                ->when($filters['date_to'] ?? null, fn ($q, string $v) => $q->where('created_at', '<=', $this->day($v)->endOfDay()->setTimezone(config('app.timezone'))));

            $union = $union === null ? $part : $union->unionAll($part);
        }

        if ($union === null) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE);
        }

        return DB::query()->fromSub($union, 'feed')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * The records the rows are about, deleted ones included, with one query per type.
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, Collection<int, Model>> keyed by subject type, then by id
     */
    public function subjects(Collection $rows): array
    {
        $subjects = [];

        foreach ($rows->groupBy('subject_type') as $type => $group) {
            $class = match ($type) {
                'ticket' => Ticket::class,
                'task' => Task::class,
                'sprint' => Sprint::class,
                'user' => User::class,
                default => null,
            };

            if ($class === null) {
                continue;
            }

            /** @var Collection<int, Model> $found one row per id, of the type that owns this table */
            $found = $class::query()->withoutGlobalScope(SoftDeletingScope::class)
                ->whereKey($group->pluck('subject_id')->unique()->all())->get()->keyBy->getKey();

            $subjects[$type] = $found;
        }

        return $subjects;
    }

    /**
     * The actors of the rows, deleted ones included.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, string>
     */
    public function actors(Collection $rows): Collection
    {
        return User::query()->withTrashed()->whereKey($rows->pluck('actor_id')->filter()->unique()->all())->pluck('name', 'id');
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, AchievementReport::TIMEZONE);
    }
}
