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
}
