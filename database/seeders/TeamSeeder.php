<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Team;
use App\Support\TeamKindMap;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The nine teams of the target architecture (document 2.8): the seven that existed before, classified, and two
 * operations teams so that operations is not a single team. A team's kind is what a user's role has to agree with.
 */
class TeamSeeder extends Seeder
{
    public const NAMES = [
        'Platform Engineering',
        'Integrations',
        'Product',
        'Customer Success',
        'Analytics',
        'QA',
        'Store Operations',
        'Support Desk',
        'Client Onboarding',
    ];

    /** @var array<string, string> */
    private const DESCRIPTIONS = [
        'Platform Engineering' => 'The core platform: tickets, tasks, sprints and the services behind them.',
        'Integrations' => 'Partner and channel integrations, and the incidents they cause.',
        'Product' => 'Product work: features, enhancements and the backlog.',
        'Customer Success' => 'Customer contact, follow-up and the customer-facing side of a ticket.',
        'Analytics' => 'Reporting, data quality and the numbers the reports are built from.',
        'QA' => 'Testing, reproductions and the defects that come out of them.',
        'Store Operations' => 'Day-to-day store operations and the tickets they raise.',
        'Support Desk' => 'First line: intake, triage and the customer update while a ticket is open.',
        'Client Onboarding' => 'New companies, their contacts and their first tickets.',
    ];

    public function run(): void
    {
        foreach (self::NAMES as $name) {
            $kind = TeamKindMap::kindFor($name);

            if ($kind === null) {
                throw new \RuntimeException('TeamSeeder: '.$name.' has no kind in App\Support\TeamKindMap. The two lists have to name the same teams.');
            }

            Team::query()->updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name,
                'kind' => $kind,
                'description' => self::DESCRIPTIONS[$name],
            ]);
        }
    }
}
