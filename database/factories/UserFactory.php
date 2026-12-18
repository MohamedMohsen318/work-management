<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    private static ?string $password = null;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->name();

        return [
            'name' => $name,
            'username' => Str::slug($name, '.').fake()->unique()->numberBetween(1, 9999),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'role' => UserRole::TechnicalTeamMember,
            'team_id' => Team::factory(),
            'locale' => 'en',
            'notify_by_email' => true,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function role(UserRole $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }

    public function admin(): static
    {
        return $this->state(fn (): array => ['role' => UserRole::Owner, 'team_id' => null]);
    }

    public function projectManager(): static
    {
        return $this->role(UserRole::TechnicalTeamManager);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function quiet(): static
    {
        return $this->state(fn (): array => ['notify_by_email' => false]);
    }

    public function operationsManager(): static
    {
        return $this->role(UserRole::OperationsTeamManager);
    }

    public function operationsMember(): static
    {
        return $this->role(UserRole::OperationsTeamMember);
    }
}
