<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A company ticket may not join another company's cluster. */
final class CrossCompanyClusterException extends BusinessRuleException
{
    public function __construct(public readonly int $clusterId, public readonly int $ticketCompanyId, public readonly int $clusterCompanyId)
    {
        parent::__construct(__('exceptions.cross_company_cluster'));
    }

    public function context(): array
    {
        return ['cluster_id' => $this->clusterId, 'ticket_company_id' => $this->ticketCompanyId, 'cluster_company_id' => $this->clusterCompanyId];
    }
}
