<?php

declare(strict_types=1);

namespace App\Services\Rules;

/** A sprint operation was attempted while the sprint is in the wrong state (closed, not active, ...). */
final class SprintStateException extends BusinessRuleException
{
    public static function notActive(): self
    {
        return new self(__('exceptions.sprint_not_active'));
    }

    public static function closed(): self
    {
        return new self(__('exceptions.sprint_closed'));
    }

    public static function invalidDestination(): self
    {
        return new self(__('exceptions.invalid_destination'));
    }

    public static function destinationRequired(): self
    {
        return new self(__('exceptions.destination_required'));
    }
}
