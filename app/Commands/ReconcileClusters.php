<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Console\Command;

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
