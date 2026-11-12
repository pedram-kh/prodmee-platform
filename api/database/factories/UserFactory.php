<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'platform_role' => PlatformRole::None,
            'status' => UserStatus::Active,
            'locale' => Locale::En,
        ];
    }

    public function invited(): static
    {
        return $this->state(['status' => UserStatus::Invited]);
    }

    public function disabled(): static
    {
        return $this->state(['status' => UserStatus::Disabled]);
    }

    public function spanish(): static
    {
        return $this->state(['locale' => Locale::Es]);
    }

    public function platformAdmin(): static
    {
        return $this->state(['platform_role' => PlatformRole::Admin]);
    }
}
