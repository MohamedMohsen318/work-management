<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\Team;
use App\Models\User;
use App\Policies\SprintPolicy;
use Tests\TestCase;

/**
 * Who may see and manage a sprint, without a database. The visibility rule is the team plus the sprint's own creator
 * (paper 3.2.1); managing one is the owner's and the technical manager's, inside their own team (paper 3.3).
 */
class SprintPolicyTest extends TestCase
{
    private function user(UserRole $role, ?int $teamId, int $id = 10): User
    {
        return (new User)->forceFill(['id' => $id, 'role' => $role, 'team_id' => $teamId]);
    }

    private function sprint(int $teamId = 1, int $createdBy = 99): Sprint
    {
        $sprint = (new Sprint)->forceFill(['id' => 5, 'team_id' => $teamId, 'created_by' => $createdBy]);
        $sprint->setRelation('team', (new Team)->forceFill(['id' => $teamId, 'kind' => TeamKind::Technical]));

        return $sprint;
    }

    public function test_every_role_opens_the_sprints_page_and_the_list_is_scoped(): void
    {
        $policy = new SprintPolicy;

        foreach ([UserRole::Owner, UserRole::TechnicalTeamManager, UserRole::TechnicalTeamMember, UserRole::OperationsTeamMember] as $role) {
            $this->assertTrue($policy->viewAny($this->user($role, 1)), $role->value);
        }
    }

    public function test_who_can_see_a_sprint(): void
    {
        $policy = new SprintPolicy;
        $sprint = $this->sprint(1);

        $this->assertTrue($policy->view($this->user(UserRole::Owner, 2), $sprint), 'the owner sees every team');
        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamManager, 1), $sprint), 'a manager sees their own team');
        $this->assertFalse($policy->view($this->user(UserRole::TechnicalTeamManager, 2), $sprint), 'and no other team');
        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamMember, 1), $sprint));
        $this->assertFalse($policy->view($this->user(UserRole::TechnicalTeamMember, 2), $sprint));
        $this->assertFalse($policy->view($this->user(UserRole::TechnicalTeamMember, null), $sprint));
        // the rule is the team, not the role: an operations member of the sprint's own team sees it
        $this->assertTrue($policy->view($this->user(UserRole::OperationsTeamMember, 1), $sprint));
    }

    public function test_a_member_also_sees_a_sprint_they_created(): void
    {
        $policy = new SprintPolicy;

        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamMember, 2, 10), $this->sprint(1, 10)));
        $this->assertTrue($policy->view($this->user(UserRole::TechnicalTeamMember, null, 10), $this->sprint(1, 10)));
        $this->assertTrue($policy->view($this->user(UserRole::OperationsTeamMember, 1, 10), $this->sprint(1, 10)));
        $this->assertFalse($policy->view($this->user(UserRole::OperationsTeamMember, 2, 10), $this->sprint(1, 99)));
    }

    public function test_only_the_owner_and_the_teams_manager_manage_a_sprint(): void
    {
        $policy = new SprintPolicy;
        $sprint = $this->sprint(1);

        foreach (['update', 'complete'] as $ability) {
            $this->assertTrue($policy->{$ability}($this->user(UserRole::Owner, 2), $sprint), "$ability owner");
            $this->assertTrue($policy->{$ability}($this->user(UserRole::TechnicalTeamManager, 1), $sprint), "$ability the sprint's manager");
            $this->assertFalse($policy->{$ability}($this->user(UserRole::TechnicalTeamManager, 2), $sprint), "$ability another team's manager");
            $this->assertFalse($policy->{$ability}($this->user(UserRole::TechnicalTeamMember, 1), $sprint), "$ability member");
            $this->assertFalse($policy->{$ability}($this->user(UserRole::OperationsTeamMember, 1), $sprint), "$ability operations member");
        }

        $this->assertTrue($policy->create($this->user(UserRole::TechnicalTeamManager, 1)));
        $this->assertFalse($policy->create($this->user(UserRole::TechnicalTeamMember, 1)));
        $this->assertFalse($policy->create($this->user(UserRole::OperationsTeamManager, 1)));
        $this->assertTrue($policy->delete($this->user(UserRole::Owner, 1), $sprint));
        $this->assertFalse($policy->delete($this->user(UserRole::TechnicalTeamManager, 1), $sprint));
    }

    public function test_the_visibility_scope_matches_the_policy(): void
    {
        $clean = static fn (string $sql): string => str_replace(['`', '"'], '', $sql);

        // Only the owner is unrestricted: every other role is held to their own team and their own sprints.
        $owner = Sprint::query()->visibleTo($this->user(UserRole::Owner, 1));
        $manager = Sprint::query()->visibleTo($this->user(UserRole::TechnicalTeamManager, 1));
        $member = Sprint::query()->visibleTo($this->user(UserRole::TechnicalTeamMember, 7, 10));
        $lonely = Sprint::query()->visibleTo($this->user(UserRole::TechnicalTeamMember, null, 10));
        $operations = Sprint::query()->visibleTo($this->user(UserRole::OperationsTeamMember, 7, 10));

        $this->assertSame([], $owner->getBindings());
        $this->assertStringContainsString('sprints.created_by = ? or sprints.team_id = ?', $clean($manager->toSql()));
        $this->assertSame([10, 1], $manager->getBindings());
        $this->assertStringContainsString('sprints.created_by = ? or sprints.team_id = ?', $clean($member->toSql()));
        $this->assertSame([10, 7], $member->getBindings());
        $this->assertSame([10], $lonely->getBindings());
        $this->assertSame([10, 7], $operations->getBindings());
    }

    public function test_the_loaded_sprint_rule_matches_the_scope_rule(): void
    {
        $this->assertTrue($this->sprint(7, 99)->canBeSeenBy($this->user(UserRole::TechnicalTeamMember, 7)));
        $this->assertFalse($this->sprint(8, 99)->canBeSeenBy($this->user(UserRole::TechnicalTeamMember, 7)));
        $this->assertTrue($this->sprint(8, 10)->canBeSeenBy($this->user(UserRole::TechnicalTeamMember, 7, 10)));
        $this->assertTrue($this->sprint(7, 10)->canBeSeenBy($this->user(UserRole::OperationsTeamMember, 7, 10)));
        $this->assertFalse($this->sprint(8, 99)->canBeSeenBy($this->user(UserRole::OperationsTeamMember, 7, 10)));
    }
}
