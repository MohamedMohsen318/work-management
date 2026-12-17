<?php

declare(strict_types=1);

namespace App\Models\Traits;

/** Derived state of one sprint, so no view or service has to repeat the rule. */
trait SprintState
{
    public function durationInDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }
}
