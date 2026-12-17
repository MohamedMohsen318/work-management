<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Who a ticket comment is for (paper 2.7.1). A task comment has no visibility: a task is internal work by definition,
 * and a column that can hold only one value is a lie.
 *
 * The customer thread is stored, never emailed: the resolution mail is the product's only outbound message.
 */
enum CommentVisibility: string
{
    use HasOptions;

    case Internal = 'internal';
    case Customer = 'customer';

    public static function langKey(): string
    {
        return 'comment_visibility';
    }

    /** A comment the customer may read carries no files: there is no token-scoped download route. */
    public function allowsAttachments(): bool
    {
        return $this === self::Internal;
    }

    public function isCustomer(): bool
    {
        return $this === self::Customer;
    }
}
