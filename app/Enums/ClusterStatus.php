<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The three states of a recurrence cluster (paper 4.8.2). Closing a cluster never closes, reopens or blocks a ticket:
 * a resolved cluster that still holds open tickets is a normal state, and the tickets keep their own statuses.
 */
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

    /** The root_cause a company merge writes on a cluster it folded into a survivor. */
    public const MERGED_ROOT_CAUSE = 'merged';
}
