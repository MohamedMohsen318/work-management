<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Mail\WorkItemNotificationMail;
use App\Models\User;
use App\Notifications\Channels\InAppChannel;
use BackedEnum;
use Illuminate\Notifications\Notification;

/**
 * One notification class for every work-item event (assigned, mentioned, status/priority changed, reminders...).
 *
 * It carries translation *keys* and parameters – never translated text – so the in-app row and the e-mail are
 * rendered in the recipient's own language (User implements HasLocalePreference).
 */
class WorkItemNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $titleParams  values may be BackedEnum instances (translated lazily via label())
     * @param  array<string, mixed>  $bodyParams
     * @param  array<string, mixed>  $data  reference, ref_title, url, subject_type, subject_id ...
     */
    public function __construct(
        public readonly NotificationType $type,
        public readonly string $titleKey,
        public readonly array $titleParams = [],
        public readonly ?string $bodyKey = null,
        public readonly array $bodyParams = [],
        public readonly array $data = [],
    ) {}

    /** @return list<class-string|string> */
    public function via(User $notifiable): array
    {
        $channels = [InAppChannel::class];

        if ($notifiable->notify_by_email) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** @return array{type: NotificationType, title: string, body: string|null, data: array<string, mixed>} */
    public function toInApp(User $notifiable): array
    {
        return [
            'type' => $this->type,
            'title' => $this->title(),
            'body' => $this->body(),
            'data' => $this->data,
        ];
    }

    public function toMail(User $notifiable): WorkItemNotificationMail
    {
        return (new WorkItemNotificationMail($this->title(), $this->body(), $this->data))->to($notifiable->email);
    }

    public function title(): string
    {
        return __($this->titleKey, $this->resolve($this->titleParams));
    }

    public function body(): ?string
    {
        return $this->bodyKey === null ? null : __($this->bodyKey, $this->resolve($this->bodyParams));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private function resolve(array $params): array
    {
        return array_map(
            static fn (mixed $value): string => $value instanceof BackedEnum && method_exists($value, 'label') ? $value->label() : (string) $value,
            $params,
        );
    }
}
