<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A company operation was attempted while a rule about it says no. */
final class CompanyRuleException extends BusinessRuleException
{
    public static function hasLiveTickets(int $count): self
    {
        return new self(__('exceptions.company_has_tickets', ['count' => $count]));
    }

    public static function mergeIntoSelf(): self
    {
        return new self(__('exceptions.company_merge_same'));
    }

    public static function nameTaken(): self
    {
        return new self(__('exceptions.company_name_taken'));
    }

    public static function slugTaken(): self
    {
        return new self(__('exceptions.company_slug_taken'));
    }
}
