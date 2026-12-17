<?php

declare(strict_types=1);

use App\Enums\ActivityEvent;
use App\Models\Ticket;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M-4 (architecture document 6.2, 8.1, 8.6): the client link stops being a plaintext key.
 *
 * IRREVERSIBLE. down() returns the schema to its previous shape and cannot return the data: SHA-256 is one way, so no
 * token this migration retires can be restored, and 8.6 forbids restoring one from a backup as well.
 *
 * What up() does, in this order:
 *   1. adds share_token_hash (CHAR(64) ascii/ascii_bin, unique) and share_token_hint (the last 6 characters);
 *   2. revokes every token that exists: one share_revoked activity row with no causer (a system actor) and the
 *      reason "deploy", then the expiry and the language are cleared, so no stale end date survives the revoke;
 *   3. drops share_token, so after this migration there is no column a restored plaintext could be written into.
 *
 * The register entry is 8.1 (M-4, irreversible) and the procedure that goes with it is 8.6. `share:inventory` runs
 * before this migration and produces the reissue worklist; `share:reissue` mints new links afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->char('share_token_hash', 64)->nullable()->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('share_token_hint', 6)->nullable();
        });

        $this->revokeEveryExistingToken();

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropUnique(['share_token']);
            $table->dropColumn('share_token');
        });
    }

    /**
     * The schema comes back and the links do not: share_token is recreated empty for every ticket, and every link that
     * worked before the rollback stays dead until it is reissued (8.6).
     */
    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropUnique(['share_token_hash']);
            $table->dropColumn(['share_token_hash', 'share_token_hint']);
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('share_token', 64)->nullable()->unique()->after('share_locale');
        });
    }

    /** Every ticket holding a plaintext token is revoked here, and the record says so without naming the token. */
    private function revokeEveryExistingToken(): void
    {
        $now = now();

        DB::table('tickets')
            ->whereNotNull('share_token')
            ->orderBy('id')
            ->select(['id', 'share_expires_at'])
            ->chunk(500, function ($tickets) use ($now): void {
                $rows = [];

                foreach ($tickets as $ticket) {
                    $rows[] = [
                        'subject_type' => Ticket::class,
                        'subject_id' => $ticket->id,
                        'causer_id' => null,
                        'event' => ActivityEvent::ShareRevoked->value,
                        'description' => null,
                        'properties' => json_encode(['reason' => 'deploy', 'previous_expiry' => $ticket->share_expires_at], JSON_THROW_ON_ERROR),
                        'created_at' => $now,
                    ];
                }

                if ($rows !== []) {
                    DB::table('activity_logs')->insert($rows);
                }
            });

        DB::table('tickets')->whereNotNull('share_token')->update([
            'share_expires_at' => null,
            'share_locale' => null,
        ]);
    }
};
