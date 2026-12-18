<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A task operation was attempted while the task is in the wrong state. */
final class TaskStateException extends BusinessRuleException
{
    /** Only a blocked task that sits inside a sprint is "stalled". */
    public static function notStalled(string $reference): self
    {
        return new self(__('task_area.exceptions.not_stalled', ['reference' => $reference]));
    }
}
