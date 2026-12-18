<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A general ticket (no company) may not join a company's cluster. */
final class GeneralTicketClusterException extends BusinessRuleException
{
    public function __construct(public readonly int $clusterId)
    {
        parent::__construct(__('exceptions.general_ticket_cluster'));
    }

    public function context(): array
    {
        return ['cluster_id' => $this->clusterId];
    }
}
