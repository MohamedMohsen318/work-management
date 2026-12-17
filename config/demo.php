<?php

declare(strict_types=1);

// Public demo switches. DEMO_ACCOUNTS shows the per-role logins. No password is written here and no administrator is
// ever published.
//
// The read-only visitor card is gone with the customer accounts (phase 2, document 3.1). The flag stays, hard false,
// so the card cannot come back by setting an environment variable and so nothing reads a missing key: there is no role
// left to create the visitor with, and the visitor is rebuilt as demo data in phase 8.
return [
    // published accounts need both the flag and a password from the environment
    'enabled' => (bool) env('DEMO_ACCOUNTS', false) && filled(env('DEMO_ACCOUNTS_PASSWORD')),

    'guest_enabled' => false,

    'password' => env('DEMO_ACCOUNTS_PASSWORD'),

    // private password of the seeded accounts that are not published (local work); empty = random
    'seed_password' => env('SEED_PASSWORD'),

    'accounts' => [
        ['role' => 'technical_team_manager', 'email' => 'pm@workmangment.test'],
        ['role' => 'operations_team_member', 'email' => 'maria@workmangment.test'],
    ],
];
