<?php

declare(strict_types=1);

use App\Jobs\EscalateOverdueTasks;
use App\Jobs\PruneReadNotifications;
use App\Jobs\SendDueReminders;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new SendDueReminders)->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::job(new EscalateOverdueTasks)->hourly()->withoutOverlapping()->onOneServer();

Schedule::job(new PruneReadNotifications)->dailyAt('03:00')->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->daily();
