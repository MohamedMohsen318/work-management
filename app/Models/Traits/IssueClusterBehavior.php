<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\ClusterStatus;

trait IssueClusterBehavior
{
    public function isResolved(): bool
    {
        return $this->status === ClusterStatus::Resolved;
    }

    public function isMerged(): bool
    {
        return $this->merged_into_cluster_id !== null;
    }
}
