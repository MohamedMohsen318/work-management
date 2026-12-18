<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Enums\TicketActivityAction;
use App\Jobs\SendTicketResolvedMail;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use Illuminate\Support\Facades\App;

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

    private function summaryOf(Ticket $ticket): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $ticket->resolution_summary));
    }

    private function isUsableAddress(?string $address): bool
    {
        $address = trim((string) $address);

        return $address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }
}
