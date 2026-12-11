<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\ActivityLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** The central, read-only view of activity_logs. */
class ActivityLogQuery
{
    public const PER_PAGE = 25;

    /** @param array<string, mixed> $filters */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return ActivityLog::query()->with('causer')
            ->when($filters['event'] ?? null, fn ($q, string $v) => $q->where('event', $v))
            ->when($filters['causer_id'] ?? null, fn ($q, $v) => $q->where('causer_id', $v))
            ->when($filters['subject_type'] ?? null, fn ($q, string $v) => $q->where('subject_type', $v))
            // The dates are Cairo days; the column is stored in the application time zone.
            ->when($filters['date_from'] ?? null, fn ($q, string $v) => $q->where('created_at', '>=', $this->day($v)->startOfDay()->setTimezone(config('app.timezone'))))
            ->when($filters['date_to'] ?? null, fn ($q, string $v) => $q->where('created_at', '<=', $this->day($v)->endOfDay()->setTimezone(config('app.timezone'))))
            ->latest('created_at')->latest('id')
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * The records the rows are about, deleted ones included, with one query per type.
     *
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<string, Collection<int, Model>> keyed by morph alias, then by id
     */
    public function subjects(Collection $logs): array
    {
        $subjects = [];

        foreach ($logs->whereNotNull('subject_type')->groupBy('subject_type') as $type => $rows) {
            $model = Relation::getMorphedModel((string) $type);

            if ($model === null) {
                continue;
            }

            $subjects[$type] = $model::query()->withoutGlobalScope(SoftDeletingScope::class)
                ->whereKey($rows->pluck('subject_id')->unique()->all())->get()->keyBy->getKey();
        }

        return $subjects;
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, AchievementReport::TIMEZONE);
    }
}
