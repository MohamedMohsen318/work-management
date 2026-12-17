<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\User;
use LogicException;

/** Whose work an achievement figure covers: one employee (a report) or many (the users page). */
final readonly class AchievementScope
{
    /** @param list<int> $userIds */
    private function __construct(public array $userIds, public ?string $employeeName) {}

    public static function user(User $user): self
    {
        return new self([(int) $user->getKey()], $user->name);
    }

    /** @param  array<int, int>  $userIds */
    public static function users(array $userIds): self
    {
        return new self(array_values(array_map('intval', $userIds)), null);
    }

    public function userId(): int
    {
        if (count($this->userIds) !== 1) {
            throw new LogicException('This scope covers more than one employee.');
        }

        return $this->userIds[0];
    }
}
