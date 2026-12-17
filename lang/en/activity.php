<?php

declare(strict_types=1);

// Audit-trail sentences. Placeholders: :user :from :to :result :excerpt :name :added :removed :sprint :fields :completed :unfinished

return [
    'system' => 'System',
    'created' => ':user created this item',
    'updated' => ':user updated :fields',
    'deleted' => ':user deleted this item',
    'status_changed' => ':user changed the status from :from to :to',
    'priority_changed' => ':user changed the priority from :from to :to',
    'resolved' => ':user resolved the ticket (:result)',
    'reopened' => ':user reopened the ticket',
    'assignees_changed' => ':user updated assignees (added: :added · removed: :removed)',
    'follower_added' => ':user updated followers (added: :added · removed: :removed)',
    'follower_removed' => ':user updated followers (removed: :removed)',
    'comment_added' => ':user commented: :excerpt',
    'attachment_added' => ':user attached :name',
    'attachment_removed' => ':user removed the attachment :name',
    'link_added' => ':user added the link :name',
    'link_removed' => ':user removed the link :name',
    'checklist_updated' => ':user updated the checklist',
    'reminder_created' => ':user created a reminder',
    'moved_to_sprint' => ':user moved the task to :sprint',
    'moved_to_backlog' => ':user returned the task to the backlog',
    'sprint_completed' => ':user completed the sprint (:completed done, :unfinished carried over)',
    'sprint_activated' => ':user activated the sprint',
    'sprint_cancelled' => ':user cancelled the sprint',
    'task_completed' => ':user completed the task',
    'role_changed' => ':user changed the role from :from to :to',
    'company_changed' => ':user changed the company to :name',
    'share_created' => ':user created a client share link',
    'share_rotated' => ':user replaced the client share link',
    'share_revoked' => ':user revoked the client share link',
];
