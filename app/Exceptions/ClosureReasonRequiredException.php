<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * The owner may close a ticket that still has open tasks, but not silently: the reason is required and at least ten
 * characters in both languages (paper 4.8.6). The message says how long the reason must be, never how to write it.
 */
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
