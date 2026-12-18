<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Activity\ActivityRecorder;
use App\Enums\SprintActivityAction;
use App\Enums\SprintStatus;
use App\Models\Sprint;
use App\Services\Activity\ActivityDiff;

class SprintObserver
{
    private const AUDITED = ['name', 'goal', 'start_date', 'end_date', 'team_id'];

    public function __construct(private readonly ActivityRecorder $activity) {}

    /** Maintains the column behind the "one active sprint per team" unique index. */
    public function saving(Sprint $sprint): void
    {
        $sprint->active_team_id = $sprint->status === SprintStatus::Active ? $sprint->team_id : null;
    }

    public function created(Sprint $sprint): void
    {
        $this->activity->record($sprint, SprintActivityAction::Created, null, ['name' => $sprint->name, 'status' => $sprint->status->value]);
    }

    public function updated(Sprint $sprint): void
    {
        $changes = ActivityDiff::changes($sprint, self::AUDITED);

        if ($changes !== []) {
            $this->activity->record($sprint, SprintActivityAction::Updated, null, ['changes' => $changes]);
        }
    }

    public function deleted(Sprint $sprint): void
    {
        $this->activity->record($sprint, SprintActivityAction::Deleted, null, ['name' => $sprint->name]);
    }
}
