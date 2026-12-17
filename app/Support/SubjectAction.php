<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\SprintActivityAction;
use App\Enums\TaskActivityAction;
use App\Enums\TicketActivityAction;
use App\Enums\UserEventAction;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * The action enum a polymorphic service means, named by its value once (paper 2.6.1): an attachment added to a ticket
 * and to a task are the same word in two tables, and the service that serves both should not have to say which.
 */
final class SubjectAction
{
    public static function of(Model $subject, string $value): BackedEnum
    {
        return match (true) {
            $subject instanceof Task => TaskActivityAction::from($value),
            $subject instanceof Sprint => SprintActivityAction::from($value),
            $subject instanceof User => UserEventAction::from($value),
            default => TicketActivityAction::from($value),
        };
    }
}
