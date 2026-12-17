<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The client-facing summary of a ticket. The token is the only key: random, unguessable, revocable, optionally
 * expiring. Everything the public page may show is listed in publicView(); nothing else ever reaches that view.
 */
class TicketShareService
{
    public const TOKEN_LENGTH = 48;

    /** Same pattern as the route constraint; a test keeps the two in sync. */
    public const TOKEN_PATTERN = '[A-Za-z0-9]{48}';

    /**
     * Creates the link, or replaces it (the previous link stops working immediately).
     * $expiresOn is a day: the link works until the end of that day. The page opens in $locale.
     */
    public function share(Ticket $ticket, ?CarbonInterface $expiresOn, string $locale): Ticket
    {
        return DB::transaction(function () use ($ticket, $expiresOn, $locale): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            $this->write($locked, [
                'share_token' => Str::random(self::TOKEN_LENGTH),
                'share_expires_at' => $expiresOn?->copy()->endOfDay(),
                'share_locale' => $this->supportedLocale($locale),
            ]);

            return $locked->refresh();
        });
    }

    public function revoke(Ticket $ticket): Ticket
    {
        return DB::transaction(function () use ($ticket): Ticket {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            $this->write($locked, ['share_token' => null, 'share_expires_at' => null, 'share_locale' => null]);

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
            ->where('share_token', $token)
            ->where(fn (Builder $q) => $q->whereNull('share_expires_at')->orWhere('share_expires_at', '>', now()))
            ->first();
    }

    public function isActive(Ticket $ticket): bool
    {
        return $ticket->share_token !== null
            && ($ticket->share_expires_at === null || $ticket->share_expires_at->isFuture());
    }

    /** The language stored with the link, falling back to the application default if it is no longer supported. */
    public function localeFor(Ticket $ticket): string
    {
        return $this->supportedLocale($ticket->share_locale);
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
