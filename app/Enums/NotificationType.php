<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum NotificationType: string
{
    use HasOptions;

    case Assigned = 'assigned';
    case Mentioned = 'mentioned';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';
    case ReminderCreated = 'reminder_created';
    case ReminderDue = 'reminder_due';
    case SprintCompleted = 'sprint_completed';

    public static function langKey(): string
    {
        return 'notification_type';
    }

    /** Lucide icon name used by the UI. */
    public function icon(): string
    {
        return match ($this) {
            self::Assigned => 'user',
            self::Mentioned => 'at-sign',
            self::StatusChanged => 'arrow-left-right',
            self::PriorityChanged => 'flag',
            self::ReminderCreated, self::ReminderDue => 'calendar',
            self::SprintCompleted => 'check-circle',
        };
    }
}
