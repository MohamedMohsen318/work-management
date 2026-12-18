<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class TeamMismatchException extends BusinessRuleException
{
    public function __construct(public readonly string $reference)
    {
        parent::__construct(__('exceptions.team_mismatch', ['reference' => $reference]));
    }

    public function context(): array
    {
        return ['reference' => $this->reference];
    }
}
