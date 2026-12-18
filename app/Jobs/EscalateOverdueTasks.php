<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Operations\Work\TaskEscalationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Scheduled hourly: escalates overdue tasks (see TaskEscalationService for the rules). */
class EscalateOverdueTasks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function handle(TaskEscalationService $escalation): void
    {
        $escalation->run();
    }
}
