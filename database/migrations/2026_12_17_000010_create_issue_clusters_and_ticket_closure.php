<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M-10 of the target architecture (paper 4.8): the recurrence cluster and the closure record.
 *
 * issue_clusters groups tickets that describe the same problem. A cluster is either a company's own problem
 * (scope = company, company_id required) or a system-wide one (scope = system, company_id null); the CHECK below is
 * the database's half of that rule and IssueClusterService is the application's half.
 *
 * The three counters are maintained by IssueClusterService, never by hand: occurrences_count by one atomic statement
 * per link, and first_seen_at / last_seen_at from the tickets themselves. `clusters:reconcile` recounts all three and
 * reports any disagreement, so a hand edit is a finding rather than a silent lie.
 *
 * tickets gains the four closure columns phase 6 needs. occurrence_number is unique inside a cluster, which turns a
 * double click into a constraint error instead of two occurrences sharing a number; MySQL allows many NULLs in a
 * unique key, so the tickets that belong to no cluster are unaffected.
 *
 * The title column carries utf8mb4_0900_ai_ci on purpose: the company merge decides title equality in MySQL, in one
 * GROUP BY over a session temporary table that declares the same collation, and a PHP string comparison never decides
 * it. A different collation on the column would make the temporary table and the real column disagree.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = <<<'SQL'
CREATE TABLE issue_clusters (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title                  VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  scope                  VARCHAR(20)  NOT NULL,
  company_id             BIGINT UNSIGNED NULL,
  root_cause             TEXT NULL,
  status                 VARCHAR(20)  NOT NULL DEFAULT 'open',
  first_seen_at          TIMESTAMP NULL,
  last_seen_at           TIMESTAMP NULL,
  occurrences_count      INT UNSIGNED NOT NULL DEFAULT 1,
  created_by             BIGINT UNSIGNED NULL,
  merged_into_cluster_id BIGINT UNSIGNED NULL,
  created_at             TIMESTAMP NULL,
  updated_at             TIMESTAMP NULL,
  deleted_at             TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_issue_clusters_scope_status (scope, status),
  KEY idx_issue_clusters_company_status (company_id, status),
  KEY idx_issue_clusters_last_seen_at (last_seen_at),
  KEY idx_issue_clusters_merged_into (merged_into_cluster_id),
  KEY idx_issue_clusters_deleted_at (deleted_at),
  CONSTRAINT fk_issue_clusters_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE RESTRICT,
  CONSTRAINT fk_issue_clusters_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_issue_clusters_merged_into FOREIGN KEY (merged_into_cluster_id) REFERENCES issue_clusters (id) ON DELETE SET NULL,
  CONSTRAINT chk_issue_clusters_scope CHECK ((scope = 'company' AND company_id IS NOT NULL) OR (scope = 'system' AND company_id IS NULL)),
  CONSTRAINT chk_issue_clusters_status CHECK (status IN ('open', 'monitoring', 'resolved'))
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_0900_ai_ci
SQL;

        DB::statement($sql);

        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('cluster_id')->nullable()->after('reporter_name')->constrained('issue_clusters')->nullOnDelete();
            $table->unsignedInteger('occurrence_number')->default(1)->after('cluster_id');
            $table->text('closure_reason')->nullable()->after('occurrence_number');
            $table->foreignId('closed_with_open_tasks_by')->nullable()->after('closure_reason')->constrained('users')->nullOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->index(['cluster_id', 'created_at'], 'idx_tickets_cluster_created');
            $table->unique(['cluster_id', 'occurrence_number'], 'uq_tickets_cluster_occurrence');
        });
    }

    public function down(): void
    {
        // The foreign key needs an index, so it goes before the two indexes that serve it.
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropUnique('uq_tickets_cluster_occurrence');
            $table->dropForeign(['cluster_id']);
            $table->dropForeign(['closed_with_open_tasks_by']);
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex('idx_tickets_cluster_created');
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn(['closed_with_open_tasks_by', 'closure_reason', 'occurrence_number', 'cluster_id']);
        });

        Schema::dropIfExists('issue_clusters');
    }
};
