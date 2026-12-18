<?php

declare(strict_types=1);

namespace App\Enums;

enum CommentVisibility: string
{
    use HasOptions;

    case Internal = 'internal';
    case Customer = 'customer';

    public static function langKey(): string
    {
        return 'comment_visibility';
    }

    public function allowsAttachments(): bool
    {
        return $this === self::Internal;
    }

    public function isCustomer(): bool
    {
        return $this === self::Customer;
    }
}
