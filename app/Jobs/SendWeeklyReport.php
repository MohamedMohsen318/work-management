<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\UserRole;
use App\Mail\WeeklyReportMail;
use App\Models\User;
use App\Services\Reports\WeeklySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Weekly summary for the active admins who accept email, each in their own language. */
class SendWeeklyReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** One attempt only: a retry would email again the people who already got it. */
    public int $tries = 1;

    public function handle(WeeklySummary $weekly): void
    {
        $admins = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('is_active', true)
            ->where('notify_by_email', true)
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        $summary = $weekly->build();

        foreach ($admins as $admin) {
            Mail::to($admin)->send(new WeeklyReportMail($admin->name, $summary));
        }

        Log::channel('domain')->info('Weekly report queued', ['recipients' => $admins->count()]);
    }
}
