<?php

declare(strict_types=1);

namespace Tests;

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
     * A user with the given role. $state is a UserFactory state method (admin, projectManager, stakeholder, inactive,
     * quiet), a list of them, or null for a team member. Without a team the user joins the test's default team, so
     * two calls give two colleagues; pass Team::factory()->create() when a test needs a different team.
     * A team_id in $attributes (even null) wins over both.
     *
     * @param  string|list<string>|null  $state
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUser(string|array|null $state = null, ?Team $team = null, array $attributes = []): User
    {
        $factory = User::factory();

        foreach ((array) $state as $name) {
            $factory = $factory->{$name}();
        }

        if (! array_key_exists('team_id', $attributes)) {
            $attributes['team_id'] = ($team ?? $this->defaultTeam())->id;
        }

        return $factory->create($attributes);
    }

    /** @param  string|list<string>|null  $state */
    protected function signIn(string|array|null $state = null, ?Team $team = null): User
    {
        $user = $this->makeUser($state, $team);
        $this->actingAs($user);

        return $user;
    }
}
