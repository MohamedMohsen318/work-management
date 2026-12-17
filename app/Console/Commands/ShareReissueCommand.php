<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Ticket;
use App\Services\TicketShareService;
use Illuminate\Console\Command;

/**
 * Reissue after M-4 (paper 8.6, item 4): one company's open tickets get a brand new link, and a person sends them.
 *
 * It issues and never imports. There is no option, flag or branch that reads a token from a file, a dump or a backup,
 * and no link it writes was ever stored before: every token comes from Str::random inside TicketShareService::share().
 *
 * Nothing is emailed here: sending a customer a link is a message in the owner's name, and the phase does not
 * authorise one. The CSV is the hand-off to the person who sends.
 */
final class ShareReissueCommand extends Command
{
    /** @var string */
    protected $signature = 'share:reissue
                            {--company= : the company id or slug whose open tickets get a new link}
                            {--path= : where to write the CSV of new links (defaults to storage/app/share-reissue-<company>-<time>.csv)}
                            {--dry-run : list the tickets and write nothing}';

    /** @var string */
    protected $description = 'Mint a new client link for every open ticket of one company and write them to a CSV for a person to send';

    public function __construct(private readonly TicketShareService $shares)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $key = trim((string) $this->option('company'));

        if ($key === '') {
            $this->error('Name the company: share:reissue --company=<id or slug>.');

            return self::FAILURE;
        }

        $company = Company::query()
            ->where(fn ($query) => $query->where('slug', $key)->orWhere('id', (int) $key))
            ->first();

        if ($company === null) {
            $this->error('No company matches ['.$key.'].');

            return self::FAILURE;
        }

        $tickets = Ticket::query()
            ->where('company_id', $company->id)
            ->whereNotIn('status', $this->closedStatuses())
            ->orderBy('id')
            ->get(['id', 'reference', 'company_id']);

        if ($tickets->isEmpty()) {
            $this->info('Company ['.$company->name.'] has no open ticket: nothing to reissue.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->table(['Reference'], $tickets->map(fn (Ticket $ticket): array => [$ticket->reference])->all());
            $this->warn($tickets->count().' ticket(s) would get a new link. Nothing was written.');

            return self::SUCCESS;
        }

        $path = (string) ($this->option('path') ?: storage_path('app/share-reissue-'.$company->slug.'-'.now()->format('Ymd-His').'.csv'));
        $handle = fopen($path, 'w');

        if ($handle === false) {
            $this->error('Cannot write ['.$path.'].');

            return self::FAILURE;
        }

        fputcsv($handle, ['reference', 'expires_at', 'url']);
        $locale = (string) config('app.locale');

        foreach ($tickets as $ticket) {
            $link = $this->shares->share($ticket, null, $locale);

            fputcsv($handle, [
                $ticket->reference,
                $link->expiresAt?->toDateString() ?? 'no expiry',
                $link->url(),
            ]);
        }

        fclose($handle);

        $this->info($tickets->count().' new link(s) for ['.$company->name.'] written to '.$path.'.');
        $this->warn('That file holds working links. Send them, then delete it.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function closedStatuses(): array
    {
        return array_values(array_map(
            fn (TicketStatus $status): string => $status->value,
            array_filter(TicketStatus::cases(), fn (TicketStatus $status): bool => $status->isClosed()),
        ));
    }
}
