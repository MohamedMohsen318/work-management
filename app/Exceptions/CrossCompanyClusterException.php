<?php

declare(strict_types=1);

namespace App\Exceptions;

/** A company ticket may not join another company's cluster (pairing 2 of the seven, paper 4.8.1). */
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
