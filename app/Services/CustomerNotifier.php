<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\ActivityRecorder;
use App\Enums\TicketActivityAction;
use App\Jobs\SendTicketResolvedMail;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\App;

/**
 * Tells the customer that their ticket was resolved (phase 7, paper 4.4.3): one mail per resolution, to the
 * company's contact address, in the application's language.
 *
 * What it sends is the company name, the ticket reference, the result in one line and the customer-visible summary.
 * Nothing internal goes out: no staff name, no internal comment, no workflow owner, no team, no internal link.
 *
 * Two skips are real answers and are recorded on the ticket's own timeline as a customer_notified row, so the person
 * who resolved the ticket can see what happened to the mail:
 *   - a general ticket has no company, so it has no address: skipped_no_company;
 *   - a company without a usable contact e-mail: skipped_no_address.
 * The person resolving the ticket is told nothing on screen beyond the resolution flash it always showed: the mail is
 * a courtesy to the customer, and a missing address must not turn a finished resolution into an error.
 *
 * The mail is queued through a job, so it is dispatched after the resolution transaction commits (QUEUE_AFTER_COMMIT,
 * the same rule the existing notifications follow) and never from inside it.
 */
class CustomerNotifier
{
    public const QUEUED = 'queued';

    public const SKIPPED_NO_COMPANY = 'skipped_no_company';

    public const SKIPPED_NO_ADDRESS = 'skipped_no_address';

    public function __construct(private readonly ActivityRecorder $activity) {}

    /**
     * One call per resolution. Returns the outcome so a caller or a test can read it: queued, skipped_no_company or
     * skipped_no_address.
     *
     * @return array{outcome: string, to: ?string, locale: string}
     */
    public function ticketResolved(Ticket $ticket, ?User $actor = null): array
    {
        $locale = App::currentLocale() === 'ar' ? 'ar' : 'en';
        $company = $ticket->company;
        $address = $company?->contact_email;

        if ($company === null) {
            return $this->record($ticket, $actor, self::SKIPPED_NO_COMPANY, null, $locale);
        }

        if (! $this->isUsableAddress($address)) {
            return $this->record($ticket, $actor, self::SKIPPED_NO_ADDRESS, null, $locale);
        }

        $address = (string) $address;

        SendTicketResolvedMail::dispatch(
            to: $address,
            companyName: (string) $company->name,
            reference: (string) $ticket->reference,
            result: (string) ($ticket->resolution_result?->label() ?? ''),
            summary: $this->summaryOf($ticket),
            locale: $locale,
        );

        return $this->record($ticket, $actor, self::QUEUED, $address, $locale);
    }

    /** @return array{outcome: string, to: ?string, locale: string} */
    private function record(Ticket $ticket, ?User $actor, string $outcome, ?string $to, string $locale): array
    {
        $this->activity->record($ticket, TicketActivityAction::CustomerNotified, $actor, [
            'outcome' => $outcome,
            'to' => $to,
            'locale' => $locale,
            'result' => $ticket->resolution_result?->value,
        ]);

        return ['outcome' => $outcome, 'to' => $to, 'locale' => $locale];
    }

    /** The customer-visible summary, as typed, with its whitespace collapsed and nothing else added. */
    private function summaryOf(Ticket $ticket): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $ticket->resolution_summary));
    }

    /** A missing, malformed or obviously unusable address is a skip, never a send and never an exception. */
    private function isUsableAddress(?string $address): bool
    {
        $address = trim((string) $address);

        return $address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }
}
