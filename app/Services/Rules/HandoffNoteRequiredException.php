<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A handoff to technical needs its handoff comment, a return needs its reason (step 4 and 4.5). */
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
