<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery;

use App\Enums\ActivityEvent;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * In-memory sample records for the gallery. Nothing here touches the database: the models are never saved and the
 * relations the components read are set by hand, so the page runs on any environment (no factories, no Faker).
 */
final class Samples
{
    /** @return Collection<int, User> six ordinary users, ids 1..6 */
    public static function users(): Collection
    {
        return collect(range(1, 6))->map(fn (int $i): User => self::user($i, __('components_gallery.sample.name_'.$i)));
    }

    /** @return list<User> names that stress the layout: one word, extra spaces, very long, mixed scripts */
    public static function edgeUsers(): array
    {
        return [
            self::user(11, __('components_gallery.sample.name_single')),
            self::user(12, __('components_gallery.sample.name_spaced')),
            self::user(13, __('components_gallery.sample.name_long')),
            self::user(14, __('components_gallery.sample.name_mixed')),
        ];
    }

    /** @return array<int, string> id => name, as the multi-select expects */
    public static function userOptions(): array
    {
        return self::users()->mapWithKeys(fn (User $u): array => [$u->id => $u->name])->all();
    }

    /** @return Collection<int, ActivityLog> newest first, a mix of events, with and without a causer */
    public static function logs(): Collection
    {
        $users = self::users();
        $at = CarbonImmutable::parse('2026-12-08 09:30:00');

        return collect([
            self::log(1, ActivityEvent::Created, $users[0], [], $at),
            self::log(2, ActivityEvent::StatusChanged, $users[1], ['from' => 'open', 'to' => 'in_progress'], $at->addHours(2)),
            self::log(3, ActivityEvent::PriorityChanged, $users[2], ['from' => 'medium', 'to' => 'critical'], $at->addHours(5)),
            self::log(4, ActivityEvent::CommentAdded, $users[3], ['excerpt' => __('components_gallery.data.comment_excerpt')], $at->addDay()),
            self::log(5, ActivityEvent::AttachmentAdded, $users[4], ['name' => 'spec-v2.pdf'], $at->addDay()->addHours(3)),
            self::log(6, ActivityEvent::Resolved, null, ['result' => 'fixed'], $at->addDays(2)),
        ])->reverse()->values();
    }

    /** @return Collection<int, ActivityLog> */
    public static function oneLog(): Collection
    {
        return self::logs()->take(1)->values();
    }

    /** @return Collection<int, ActivityLog> a comment whose excerpt is written right-to-left and a long one */
    public static function textLogs(): Collection
    {
        $user = self::users()[0];
        $at = CarbonImmutable::parse('2026-12-09 14:05:00');

        return collect([
            self::log(7, ActivityEvent::CommentAdded, $user, ['excerpt' => __('components_gallery.data.comment_ar')], $at),
            self::log(8, ActivityEvent::CommentAdded, $user, ['excerpt' => __('components_gallery.data.comment_long')], $at->addMinutes(7)),
        ]);
    }

    private static function user(int $id, string $name): User
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'name' => $name, 'role' => UserRole::TeamMember]);

        return $user;
    }

    /** @param array<string, mixed> $properties */
    private static function log(int $id, ActivityEvent $event, ?User $causer, array $properties, CarbonImmutable $at): ActivityLog
    {
        $log = new ActivityLog;
        $log->forceFill([
            'id' => $id,
            'subject_type' => 'ticket',
            'subject_id' => 100 + $id,
            'causer_id' => $causer?->id,
            'event' => $event,
            'properties' => $properties,
            'created_at' => $at,
        ]);
        $log->setRelation('causer', $causer);

        return $log;
    }
}
