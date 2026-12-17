<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\User;
use App\Policies\SprintPolicy;
use Tests\TestCase;

/** Who may see and manage a sprint, without a database (same rule shape as the tasks scope: team plus own, clients none). */
class SprintPolicyTest extends TestCase
{
    private function user(UserRole $role, ?int $teamId, int $id = 10): User
    {
        return (new User)->forceFill(['id' => $id, 'role' => $role, 'team_id' => $teamId]);
    }

    private function sprint(int $teamId = 1, int $createdBy = 99): Sprint
    {
        return (new Sprint)->forceFill(['id' => 5, 'team_id' => $teamId, 'created_by' => $createdBy]);
    }

    public function test_the_list_is_closed_to_clients_only(): void
    {
        $policy = new SprintPolicy;

        foreach ([UserRole::Owner, UserRole::TechnicalTeamManager, UserRole::TechnicalTeamMember] as $role) {
            $this->assertTrue($policy->viewAny($this->user($role, 1)), $role->value);
        }

        // Every role opens the sprints page now; the list itself is scoped (paper 3.2.1).
        $this->assertTrue($policy->viewAny($this->user(UserRole::OperationsTeamMember, 1)));
    }

    public function test_who_can_see_a_sprint(): void
    {
        $policy = new SprintPolicy;
        $sprint = $this->sprint(1);

        $this->assertTrue($policy->view($this->user(UserRole::Owner, 2), $sprint));
        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamManager, 2), $sprint));
        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamMember, 1), $sprint));
        $this->assertFalse($policy->view($this->user(UserRole::TechnicalTeamMember, 2), $sprint));
        $this->assertFalse($policy->view($this->user(UserRole::TechnicalTeamMember, null), $sprint));
        $this->assertFalse($policy->view($this->user(UserRole::OperationsTeamMember, 1), $sprint));
    }

    public function test_a_member_also_sees_a_sprint_they_created(): void
    {
        $policy = new SprintPolicy;

        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamMember, 2, 10), $this->sprint(1, 10)));
        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamMember, null, 10), $this->sprint(1, 10)));
        $this->assertFalse($policy->view($this->user(UserRole::OperationsTeamMember, 1, 10), $this->sprint(1, 10)));
    }

    public function test_only_managers_manage_a_sprint(): void
    {
        $policy = new SprintPolicy;
        $sprint = $this->sprint(1);

        foreach (['update', 'complete'] as $ability) {
            $this->assertTrue($policy->{$ability}($this->user(UserRole::Owner, 2), $sprint), "$ability admin");
            $this->assertTrue($policy->{$ability}($this->user(UserRole::TechnicalTeamManager, 2), $sprint), "$ability pm");
            $this->assertFalse($policy->{$ability}($this->user(UserRole::TechnicalTeamMember, 1), $sprint), "$ability teammate");
            $this->assertFalse($policy->{$ability}($this->user(UserRole::OperationsTeamMember, 1), $sprint), "$ability client");
        }

        $this->assertTrue($policy->create($this->user(UserRole::TechnicalTeamManager, 1)));
        $this->assertFalse($policy->create($this->user(UserRole::TechnicalTeamMember, 1)));
        $this->assertTrue($policy->delete($this->user(UserRole::Owner, 1), $sprint));
        $this->assertFalse($policy->delete($this->user(UserRole::TechnicalTeamManager, 1), $sprint));
    }

    public function test_the_visibility_scope_matches_the_policy(): void
    {
        $clean = static fn (string $sql): string => str_replace(['`', '"'], '', $sql);

        $manager = Sprint::query()->visibleTo($this->user(UserRole::TechnicalTeamManager, 1));
        $member = Sprint::query()->visibleTo($this->user(UserRole::TechnicalTeamMember, 7, 10));
        $lonely = Sprint::query()->visibleTo($this->user(UserRole::TechnicalTeamMember, null, 10));
        $client = Sprint::query()->visibleTo($this->user(UserRole::OperationsTeamMember, 7, 10));

        $this->assertSame([], $manager->getBindings());
        $this->assertStringContainsString('sprints.created_by = ? or sprints.team_id = ?', $clean($member->toSql()));
        $this->assertSame([10, 7], $member->getBindings());
        $this->assertSame([10], $lonely->getBindings());
        $this->assertStringContainsString('1 = 0', $client->toSql());
    }

    public function test_the_loaded_sprint_rule_matches_the_scope_rule(): void
    {
        $this->assertTrue($this->sprint(7, 99)->canBeSeenBy($this->user(UserRole::TechnicalTeamMember, 7)));
        $this->assertFalse($this->sprint(8, 99)->canBeSeenBy($this->user(UserRole::TechnicalTeamMember, 7)));
        $this->assertTrue($this->sprint(8, 10)->canBeSeenBy($this->user(UserRole::TechnicalTeamMember, 7, 10)));
        $this->assertFalse($this->sprint(7, 10)->canBeSeenBy($this->user(UserRole::OperationsTeamMember, 7, 10)));
    }
}
