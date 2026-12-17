<?php

declare(strict_types=1);

return [
    'card' => [
        'copied' => 'Copied',
        'copy' => 'Copy link',
        'create' => 'Create share link',
        'default_expiry' => 'Leave the date empty and the link lasts :days days.',
        'ends_with' => 'The current link ends with :hint.',
        'expired' => 'This link has expired. Create a new one to share again.',
        'expires_label' => 'Link expires on (optional)',
        'hint' => 'A read-only summary that anyone with the link can open without signing in. Internal details, comments and files are never shown.',
        'language_note' => 'The page opens in :language.',
        'needs_reissue' => 'The previous link was retired when this version was deployed. Create a new one and send it to the client.',
        'never_expires_label' => 'The link never expires (owner only)',
        'no_expiry' => 'The link does not expire.',
        'not_shared' => 'This ticket is not shared.',
        'open' => 'Open page',
        'regenerate' => 'Create a new link',
        'regenerate_hint' => 'A new link stops the previous one from working.',
        'revoke' => 'Stop sharing',
        'revoke_confirm' => 'Stop sharing? The current link will stop working immediately.',
        'show_once_expires' => 'Valid until :date.',
        'show_once_hint' => 'This is the only time the link is shown. Only its hash is stored, so it cannot be shown again: if it is lost, create a new one.',
        'show_once_never_expires' => 'The link does not expire.',
        'show_once_title' => 'Copy this link now',
        'title' => 'Share with the client',
        'valid_until' => 'Valid until :date.',
    ],
    'flash' => [
        'created' => 'Share link created.',
        'revoked' => 'Sharing stopped. The link no longer works.',
    ],
    'customer' => [
        'message' => 'Hello, the previous link to follow this ticket has been retired for security. Here is the new one: :url. It expires on :date.',
        'message_no_expiry' => 'Hello, the previous link to follow this ticket has been retired for security. Here is the new one: :url.',
    ],
    'messages' => [
        'expires_at.after_or_equal' => 'The expiry date cannot be in the past.',
        'expires_at.date_format' => 'Choose a valid date.',
        'never_expires_owner_only' => 'Only the owner can create a link with no expiry date.',
    ],
    'public' => [
        'created' => 'Created',
        'description' => 'Description',
        'footer' => 'Read-only summary shared by :app.',
        'resolution' => 'Resolution',
        'resolved_on' => 'Resolved on',
        'result' => 'Result',
        'summary' => 'Summary',
        'target_date' => 'Target date',
        'updated' => 'Last updated',
        'valid_until' => 'This link is valid until :date.',
    ],
];
