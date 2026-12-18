<?php

declare(strict_types=1);

// read-only visitor account for a public demo (removed; see the decisions in docs/status.md)
return [
    // the account is recognised by this address, whether or not it exists yet: fail closed
    'email' => env('DEMO_GUEST_EMAIL') ?: 'visitor@workmangment.test',

    // never write a value here: it comes from the environment of the demo server only
    'password' => env('DEMO_GUEST_PASSWORD'),
];
