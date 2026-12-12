<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SprintStatus;
use App\Models\Sprint;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class SprintSeeder extends Seeder
{
    public function run(): void
    {
        $creator = User::query()->where('email', 'pm@workmangment.test')->firstOrFail();
        $monday = now()->startOfWeek();

        // Platform Engineering: two finished sprints, the active one and the next one.
        $platform = Team::query()->where('name', 'Platform Engineering')->firstOrFail();
        $this->make($platform, 'Sprint 22', SprintStatus::Completed, $monday->copy()->subWeeks(6), $creator, 'Stabilise the payment gateway and clear the support backlog.');
        $this->make($platform, 'Sprint 23', SprintStatus::Completed, $monday->copy()->subWeeks(4), $creator, 'Deliver SSO and reduce API timeouts across reporting.');
        $this->make($platform, 'Sprint 24', SprintStatus::Active, $monday->copy()->subWeeks(2), $creator, 'Deliver core platform improvements, stability, and reduce support load.');
        $this->make($platform, 'Sprint 25', SprintStatus::Planned, $monday->copy(), $creator, 'Audit logging, bulk operations and sprint reporting.');

        // One active sprint for a few other teams.
        foreach (['Integrations' => 'Sprint 12', 'Product' => 'Sprint 8', 'Store Operations' => 'SPR-42 – New Store Onboarding'] as $team => $name) {
            $this->make(Team::query()->where('name', $team)->firstOrFail(), $name, SprintStatus::Active, $monday->copy()->subWeek(), $creator, 'Onboard 5 new stores and improve approval cycle time.');
        }
    }

    private function make(Team $team, string $name, SprintStatus $status, Carbon $start, User $creator, string $goal): Sprint
    {
        return Sprint::query()->updateOrCreate(['team_id' => $team->id, 'name' => $name], [
            'goal' => $goal,
            'status' => $status,
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays(13)->toDateString(),
            'created_by' => $creator->id,
            'completed_at' => $status === SprintStatus::Completed ? $start->copy()->addDays(13) : null,
        ]);
    }
}
