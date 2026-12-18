<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Services\Activity\ActivityRecorder;
use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Tech\Tickets\ShareLink;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The client-facing summary of a ticket. The token is the only key: random, unguessable, revocable, expiring by
 * default. Everything the public page may show is listed in publicView(); nothing else ever reaches that view.
 *
 * The database never holds the token. It holds sha256(token) in an ascii_bin column, which makes the lookup an exact
 * match (6.2 G-5), and the last six characters as a display hint that can never be turned back into a link (8.6).
 */
class TicketShareService
{
    public const TOKEN_LENGTH = 48;

    /** Same pattern as the route constraint; a test keeps the two in sync. */
    public const TOKEN_PATTERN = '[A-Za-z0-9]{48}';

    /** How much of the token the staff may see afterwards: enough to recognise a link, useless as a key. */
    public const HINT_LENGTH = 6;

    /** Q-14b: a link without an end date works for years, so the default is 90 days and "no expiry" is owner-only. */
    public const DEFAULT_EXPIRY_DAYS = 90;

    public function __construct(private readonly ActivityRecorder $recorder) {}

    /**
     * Mints the link, or replaces it: the previous link stops working immediately, and the plaintext is returned once.
     * $expiresOn is a day and the link works until the end of it; with no day and no "never expires" it lasts 90 days.
     */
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

    /** Stops the link: the hash goes, so the token that produced it can never open anything again (8.6). */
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

    /** The ticket behind a token, or null when the token is malformed, unknown, revoked, expired or the ticket was deleted. */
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

    /**
     * True when the ticket had a link that this deployment revoked and nobody has minted a new one since (8.6, item 3):
     * the ticket page says so until someone creates the replacement.
     */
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

    /** The language stored with the link, falling back to the application default if it is no longer supported. */
    public function localeFor(Ticket $ticket): string
    {
        return $this->supportedLocale($ticket->share_locale);
    }

    /** sha256 of a token, in the one form the column holds it. */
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

    /** The end of the chosen day, the 90-day default, or null when the owner explicitly chose "never expires". */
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
