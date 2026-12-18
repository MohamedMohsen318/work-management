<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\User;

trait ReportExportBehavior
{
    /** Writes the audit row of one finished export (see Services\Reports\Exports\ExportRunner). */
    public static function record(User $actor, string $report, string $format, int $rows, ?User $target = null, ?int $days = null): self
    {
        return self::query()->create(['user_id' => $actor->getKey(), 'target_user_id' => $target?->getKey(), 'report' => $report, 'format' => $format, 'period_days' => $days, 'row_count' => $rows]);
    }

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
