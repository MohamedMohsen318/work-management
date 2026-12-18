<?php

declare(strict_types=1);

namespace App\Services\Rules;

use App\Models\Sprint;

final class ActiveSprintExistsException extends BusinessRuleException
{
    public function __construct(public readonly int $teamId, public readonly ?Sprint $existing = null)
    {
        parent::__construct(__('exceptions.active_sprint_exists'));
    }

    public function context(): array
    {
        return ['team_id' => $this->teamId, 'existing_sprint_id' => $this->existing?->id];
    }
}
