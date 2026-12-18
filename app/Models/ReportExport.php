<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\ReportExportBehavior;
use Illuminate\Database\Eloquent\Model;

/** Who exported which report. */
class ReportExport extends Model
{
    use ReportExportBehavior;

    protected $fillable = [
        'user_id',
        'target_user_id',
        'report',
        'format',
        'period_days',
        'row_count',
    ];

    protected $casts = [
        'period_days' => 'integer',
        'row_count' => 'integer',
    ];
}
