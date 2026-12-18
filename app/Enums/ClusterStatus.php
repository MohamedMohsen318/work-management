<?php

declare(strict_types=1);

namespace App\Enums;

enum ClusterStatus: string
{
    use HasOptions;

    case Open = 'open';
    case Monitoring = 'monitoring';
    case Resolved = 'resolved';

    public static function langKey(): string
    {
        return 'cluster_status';
    }

    public const MERGED_ROOT_CAUSE = 'merged';
}
