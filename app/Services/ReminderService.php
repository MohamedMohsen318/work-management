<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Activity\ActivityRecorder;
use App\Enums\NotificationType;
use App\Events\ReminderCreated;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\WorkItemNotification;
use App\Services\Activity\SubjectAction;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReminderService
{
    public function __construct(
        private readonly ActivityRecorder $activity,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * "Remind teammate": one reminder row per recipient.
     *
     * @param  list<int>  $recipientIds
     * @return Collection<int, Reminder>
     */
    public function create(Ticket|Task $remindable, array $recipientIds, CarbonInterface $remindAt, ?string $message, User $creator): Collection
    {
        return DB::transaction(function () use ($remindable, $recipientIds, $remindAt, $message, $creator): Collection {
            $reminders = new Collection;

            foreach (array_unique($recipientIds) as $recipientId) {
                $reminders->push($remindable->reminders()->create([
                    'user_id' => $recipientId,
                    'created_by' => $creator->getKey(),
                    'message' => $message,
                    'remind_at' => $remindAt,
                ]));
            }

            $this->activity->record($remindable, SubjectAction::of($remindable, 'reminder_created'), $creator, [
                'recipients' => $reminders->pluck('user_id')->all(), 'remind_at' => $remindAt->toIso8601String(),
            ]);

            $reminders->each(fn (Reminder $r) => ReminderCreated::dispatch($r));

            return $reminders;
        });
    }

    /**
     * Deliver every reminder whose time has come. Safe to run concurrently: a reminder is claimed with an
     * atomic UPDATE ... WHERE sent_at IS NULL so it can never be sent twice.
     */
    public function dispatchDue(): int
    {
        $sent = 0;

        Reminder::query()->due()->with(['remindable', 'recipient'])->chunkById(100, function ($reminders) use (&$sent): void {
            foreach ($reminders as $reminder) {
                $claimed = Reminder::query()->whereKey($reminder->id)->whereNull('sent_at')->update(['sent_at' => now()]);

                if ($claimed === 0 || $reminder->recipient === null || $reminder->remindable === null) {
                    continue;
                }

                $subject = $reminder->remindable;

                $this->notifications->notify([$reminder->recipient], new WorkItemNotification(
                    type: NotificationType::ReminderDue,
                    titleKey: 'notifications.reminder_due.title',
                    bodyKey: $reminder->message ? 'notifications.reminder_due.body_with_message' : 'notifications.reminder_due.body',
                    bodyParams: ['reference' => $subject->reference, 'message' => (string) $reminder->message],
                    data: ['reference' => $subject->reference, 'ref_title' => $subject->title, 'url' => $this->urlFor($subject)],
                ));

                $sent++;
            }
        });

        Log::channel('domain')->info('Due reminders dispatched', ['count' => $sent]);

        return $sent;
    }

    private function urlFor(Ticket|Task $subject): string
    {
        return $subject instanceof Ticket ? route('tickets.show', $subject) : route('tasks.show', $subject);
    }
}
