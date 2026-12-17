<?php

declare(strict_types=1);

use App\Exceptions\LedgerNotEmptyException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M-1 of the target architecture (document 2.1, 2.3, 8.1): the companies table with its active_key design, the merge
 * ledger, the permanent per-ticket customer ledger, and the three ticket columns phase 1 needs (company_id,
 * reporter_name, and the generated kind column with its two indexes).
 *
 * M-1 creates and M-2 fills. Rolling back therefore runs M-2 first (it restores tickets.customer from the ledger) and
 * M-1 second (it drops the ledger). M-1 refuses to run out of order: while the ledger still holds a customer text
 * that is not on its ticket, dropping the ledger would delete the only copy of it.
 *
 * The companies DDL is written out in full because three things in it cannot be expressed through the schema builder
 * without losing what the tests read back from SHOW CREATE TABLE: the STORED generated active_key, the CHECK on the
 * status vocabulary, and the collation (utf8mb4_unicode_ci, as approved in Q-22).
 */
return new class extends Migration
{
    public function up(): void
    {
        $server = (string) (DB::selectOne('SELECT VERSION() AS version')->version ?? '');

        $floor = stripos($server, 'MariaDB') !== false ? '10.4.32' : '8.0.16';

        if (! preg_match('/^(\d+\.\d+\.\d+)/', $server, $version) || version_compare($version[1], $floor, '<')) {
            throw new RuntimeException('Phase 1 requires MySQL 8.0.16+ or MariaDB 10.4.32+. Nothing was changed.');
        }

        $sql = <<<'SQL'
CREATE TABLE companies (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(150) NOT NULL,
  slug          VARCHAR(160) NOT NULL,
  contact_name  VARCHAR(120) NULL,
  contact_email VARCHAR(190) NULL,
  contact_phone VARCHAR(40)  NULL,
  status        VARCHAR(20)  NOT NULL DEFAULT 'active',
  notes         TEXT NULL,
  created_at    TIMESTAMP NULL,
  updated_at    TIMESTAMP NULL,
  deleted_at    TIMESTAMP NULL,
  active_key    TINYINT GENERATED ALWAYS AS (IF(deleted_at IS NULL, 0, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_companies_name_active (name, active_key),
  UNIQUE KEY uq_companies_slug_active (slug, active_key),
  KEY idx_companies_status (status),
  KEY idx_companies_deleted_at (deleted_at),
  CONSTRAINT chk_companies_status CHECK (status IN ('active', 'paused', 'ended'))
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci
SQL;

        DB::statement($sql);

        Schema::create('company_merges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('from_company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('into_company_id')->constrained('companies')->restrictOnDelete();
            $table->string('from_name', 150);
            $table->string('from_slug', 160);
            $table->unsignedInteger('tickets_moved')->default(0);
            $table->unsignedInteger('clusters_moved')->default(0); // no clusters exist before phase 6; always 0 here
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('merged_at')->nullable();
        });

        Schema::create('ticket_customer_legacy', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->unique()->constrained('tickets')->cascadeOnDelete();
            $table->string('raw_customer', 150)->nullable();        // the exact text the column held, byte for byte
            $table->string('normalized_customer', 150)->nullable();  // the text the classifier and the matcher used
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('outcome', 20)->index();                  // mapped | merged | reclassified | empty
            $table->timestamp('backfilled_at')->nullable();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->after('team_id')->constrained('companies')->restrictOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('reporter_name', 150)->nullable()->after('company_id');
        });

        // A generated column cannot be added in the same ALTER as the column it reads, so this is its own statement.
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('kind', 10)->storedAs("IF(company_id IS NULL, 'general', 'company')")->after('reporter_name');
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->index(['kind', 'status'], 'idx_tickets_kind_status');
            $table->index(['kind', 'created_at'], 'idx_tickets_kind_created');
        });
    }

    public function down(): void
    {
        $this->refuseWhileTheLedgerHoldsUnrestoredText();

        Schema::dropIfExists('ticket_customer_legacy');
        Schema::dropIfExists('company_merges');

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex('idx_tickets_kind_status');
            $table->dropIndex('idx_tickets_kind_created');
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn('reporter_name');
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropForeign(['company_id']);
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn('company_id');
        });

        Schema::dropIfExists('companies');
    }

    /**
     * The documented refusal (8.2): M-1 down counts the ledger rows whose text is not on its ticket and stops with the
     * count. A null-safe binary comparison accepts restored NULL and distinguishes case, accents and spaces.
     */
    private function refuseWhileTheLedgerHoldsUnrestoredText(): void
    {
        if (! Schema::hasTable('ticket_customer_legacy')) {
            return;
        }

        if (! Schema::hasColumn('tickets', 'customer')) {
            throw LedgerNotEmptyException::forCount(DB::table('ticket_customer_legacy')->count());
        }

        $lost = DB::table('ticket_customer_legacy')
            ->join('tickets', 'tickets.id', '=', 'ticket_customer_legacy.ticket_id')
            ->whereRaw('NOT (CAST(tickets.customer AS BINARY) <=> CAST(ticket_customer_legacy.raw_customer AS BINARY))')
            ->count();

        if ($lost > 0) {
            throw LedgerNotEmptyException::forCount($lost);
        }
    }
};
