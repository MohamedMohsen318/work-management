<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketActivityAction: string
{
    use HasOptions;

    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case StatusChanged = 'status_changed';
    case PriorityChanged = 'priority_changed';
    case Resolved = 'resolved';
    case Reopened = 'reopened';
    case Archived = 'archived';
    case Unarchived = 'unarchived';
    case Published = 'published';
    case Reclassified = 'reclassified';
    case AssigneesChanged = 'assignees_changed';
    case FollowerAdded = 'follower_added';
    case FollowerRemoved = 'follower_removed';

    case CommentAdded = 'comment_added';
    case CommentVisibilityChanged = 'comment_visibility_changed';
    case AttachmentAdded = 'attachment_added';
    case AttachmentRemoved = 'attachment_removed';
    case LinkAdded = 'link_added';
    case LinkRemoved = 'link_removed';
    case ReminderCreated = 'reminder_created';
    case TaskLinked = 'task_linked';
    case TaskUnlinked = 'task_unlinked';
    case CompanyChanged = 'company_changed';
    case TeamChanged = 'team_changed';
    case ClusterLinked = 'cluster_linked';
    case ClusterUnlinked = 'cluster_unlinked';
    case CustomerNotified = 'customer_notified';
    case ShareCreated = 'share_created';
    case ShareRotated = 'share_rotated';
    case ShareRevoked = 'share_revoked';
    case ClosedWithOpenTasks = 'closed_with_open_tasks';

    public static function langKey(): string
    {
        return 'activity_action';
    }

    public function carriesStatus(): bool
    {
        return in_array($this, [self::StatusChanged, self::Resolved, self::Reopened], true);
    }
}
