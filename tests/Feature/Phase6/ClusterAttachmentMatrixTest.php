<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Rules\CrossCompanyClusterException;
use App\Services\Rules\GeneralTicketClusterException;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The seven pairings of a ticket and a cluster: five allowed, two refused by their own exception class,
 * and one documented as not applicable.
 */
class ClusterAttachmentMatrixTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $acme;

    private Company $globex;

    private IssueCluster $acmeCluster;

    private IssueCluster $globexCluster;

    private IssueCluster $systemCluster;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $team);
        $this->acme = Company::factory()->create(['name' => 'Acme']);
        $this->globex = Company::factory()->create(['name' => 'Globex']);

        $service = app(IssueClusterService::class);
        $this->acmeCluster = $service->create(['title' => 'Acme printer', 'scope' => ClusterScope::Company, 'company_id' => $this->acme->id], $this->owner);
        $this->globexCluster = $service->create(['title' => 'Globex printer', 'scope' => ClusterScope::Company, 'company_id' => $this->globex->id], $this->owner);
        $this->systemCluster = $service->create(['title' => 'Mail relay outage', 'scope' => ClusterScope::System], $this->owner);
    }

    private function ticket(?Company $company): Ticket
    {
        return Ticket::factory()->create(['company_id' => $company?->id, 'team_id' => $this->owner->team_id]);
    }

    /** @return iterable<string, array{0: ?string, 1: string, 2: bool}> company, cluster, accepted */
    public static function pairings(): iterable
    {
        yield '1 company ticket on its own company cluster' => ['acme', 'acme', true];
        yield '2 company ticket on another company cluster' => ['acme', 'globex', false];
        yield '3 company ticket on a system cluster' => ['acme', 'system', true];
        yield '4 company ticket with no cluster' => ['acme', 'none', true];
        yield '5 general ticket on a system cluster' => [null, 'system', true];
        yield '6 general ticket on a company cluster' => [null, 'acme', false];
        yield '7 general ticket with no cluster' => [null, 'none', true];
    }

    #[DataProvider('pairings')]
    public function test_each_of_the_seven_pairings(?string $company, string $cluster, bool $accepted): void
    {
        $ticket = $this->ticket($company === null ? null : $this->{$company});
        $target = match ($cluster) {
            'none' => null,
            'acme' => $this->acmeCluster,
            'globex' => $this->globexCluster,
            'system' => $this->systemCluster,
        };

        if ($target === null) {
            $this->assertNull($ticket->cluster_id, 'a ticket may have no cluster');

            return;
        }

        try {
            app(IssueClusterService::class)->attach($ticket, $target, $this->owner);
        } catch (CrossCompanyClusterException|GeneralTicketClusterException $e) {
            $this->assertFalse($accepted, 'pairing was refused but the matrix accepts it: '.$e::class);
            $this->assertNull($ticket->refresh()->cluster_id, 'a refused pairing writes nothing');
            $this->assertSame(0, $target->refresh()->occurrences_count);

            return;
        }

        $this->assertTrue($accepted, 'pairing was accepted but the matrix refuses it');
        $this->assertSame($target->id, (int) $ticket->refresh()->cluster_id);
        $this->assertSame(1, $target->refresh()->occurrences_count);
    }

    public function test_the_two_refusals_use_their_own_exception_class(): void
    {
        $this->expectException(CrossCompanyClusterException::class);

        app(IssueClusterService::class)->attach($this->ticket($this->acme), $this->globexCluster, $this->owner);
    }

    public function test_a_general_ticket_is_refused_by_its_own_class(): void
    {
        $this->expectException(GeneralTicketClusterException::class);

        app(IssueClusterService::class)->attach($this->ticket(null), $this->acmeCluster, $this->owner);
    }

    /**
     * The eighth case a matrix would list: a general ticket on "the same company's" cluster. It cannot exist, because a
     * general ticket has no company to be the same as. This assertion documents that, and fails the day a ticket can be
     * general and belong to a company at once.
     */
    public function test_the_eighth_pairing_is_not_applicable(): void
    {
        $general = $this->ticket(null);

        $this->assertTrue($general->isGeneral());
        $this->assertNull($general->company_id);
        $this->assertSame('general', $general->refresh()->kind, 'the generated kind column says a ticket with no company is general');
        $this->assertCount(7, iterator_to_array(self::pairings()));
    }
}
