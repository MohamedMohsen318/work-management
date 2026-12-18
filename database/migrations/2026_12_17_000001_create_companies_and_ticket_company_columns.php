<?php

declare(strict_types=1);

use App\Services\Rules\LedgerNotEmptyException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
            $table->unsignedInteger('clusters_moved')->default(0);
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('merged_at')->nullable();
        });

        Schema::create('ticket_customer_legacy', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->unique()->constrained('tickets')->cascadeOnDelete();
            $table->string('raw_customer', 150)->nullable();
            $table->string('normalized_customer', 150)->nullable();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('outcome', 20)->index();
            $table->timestamp('backfilled_at')->nullable();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->after('team_id')->constrained('companies')->restrictOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('reporter_name', 150)->nullable()->after('company_id');
        });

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
