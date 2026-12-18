<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class ClosureReasonRequiredException extends BusinessRuleException
{
    public function __construct(public readonly int $minimum, public readonly bool $missing)
    {
        parent::__construct(__($missing ? 'workflow.closure_reason_missing' : 'workflow.closure_reason_too_short', ['min' => $minimum]));
    }

    public function context(): array
    {
        return ['minimum' => $this->minimum, 'missing' => $this->missing];
    }
}
