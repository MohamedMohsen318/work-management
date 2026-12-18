<?php

declare(strict_types=1);

namespace App\Enums;

enum TaskActivityAction: string
{
    use HasOptions;

    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';
    case AssigneesChanged = 'assignees_changed';
    case MovedToSprint = 'moved_to_sprint';
    case MovedToBacklog = 'moved_to_backlog';
    case SprintCompleted = 'sprint_completed';
    case Completed = 'completed';
    case Blocked = 'blocked';
    case Unblocked = 'unblocked';
    case ChecklistUpdated = 'checklist_updated';

    case CommentAdded = 'comment_added';
    case AttachmentAdded = 'attachment_added';
    case AttachmentRemoved = 'attachment_removed';
    case LinkAdded = 'link_added';
    case LinkRemoved = 'link_removed';
    case ReminderCreated = 'reminder_created';
    case CarriedOver = 'carried_over';
    case Reopened = 'reopened';

    public static function langKey(): string
    {
        return 'activity_action';
    }

    public function carriesStatus(): bool
    {
        return in_array($this, [self::StatusChanged, self::Completed, self::Blocked, self::Unblocked, self::Reopened], true);
    }
}
