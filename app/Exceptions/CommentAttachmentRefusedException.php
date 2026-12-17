<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A file was offered to a comment that cannot hold one (paper 2.7.2). Two ways in: uploading to a customer-visible
 * comment, and flipping an internal comment that already holds files to the customer thread. The message names the
 * files, because "refused" without the names leaves the person guessing which one to remove.
 */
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
