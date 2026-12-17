<?php

declare(strict_types=1);

namespace Tests;

use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\EnvironmentGuard;
use Tests\Support\QaWorld;

abstract class TestCase extends BaseTestCase
{
    private ?Team $qaDefaultTeam = null;

    private ?QaWorld $qaWorldInstance = null;

    protected function setUp(): void
    {
        // Boot the application first so the guard reads the real configuration BEFORE any trait
        // (RefreshDatabase and friends) is allowed to migrate or wipe a database.
        $this->refreshApplication();
        EnvironmentGuard::assertSafe($this->app);

        parent::setUp();

        $this->withoutVite(); // views are rendered without a compiled asset manifest
    }

    /** The team makeUser() puts people in when a test does not name one: one per test, created on first use. */
    protected function defaultTeam(): Team
    {
        return $this->qaDefaultTeam ??= Team::factory()->create();
    }

    /** The lazy, memoised permission scenario of this test (see QaWorld). */
    protected function qaWorld(): QaWorld
    {
        return $this->qaWorldInstance ??= QaWorld::lazy();
    }

    /**
     * A user with the given role. $state names a role in the five-role world (owner, technicalManager,
     * operationsManager, technicalMember, operationsMember) or a factory state (inactive, quiet); the four old names
     * (admin, projectManager, teamMember, stakeholder) still work and are mapped, so a test that has not been
     * re-pointed yet keeps testing something real instead of failing on a missing method.
     *
     * Without a team the user joins the test's default team, so two calls give two colleagues; pass
     * Team::factory()->create() when a test needs a different team. A team_id in $attributes (even null) wins.
     *
     * @param  string|list<string>|null  $state
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUser(string|array|null $state = null, ?Team $team = null, array $attributes = []): User
    {
        $states = (array) $state;
        $factory = User::factory();

        foreach ($states as $name) {
            if (in_array($name, ['inactive', 'quiet'], true)) {
                $factory = $factory->{$name}();
            }
        }

        $attributes += ['role' => $this->roleFor($states)];

        if (! array_key_exists('team_id', $attributes)) {
            $attributes['team_id'] = ($team ?? $this->defaultTeam())->id;
        }

        return $factory->create($attributes);
    }

    /** @param  list<string>  $states */
    private function roleFor(array $states): UserRole
    {
        return match (true) {
            in_array('owner', $states, true), in_array('admin', $states, true) => UserRole::Owner,
            in_array('technicalManager', $states, true), in_array('projectManager', $states, true) => UserRole::TechnicalTeamManager,
            in_array('operationsManager', $states, true) => UserRole::OperationsTeamManager,
            in_array('operationsMember', $states, true), in_array('outsider', $states, true) => UserRole::OperationsTeamMember,
            default => UserRole::TechnicalTeamMember,
        };
    }

    /** @param  string|list<string>|null  $state */
    protected function signIn(string|array|null $state = null, ?Team $team = null): User
    {
        $user = $this->makeUser($state, $team);
        $this->actingAs($user);

        return $user;
    }

    /**
     * The person who opens a ticket: in the five-role model intake is operations work, so this signs in an operations
     * member of an operations team.
     */
    protected function signInIntake(): User
    {
        return $this->signIn('operationsMember', team: Team::factory()->operations()->create());
    }

    /** A colleague of the same role and team as the given person. */
    protected function colleagueOf(User $user, ?Team $team = null): User
    {
        return $this->makeUser($user->role->value, $team ?? $user->team);
    }
}
