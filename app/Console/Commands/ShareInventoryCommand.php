<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * The precondition of phase 3 (paper 8.6, item 1): which tickets hold a live client link right now.
 *
 * It reads metadata and never a secret. After M-4 there is no plaintext column to select, and before M-4 it does not
 * need one: the six-character hint is enough to recognise a link, and it is not a key.
 *
 * Its output is the reissue worklist. The phase does not start without it, whatever it says, and the count changes the
 * work and never the decision.
 */
final class ShareInventoryCommand extends Command
{
    /** @var string */
    protected $signature = 'share:inventory {--json : print the worklist as JSON}';

    /** @var string */
    protected $description = 'List every ticket holding a live client link: the reissue worklist of paper 8.6';

    public function handle(): int
    {
        $rows = $this->worklist();

        if ($rows === null) {
            $this->warn('The tickets table has neither share_token nor share_token_hash: there is nothing to inventory.');

            return self::SUCCESS;
        }

        if ($this->option('json')) {
            $this->line(json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        if ($rows === []) {
            $this->info('No ticket holds a live client link. The reissue worklist is empty.');

            return self::SUCCESS;
        }

        $this->table(['Reference', 'Company', 'Expires', 'Hint', 'Last activity'], array_map(fn (array $row): array => [
            $row['reference'],
            $row['company'] ?? '-',
            $row['expires_at'] ?? 'no end date',
            $row['hint'] ?? '-',
            $row['last_activity'] ?? '-',
        ], $rows));

        $this->warn(count($rows).' ticket(s) hold a live link. After the migration every one of them is dead: run share:reissue --company= for each company above.');

        return self::SUCCESS;
    }

    /**
     * @return list<array{reference: string, company: ?string, expires_at: ?string, hint: ?string, last_activity: ?string}>|null
     *                                                                                                                           null when the table has no link column at all
     */
    private function worklist(): ?array
    {
        $hasPlain = Schema::hasColumn('tickets', 'share_token');
        $hasHash = Schema::hasColumn('tickets', 'share_token_hash');

        if (! $hasPlain && ! $hasHash) {
            return null;
        }

        $hasHint = Schema::hasColumn('tickets', 'share_token_hint');

        return Ticket::query()
            ->with('company:id,name')
            ->when($hasHash, fn (Builder $query) => $query->whereNotNull('share_token_hash'))
            ->when(! $hasHash, fn (Builder $query) => $query->whereNotNull('share_token'))
            ->orderBy('id')
            ->get(['id', 'reference', 'company_id', 'share_expires_at', 'share_token_hint', 'updated_at'])
            ->map(fn (Ticket $ticket): array => [
                'reference' => $ticket->reference,
                'company' => $ticket->company?->name,
                'expires_at' => $ticket->share_expires_at?->toDateTimeString(),
                'hint' => $hasHint ? $ticket->share_token_hint : null,
                'last_activity' => $ticket->updated_at?->toDateTimeString(),
            ])->all();
    }
}
