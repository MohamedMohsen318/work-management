<?php

declare(strict_types=1);

use App\Jobs\EscalateOverdueTasks;
use App\Jobs\EscalateOverdueTasks;
use App\Jobs\PruneReadNotifications;
use App\Jobs\SendDueReminders;
use Illuminate\Support\Facades\Schedule;

// Deliver reminders whose time has come (every minute, never two runs at once).
Schedule::job(new SendDueReminders)->everyMinute()->withoutOverlapping()->onOneServer();

// Escalate overdue tasks (see TaskEscalationService for the rules)
Schedule::job(new EscalateOverdueTasks)->hourly()->withoutOverlapping()->onOneServer();

// Escalate overdue tasks (see TaskEscalationService for the rules)
Schedule::job(new EscalateOverdueTasks)->hourly()->withoutOverlapping()->onOneServer();

// Housekeeping
Schedule::job(new PruneReadNotifications)->dailyAt('03:00')->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->daily();
