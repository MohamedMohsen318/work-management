<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TeamKind;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Team> */
class TeamFactory extends Factory
{
    protected $model = Team::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true).' Team';

        return ['name' => Str::title($name), 'slug' => Str::slug($name), 'kind' => TeamKind::Technical];
    }

    public function technical(): static
    {
        return $this->state(fn (): array => ['kind' => TeamKind::Technical]);
    }

    public function operations(): static
    {
        return $this->state(fn (): array => ['kind' => TeamKind::Operations]);
    }
}
