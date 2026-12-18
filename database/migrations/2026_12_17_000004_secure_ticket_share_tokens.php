<?php

declare(strict_types=1);

use App\Models\Ticket;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const IRREVERSIBLE = true;

    public const IRREVERSIBLE_REASON = 'cannot return the data';

    public function up(): void
    {
        $this->revokeEveryExistingToken();

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropUnique(['share_token']);
            $table->dropColumn('share_token');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('share_token', 64)->nullable()->unique()->after('share_locale');
        });
    }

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
                        'event' => 'share_revoked',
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
