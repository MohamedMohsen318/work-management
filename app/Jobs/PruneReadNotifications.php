<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Daily housekeeping: remove notifications that were read a long time ago. */
class PruneReadNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $days = 60) {}

    public function handle(NotificationService $notifications): void
    {
        $deleted = $notifications->pruneRead($this->days);

        Log::channel('domain')->info('Old notifications pruned', ['deleted' => $deleted, 'older_than_days' => $this->days]);
    }
}
