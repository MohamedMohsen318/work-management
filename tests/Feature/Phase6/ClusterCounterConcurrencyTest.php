<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Services\Rules\ClusterMergeIntegrityException;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The counter rules: the link increments in one statement, the unlink decrements in one statement and
 * refuses to go below zero, and UNIQUE (cluster_id, occurrence_number) turns a double click into a constraint error
 * instead of two occurrences sharing a number.
 */
class ClusterCounterConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $company;

    private IssueCluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $team);
        $this->company = Company::factory()->create();
        $this->cluster = app(IssueClusterService::class)->create([
            'title' => 'Printer queue stalls', 'scope' => ClusterScope::Company, 'company_id' => $this->company->id,
        ], $this->owner);
    }

    private function ticket(): Ticket
    {
        return Ticket::factory()->create(['company_id' => $this->company->id, 'team_id' => $this->owner->team_id]);
    }

    public function test_the_counter_is_exactly_the_number_of_links(): void
    {
        $service = app(IssueClusterService::class);

        foreach (range(1, 8) as $ignored) {
            $service->attach($this->ticket(), $this->cluster, $this->owner);
        }

        $this->assertSame(8, $this->cluster->refresh()->occurrences_count);
        $this->assertSame(8, $this->cluster->tickets()->count());
        $this->assertSame(range(1, 8), $this->cluster->tickets()->pluck('occurrence_number')->all());
    }

    public function test_a_double_click_on_the_same_ticket_counts_once(): void
    {
        $ticket = $this->ticket();
        $service = app(IssueClusterService::class);

        $service->attach($ticket, $this->cluster, $this->owner);
        $service->attach($ticket->refresh(), $this->cluster->refresh(), $this->owner);
        $service->attach($ticket->refresh(), $this->cluster->refresh(), $this->owner);

        $this->assertSame(1, $this->cluster->refresh()->occurrences_count);
        $this->assertSame(1, (int) $ticket->refresh()->occurrence_number);
    }

    public function test_the_unique_key_refuses_two_occurrences_with_the_same_number(): void
    {
        app(IssueClusterService::class)->attach($this->ticket(), $this->cluster, $this->owner);
        $other = $this->ticket();

        $this->expectException(QueryException::class);

        DB::table('tickets')->where('id', $other->id)->update([
            'cluster_id' => $this->cluster->id,
            'occurrence_number' => 1,
        ]);
    }

    public function test_the_unique_key_is_in_the_schema_and_not_only_in_the_model(): void
    {
        $index = DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'tickets')
            ->where('index_name', 'uq_tickets_cluster_occurrence')
            ->orderBy('seq_in_index')
            ->select(['column_name as column_name'])
            ->pluck('column_name')
            ->all();

        $this->assertSame(['cluster_id', 'occurrence_number'], $index);
    }

    public function test_unlinking_refuses_to_take_the_counter_below_zero(): void
    {
        $ticket = $this->ticket();
        app(IssueClusterService::class)->attach($ticket, $this->cluster, $this->owner);

        // Somebody set the counter to zero by hand: the next unlink must stop, not write -1.
        DB::table('issue_clusters')->where('id', $this->cluster->id)->update(['occurrences_count' => 0]);

        $this->expectException(ClusterMergeIntegrityException::class);

        app(IssueClusterService::class)->unlink($ticket->refresh(), 'manual', $this->owner);
    }

    public function test_the_unsigned_column_cannot_hold_a_negative_count_either(): void
    {
        $this->expectException(QueryException::class);

        DB::table('issue_clusters')->where('id', $this->cluster->id)->update(['occurrences_count' => -1]);
    }
}
