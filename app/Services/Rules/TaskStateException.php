<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class TaskStateException extends BusinessRuleException
{
    public static function notStalled(string $reference): self
    {
        return new self(__('task_area.exceptions.not_stalled', ['reference' => $reference]));
    }
}
