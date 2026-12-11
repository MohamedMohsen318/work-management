<?php

declare(strict_types=1);

return [
    'cards' => [
        'draft' => 'My drafts',
        'draft_hint' => 'Saved, not published yet',
        'archived' => 'Archived',
        'archived_hint' => 'Resolved tickets put away',
    ],
    'actions' => [
        'save_draft' => 'Save as draft',
        'publish' => 'Publish',
        'archive' => 'Archive',
        'unarchive' => 'Restore',
    ],
    'flash' => [
        'draft_saved' => 'Draft :reference saved. Nobody else can see it until you publish it.',
    ],
    'not_ready' => 'This draft is not ready to publish: :missing.',
    'missing' => [
        'description' => 'add a description',
        'due_date' => 'set a due date',
        'due_date_past' => 'the due date has already passed',
        'assignees' => 'assign at least one person',
    ],
];
