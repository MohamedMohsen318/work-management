<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class TeamKindMismatchException extends BusinessRuleException
{
    public function __construct(public readonly string $expected, public readonly string $team = '')
    {
        parent::__construct($team === ''
            ? __('workflow.team_kind_required', ['kind' => __('enums.team_kind.'.$expected)])
            : __('workflow.team_kind_wrong', ['team' => $team, 'kind' => __('enums.team_kind.'.$expected)]));
    }

    public function context(): array
    {
        return ['expected' => $this->expected, 'team' => $this->team];
    }
}
