<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class HandoffNoteRequiredException extends BusinessRuleException
{
    public function __construct(public readonly string $direction)
    {
        parent::__construct(__('workflow.note_required.'.$direction));
    }

    public function context(): array
    {
        return ['direction' => $this->direction];
    }
}
