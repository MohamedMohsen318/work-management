<?php

declare(strict_types=1);

return [
    'greeting' => 'Hello :name,',
    'open' => 'Open in :app',
    'footer' => 'You are receiving this e-mail because notifications are enabled in your profile.',
    'welcome' => [
        'subject' => 'Welcome to :app',
        'line1' => 'Your account has been created. You can now sign in and start working with your team.',
        'cta' => 'Sign in',
    ],

    'ticket_resolved' => [
        'subject' => 'Your ticket :reference has been resolved',
        'greeting' => 'Hello :company,',
        'line' => 'We have resolved your ticket :reference. The details are below.',
        'reference' => 'Ticket',
        'result' => 'Result',
        'summary' => 'What we did',
        'footer' => 'If the problem comes back, reply to this message and we will reopen the ticket.',
    ],
];
