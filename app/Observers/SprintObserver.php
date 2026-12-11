<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ActivityEvent;
use App\Enums\SprintStatus;
use App\Models\Sprint;
use App\Services\ActivityLogService;

class SprintObserver
{
    private const AUDITED = ['name', 'goal', 'start_date', 'end_date', 'team_id'];

    public function __construct(private readonly ActivityLogService $activity) {}

    /** Maintains the column behind the "one active sprint per team" unique index. */
    public function saving(Sprint $sprint): void
    {
        $sprint->active_team_id = $sprint->status === SprintStatus::Active ? $sprint->team_id : null;
    }

    public function created(Sprint $sprint): void
    {
        $this->activity->log($sprint, ActivityEvent::Created, ['name' => $sprint->name, 'status' => $sprint->status->value]);
    }

    public function updated(Sprint $sprint): void
    {
        $this->activity->logChanges($sprint, self::AUDITED);
    }

    public function deleted(Sprint $sprint): void
    {
        $this->activity->log($sprint, ActivityEvent::Deleted, ['name' => $sprint->name]);
    }
}
