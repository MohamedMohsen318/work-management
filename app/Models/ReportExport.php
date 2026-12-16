<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who exported which report. */
class ReportExport extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['user_id', 'target_user_id', 'report', 'format', 'period_days', 'row_count'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['period_days' => 'integer', 'row_count' => 'integer'];
    }

    /** Writes the audit row of one finished export (see Services\Reports\Exports\ExportRunner). */
    public static function record(User $actor, string $report, string $format, int $rows, ?User $target = null, ?int $days = null): self
    {
        return self::query()->create([
            'user_id' => $actor->getKey(),
            'target_user_id' => $target?->getKey(),
            'report' => $report,
            'format' => $format,
            'period_days' => $days,
            'row_count' => $rows,
        ]);
    }
}
