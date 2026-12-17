<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Every audited action in the system. Stored in activity_logs.event. */
enum ActivityEvent: string
{
    use HasOptions;

    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';
    case Resolved = 'resolved';
    case Reopened = 'reopened';
    case AssigneesChanged = 'assignees_changed';
    case FollowerAdded = 'follower_added';
    case FollowerRemoved = 'follower_removed';
    case CommentAdded = 'comment_added';
    case AttachmentAdded = 'attachment_added';
    case AttachmentRemoved = 'attachment_removed';
    case LinkAdded = 'link_added';
    case LinkRemoved = 'link_removed';
    case ChecklistUpdated = 'checklist_updated';
    case ReminderCreated = 'reminder_created';
    case MovedToSprint = 'moved_to_sprint';
    case MovedToBacklog = 'moved_to_backlog';
    case SprintCompleted = 'sprint_completed';
    case SprintActivated = 'sprint_activated';
    case SprintCancelled = 'sprint_cancelled';
    case TaskCompleted = 'task_completed';
    case RoleChanged = 'role_changed';
    /** Phase 1: a ticket moved to another company, or to or from the general ticket (document 2.5). */
    case CompanyChanged = 'company_changed';
    /** Phase 3: the client link was created, replaced or revoked (6.2, G-2). The token is never part of the row. */
    case ShareCreated = 'share_created';
    case ShareRotated = 'share_rotated';
    case ShareRevoked = 'share_revoked';

    public static function langKey(): string
    {
        return 'activity_event';
    }

    public function icon(): string
    {
        return match ($this) {
            self::Created => 'plus-circle',
            self::StatusChanged => 'arrow-left-right',
            self::Resolved, self::TaskCompleted, self::SprintCompleted => 'check-circle',
            self::CommentAdded => 'message-circle',
            self::AssigneesChanged, self::FollowerAdded, self::FollowerRemoved => 'users',
            self::AttachmentAdded, self::AttachmentRemoved => 'file',
            self::LinkAdded, self::LinkRemoved, self::ShareCreated, self::ShareRotated => 'external-link',
            self::ReminderCreated => 'bell',
            self::PriorityChanged => 'flag',
            default => 'pencil',
        };
    }
}
