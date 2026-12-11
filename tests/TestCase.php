<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\EnvironmentGuard;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Boot the application first so the guard reads the real configuration BEFORE any trait
        // (RefreshDatabase and friends) is allowed to migrate or wipe a database.
        $this->refreshApplication();
        EnvironmentGuard::assertSafe($this->app);

        parent::setUp();

        $this->withoutVite(); // views are rendered without a compiled asset manifest
    }

    /** A user with the given role (state method on UserFactory: admin(), projectManager(), stakeholder() or null = team member). */
    protected function makeUser(?string $state = null, ?Team $team = null, array $attributes = []): User
    {
        $factory = User::factory();

        if ($state !== null) {
            $factory = $factory->{$state}();
        }

        return $factory->create($attributes + ['team_id' => ($team ?? Team::factory()->create())->id]);
    }

    protected function signIn(?string $state = null, ?Team $team = null): User
    {
        $user = $this->makeUser($state, $team);
        $this->actingAs($user);

        return $user;
    }
}
