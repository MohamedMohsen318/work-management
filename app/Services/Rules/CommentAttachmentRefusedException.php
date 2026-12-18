<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class CommentAttachmentRefusedException extends BusinessRuleException
{
    /** @param list<string> $names */
    public static function customerVisible(array $names): self
    {
        return new self(__('comment_attachments.customer_comment', ['files' => implode(', ', $names)]));
    }

    /** @param list<string> $names */
    public static function holdsFiles(array $names): self
    {
        return new self(__('comment_attachments.holds_files', ['files' => implode(', ', $names)]));
    }
}
