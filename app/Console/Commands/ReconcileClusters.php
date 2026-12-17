<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\IssueClusterService;
use Illuminate\Console\Command;

/**
 * Recount every issue cluster from its tickets, report each disagreement and correct the column (paper 4.8.1).
 *
 * The counters are the service's to write, so a disagreement means somebody wrote a column by hand, or a write that
 * bypassed the service (a seeder, a repair script) left the row behind. The command is the repair, and the log line it
 * writes is the record of the repair.
 */
class ReconcileClusters extends Command
{
    protected $signature = 'clusters:reconcile';

    protected $description = 'Recount every issue cluster from its tickets, report any disagreement and correct the columns.';

    public function handle(IssueClusterService $clusters): int
    {
        $result = $clusters->reconcile();

        foreach ($result['findings'] as $finding) {
            $this->line(sprintf(
                'cluster %d: %s was %s, recounted %s',
                $finding['cluster_id'],
                $finding['field'],
                var_export($finding['stored'], true),
                var_export($finding['actual'], true),
            ));
        }

        $this->info(sprintf(
            'Checked %d cluster(s); %d needed a correction; %d disagreement(s) found.',
            $result['checked'],
            $result['corrected'],
            count($result['findings']),
        ));

        return self::SUCCESS;
    }
}
