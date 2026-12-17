<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The read-only visitor of the public demo.
 *
 * It was built on the read-only customer role, and phase 2 removes that role together with the customer accounts
 * (document 3.1). The owner's decision is that the visitor goes with it and phase 8 rebuilds the demo data, so this seeder refuses
 * on purpose: it is the end state of this phase, not a gap in it. Creating the account with any of the five roles would
 * give a public visitor rights it was never meant to have, and config('demo.guest_enabled') is hard false so the login
 * page does not advertise it either.
 */
class DemoGuestSeeder extends Seeder
{
    public function run(): void
    {
        throw new \RuntimeException(
            'DemoGuestSeeder: the read-only demo visitor was built on the customer role, which phase 2 removed with the '
            .'customer accounts. The visitor is gone by decision and phase 8 rebuilds the demo data. Nothing was seeded.',
        );
    }
}
