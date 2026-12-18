<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A task would end up with more attachments (or more bytes) than TaskAttachmentGuard allows. */
final class TaskAttachmentLimitException extends BusinessRuleException
{
    public static function tooMany(string $reference, int $max, int $existing): self
    {
        return new self(__('task_attachments.too_many', ['reference' => $reference, 'max' => $max, 'existing' => $existing]));
    }

    public static function tooBig(string $reference, int $maxMb, float $usedMb): self
    {
        return new self(__('task_attachments.too_big', ['reference' => $reference, 'max' => $maxMb, 'used' => number_format($usedMb, 1)]));
    }
}
