<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketShareService
{
    public const TOKEN_LENGTH = 48;

    public const TOKEN_PATTERN = '[A-Za-z0-9]{48}';

    public const HINT_LENGTH = 6;

    public const DEFAULT_EXPIRY_DAYS = 90;

    public function __construct(private readonly ActivityRecorder $recorder) {}

    public function share(Ticket $ticket, ?CarbonInterface $expiresOn, string $locale, ?User $actor = null, bool $neverExpires = false): ShareLink
    {
        $token = Str::random(self::TOKEN_LENGTH);

        return DB::transaction(function () use ($ticket, $expiresOn, $locale, $actor, $neverExpires, $token): ShareLink {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $replaced = $locked->share_token_hash !== null;
            $expiresAt = $this->expiryFor($expiresOn, $neverExpires);

            $this->write($locked, [
                'share_token_hash' => self::hash($token),
                'share_token_hint' => substr($token, -self::HINT_LENGTH),
                'share_expires_at' => $expiresAt,
                'share_locale' => $this->supportedLocale($locale),
            ]);

            $this->recorder->record($locked, $replaced ? TicketActivityAction::ShareRotated : TicketActivityAction::ShareCreated, $actor, [
                'expires_at' => $expiresAt?->toIso8601String(),
                'hint' => substr($token, -self::HINT_LENGTH),
            ]);

            return new ShareLink($locked->refresh(), $token, $expiresAt);
        });
    }

    public function revoke(Ticket $ticket, ?User $actor = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $actor): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            if ($locked->share_token_hash === null && $locked->share_expires_at === null && $locked->share_locale === null) {
                return $locked->refresh();
            }

            $hint = $locked->share_token_hint;

            $this->write($locked, [
                'share_token_hash' => null,
                'share_token_hint' => null,
                'share_expires_at' => null,
                'share_locale' => null,
            ]);

            $this->recorder->record($locked, TicketActivityAction::ShareRevoked, $actor, ['hint' => $hint, 'reason' => 'manual']);

            return $locked->refresh();
        });
    }

    public function findActive(string $token): ?Ticket
    {
        if (preg_match('/\A'.self::TOKEN_PATTERN.'\z/', $token) !== 1) {
            return null;
        }

        return Ticket::query()
            ->where('share_token_hash', self::hash($token))
            ->where(fn (Builder $q) => $q->whereNull('share_expires_at')->orWhere('share_expires_at', '>', now()))
            ->first();
    }

    public function isActive(Ticket $ticket): bool
    {
        return $ticket->share_token_hash !== null
            && ($ticket->share_expires_at === null || $ticket->share_expires_at->isFuture());
    }

    public function needsReissue(Ticket $ticket): bool
    {
        if ($ticket->share_token_hash !== null) {
            return false;
        }

        return TicketActivity::query()
            ->where('ticket_id', $ticket->getKey())
            ->where('action', TicketActivityAction::ShareRevoked->value)
            ->where('meta->reason', 'deploy')
            ->exists();
    }

    public function localeFor(Ticket $ticket): string
    {
        return $this->supportedLocale($ticket->share_locale);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The WHITELIST of what a client may see. Internal data (context, team, category, people, comments, activity,
     * time per owner, attachments, links, tasks, reminders, needs_tech) is deliberately absent.
     *
     * @return array{
     *     reference: string, title: string, description: string, status: TicketStatus, priority: Priority,
     *     created_at: ?CarbonInterface, updated_at: ?CarbonInterface, due_date: ?CarbonInterface,
     *     resolution: array{result: ?ResolutionResult, summary: ?string, resolved_at: ?CarbonInterface}|null,
     *     expires_at: ?CarbonInterface
     * }
     */
    public function publicView(Ticket $ticket): array
    {
        return [
            'reference' => $ticket->reference,
            'title' => $ticket->title,
            'description' => $ticket->description,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
            'due_date' => $ticket->due_date,
            'resolution' => $ticket->status->isClosed()
                ? ['result' => $ticket->resolution_result, 'summary' => $ticket->resolution_summary, 'resolved_at' => $ticket->resolved_at]
                : null,
            'expires_at' => $ticket->share_expires_at,
        ];
    }

    private function expiryFor(?CarbonInterface $expiresOn, bool $neverExpires): ?CarbonInterface
    {
        if ($neverExpires) {
            return null;
        }

        $days = (int) config('security.share.default_expiry_days', self::DEFAULT_EXPIRY_DAYS);

        return Carbon::parse($expiresOn ?? now()->addDays($days))->endOfDay();
    }

    /**
     * Straight to the query builder on purpose: sharing is not an edit of the ticket, so neither "last updated"
     * (which the client sees) nor the audit observer may be touched.
     *
     * @param  array<string, mixed>  $values
     */
    private function write(Ticket $ticket, array $values): void
    {
        Ticket::query()->whereKey($ticket->getKey())->toBase()->update($values);
    }

    private function supportedLocale(?string $locale): string
    {
        return in_array($locale, array_keys((array) config('app.available_locales')), true) ? $locale : (string) config('app.locale');
    }
}
