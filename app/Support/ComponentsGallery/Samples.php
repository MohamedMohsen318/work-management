<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery;

use App\Enums\ActivityEvent;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TaskInsightService;
use App\Services\TicketInsightService;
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

    /**
     * The five numbers the two counter cards read ($stats): what TaskInsightService::backlogCard() and
     * TicketInsightService::openCard() return.
     *
     * @return array{total:int,critical:int,unassigned:int,overdue:int,drafts:int}
     */
    public static function counterStats(): array
    {
        return ['total' => 18, 'critical' => 3, 'unassigned' => 5, 'overdue' => 2, 'drafts' => 4];
    }

    /** A counter card with nothing to count. @return array{total:int,critical:int,unassigned:int,overdue:int,drafts:int} */
    public static function emptyCounterStats(): array
    {
        return ['total' => 0, 'critical' => 0, 'unassigned' => 0, 'overdue' => 0, 'drafts' => 0];
    }

    /** @return array{total:int,critical:int,unassigned:int,overdue:int,drafts:int} four-digit counts */
    public static function largeCounterStats(): array
    {
        return ['total' => 1280, 'critical' => 46, 'unassigned' => 212, 'overdue' => 97, 'drafts' => 33];
    }

    /**
     * The shape TaskInsightService::health() and TicketInsightService::health() return ($health).
     *
     * @return array{on_time:int,soon:int,overdue:int,no_deadline:int,total:int,overdue_percent:int,level:string,long_stalled:int}
     */
    public static function healthyHealth(): array
    {
        return ['on_time' => 12, 'soon' => 4, 'overdue' => 1, 'no_deadline' => 3, 'total' => 20, 'overdue_percent' => 6, 'level' => 'healthy', 'long_stalled' => 0];
    }

    /** @return array{on_time:int,soon:int,overdue:int,no_deadline:int,total:int,overdue_percent:int,level:string,long_stalled:int} */
    public static function emptyHealth(): array
    {
        return ['on_time' => 0, 'soon' => 0, 'overdue' => 0, 'no_deadline' => 0, 'total' => 0, 'overdue_percent' => 0, 'level' => 'healthy', 'long_stalled' => 0];
    }

    /** @return array{on_time:int,soon:int,overdue:int,no_deadline:int,total:int,overdue_percent:int,level:string,long_stalled:int} */
    public static function atRiskHealth(): array
    {
        return ['on_time' => 6, 'soon' => 3, 'overdue' => 5, 'no_deadline' => 2, 'total' => 16, 'overdue_percent' => 36, 'level' => 'at_risk', 'long_stalled' => 2];
    }

    /**
     * The three thresholds both health cards print, taken from the services so the gallery follows them.
     *
     * @return array{soonDays:int,riskPercent:int,stalledDays:int}
     */
    public static function thresholds(string $service): array
    {
        return match ($service) {
            'tasks' => ['soonDays' => TaskInsightService::SOON_DAYS, 'riskPercent' => TaskInsightService::AT_RISK_OVERDUE_PERCENT, 'stalledDays' => TaskInsightService::LONG_STALLED_DAYS],
            'tickets' => ['soonDays' => TicketInsightService::SOON_DAYS, 'riskPercent' => TicketInsightService::AT_RISK_OVERDUE_PERCENT, 'stalledDays' => TicketInsightService::LONG_STALLED_DAYS],
            default => throw new \InvalidArgumentException('Unknown health-card scope: '.$service),
        };
    }

    /**
     * Unsaved tickets for the countdown, dated relative to now so the states stay true on any day.
     *
     * @return array{overdue:Ticket,soon:Ticket,on_time:Ticket,date_only:Ticket,resolved:Ticket,draft:Ticket}
     */
    public static function countdownTickets(): array
    {
        return [
            'overdue' => self::ticket(21, TicketStatus::InProgress, now()->subDays(2)->setTime(10, 0)),
            'soon' => self::ticket(22, TicketStatus::Open, now()->addDay()->setTime(17, 30)),
            'on_time' => self::ticket(23, TicketStatus::Open, now()->addDays(20)->setTime(9, 0)),
            'date_only' => self::ticket(24, TicketStatus::WaitingForOperations, now()->addDays(2)->startOfDay()),
            'resolved' => self::ticket(25, TicketStatus::Resolved, now()->subDay()->setTime(12, 0)),
            'draft' => self::ticket(26, TicketStatus::Draft, now()->addDays(4)->setTime(12, 0)),
        ];
    }

    private static function ticket(int $id, TicketStatus $status, \DateTimeInterface $due): Ticket
    {
        $ticket = new Ticket;
        $ticket->forceFill(['id' => $id, 'status' => $status, 'due_date' => $due]);

        return $ticket;
    }

    private static function user(int $id, string $name): User
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'name' => $name, 'role' => UserRole::TechnicalTeamMember]);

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
