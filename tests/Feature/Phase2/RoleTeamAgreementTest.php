<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Services\Rules\LastAdminException;
use App\Services\Rules\TeamKindMismatchException;
use App\Services\Administration\UserService;
use App\Services\Teams\TeamKinds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Phase2World;
use Tests\TestCase;

/**
 * a role must agree with the kind of its team, the owner belongs to no team, and the last owner cannot be
 * demoted. The agreement is enforced in UserService because a CHECK constraint cannot read another table.
 */
class RoleTeamAgreementTest extends TestCase
{
    use Phase2World, RefreshDatabase;

    public function test_a_technical_role_cannot_join_an_operations_team(): void
    {
        $owner = $this->owner();
        $operations = $this->operationsTeam();
        $target = $this->technicalMember();

        $this->expectException(TeamKindMismatchException::class);

        app(UserService::class)->updateAccess($target, [
            'role' => UserRole::TechnicalTeamMember->value,
            'team_id' => $operations->id,
        ], $owner);
    }

    public function test_an_operations_manager_cannot_join_a_technical_team(): void
    {
        $owner = $this->owner();
        $technical = $this->technicalTeam();
        $target = $this->operationsManager();

        $this->expectException(TeamKindMismatchException::class);

        app(UserService::class)->updateAccess($target, [
            'role' => UserRole::OperationsTeamManager->value,
            'team_id' => $technical->id,
        ], $owner);
    }

    public function test_the_owner_belongs_to_no_team(): void
    {
        $owner = $this->owner();
        $other = $this->technicalMember();

        $this->expectException(TeamKindMismatchException::class);

        app(UserService::class)->updateAccess($other, [
            'role' => UserRole::Owner->value,
            'team_id' => $this->technicalTeam()->id,
        ], $owner);
    }

    public function test_the_matching_role_and_team_are_accepted(): void
    {
        $owner = $this->owner();
        $technical = $this->technicalTeam();
        $target = $this->operationsMember();

        app(UserService::class)->updateAccess($target, [
            'role' => UserRole::TechnicalTeamMember->value,
            'team_id' => $technical->id,
        ], $owner);

        $this->assertSame(UserRole::TechnicalTeamMember, $target->fresh()->role);
        $this->assertSame((int) $technical->id, (int) $target->fresh()->team_id);
        $this->assertSame(TeamKind::Technical, TeamKinds::ofTeam($target->fresh()->team));
    }

    public function test_the_last_owner_cannot_be_demoted(): void
    {
        $owner = $this->owner();
        $technical = $this->technicalTeam();

        $this->expectException(LastAdminException::class);

        app(UserService::class)->updateAccess($owner, [
            'role' => UserRole::TechnicalTeamManager->value,
            'team_id' => $technical->id,
        ], $owner);
    }

    public function test_a_second_owner_may_be_demoted(): void
    {
        $owner = $this->owner();
        $second = $this->owner();
        $technical = $this->technicalTeam();

        app(UserService::class)->updateAccess($second, [
            'role' => UserRole::TechnicalTeamManager->value,
            'team_id' => $technical->id,
        ], $owner);

        $this->assertSame(UserRole::TechnicalTeamManager, $second->fresh()->role);
    }
}
