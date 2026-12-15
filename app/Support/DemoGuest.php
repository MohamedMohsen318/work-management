<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/** The read-only visitor account of the public demo, recognised by its configured e-mail address. */
final class DemoGuest
{
    public static function email(): string
    {
        return strtolower((string) config('demo_guest.email'));
    }

    public static function isEmail(mixed $email): bool
    {
        return is_string($email) && strtolower(trim($email)) === self::email();
    }

    public static function is(?User $user): bool
    {
        return $user !== null && self::isEmail($user->email);
    }
}
