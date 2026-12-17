<?php

declare(strict_types=1);

use App\Support\LegacyCustomerClassification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M-2 of the target architecture (document 2.3, 8.1): the backfill. Every ticket gets a ledger row that keeps the
 * exact text tickets.customer held, a company or nothing, and then tickets.customer is dropped.
 *
 * Keep exact old bytes. Classify through the same rule as read-only preflight. The first spelling of a company
 * by ticket ID wins. The other spellings remain in the ledger and are restored independently on rollback.
 *
 * up() is idempotent: a ledger row that already exists is never rewritten, and a ticket that has one is re-synced
 * from it, so a run that stopped half way can simply be run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tickets', 'customer')) {
            // A previous run already dropped the column: the ledger is now the only copy, so verify it covers
            // every ticket and stop. Nothing is derived from a column that is no longer there.
            $this->assertLedgerCoversEveryTicket();

            return;
        }

        $decisions = LegacyCustomerClassification::decisions();
        $pending = 0;
        DB::table('tickets')->select(['id', 'customer'])->chunkById(200, function ($tickets) use ($decisions, &$pending): void {
            foreach ($tickets as $ticket) {
                if (LegacyCustomerClassification::kind($ticket->customer, $decisions) === 'review') {
                    $pending++;
                }
            }
        });

        if ($pending > 0) {
            throw new RuntimeException("{$pending} ticket(s) need a customer classification decision. Run the read-only Phase 1 preflight.");
        }

        DB::table('tickets')->select(['id', 'customer'])->chunkById(200, function ($tickets) use ($decisions): void {
            foreach ($tickets as $ticket) {
                DB::transaction(function () use ($ticket, $decisions): void {
                    $row = DB::table('ticket_customer_legacy')->where('ticket_id', $ticket->id)->first() ?? $this->record($ticket, $decisions);

                    DB::table('tickets')->where('id', $ticket->id)->update([
                        'company_id' => $row->company_id,
                        'reporter_name' => $row->outcome === 'reclassified' ? $row->raw_customer : null,
                    ]);
                });
            }
        });

        $this->assertLedgerCoversEveryTicket();

        $changed = DB::table('tickets')->join('ticket_customer_legacy', 'tickets.id', '=', 'ticket_customer_legacy.ticket_id')
            ->whereRaw('NOT (CAST(tickets.customer AS BINARY) <=> CAST(ticket_customer_legacy.raw_customer AS BINARY))')
            ->exists();

        if ($changed) {
            throw new RuntimeException('A legacy customer changed during the backfill. Stop and review before dropping tickets.customer.');
        }

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn('customer');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('tickets', 'customer')) {
            DB::statement('ALTER TABLE tickets ADD COLUMN customer VARCHAR(150) NULL AFTER share_locale, ADD INDEX tickets_customer_index (customer)');
        }

        // Restore from the ledger in one statement. Never read companies.name, which can change.
        DB::statement('UPDATE tickets INNER JOIN ticket_customer_legacy ON ticket_customer_legacy.ticket_id = tickets.id SET tickets.customer = ticket_customer_legacy.raw_customer');
    }

    /** @param array<string, string> $decisions */
    private function record(object $ticket, array $decisions): object
    {
        $raw = $ticket->customer;
        $raw = is_string($raw) ? $raw : null;
        $kind = LegacyCustomerClassification::kind($raw, $decisions);
        $normalized = LegacyCustomerClassification::normalize($raw);

        if ($kind === 'company') {
            $normalized = rtrim($normalized, ' .');
        }

        $outcome = 'empty';
        $companyId = null;

        if ($kind === 'person') {
            $outcome = 'reclassified';
        } elseif ($kind === 'company' && $normalized !== '') {
            [$companyId, $merged] = $this->companyFor($normalized);
            $outcome = $merged ? 'merged' : 'mapped';
        } elseif ($kind !== 'empty') {
            throw new RuntimeException('A legacy value needs review; nothing was written for that ticket.');
        }

        $row = (object) [
            'ticket_id' => $ticket->id,
            'raw_customer' => $raw,
            'normalized_customer' => $normalized === '' ? null : $normalized,
            'company_id' => $companyId,
            'outcome' => $outcome,
            'backfilled_at' => now(),
        ];

        DB::table('ticket_customer_legacy')->insert((array) $row);

        return $row;
    }

    /**
     * The company this text belongs to, and whether it already existed.
     *
     * @return array{0: int, 1: bool}
     */
    private function companyFor(string $normalized): array
    {
        $existing = DB::table('companies')->whereNull('deleted_at')->where('name', $normalized)->value('id');

        if ($existing !== null) {
            return [(int) $existing, true];
        }

        try {
            $id = DB::table('companies')->insertGetId([
                'name' => $normalized,
                'slug' => $this->slugFor($normalized),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [(int) $id, false];
        } catch (QueryException $e) {
            // The name or the slug is already taken under the collation, which PHP cannot see. The existing row wins.
            $existing = DB::table('companies')->whereNull('deleted_at')->where('name', $normalized)->value('id');

            if ($existing === null) {
                throw $e;
            }

            return [(int) $existing, true];
        }
    }

    private function slugFor(string $name): string
    {
        $base = Str::slug($name);
        $base = $base === '' ? 'company-'.substr(sha1($name), 0, 8) : $base;
        $base = Str::limit($base, 140, '');
        $slug = $base;
        $n = 1;

        while (DB::table('companies')->whereNull('deleted_at')->where('slug', $slug)->exists()) {
            $n++;
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private function assertLedgerCoversEveryTicket(): void
    {
        $missing = DB::table('tickets')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('ticket_customer_legacy')
                    ->whereColumn('ticket_customer_legacy.ticket_id', 'tickets.id');
            })
            ->count();

        if ($missing > 0) {
            throw new RuntimeException(
                "The customer backfill left {$missing} ticket(s) without a ledger row, so tickets.customer was not dropped. "
                .'Every ticket needs one: run this migration again, and if it repeats, look at those tickets before changing anything.',
            );
        }
    }
};
