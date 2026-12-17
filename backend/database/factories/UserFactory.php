<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function configure(): static
    {
        return $this->afterMaking(function (User $user): void {
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()]);
            }
        });
    }

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'account_type' => AccountType::Freelancer,
            'can_hire' => false,
            'can_provide_services' => true,
            'status' => UserStatus::Active,
            'title' => 'Compositor',
            'location' => 'Vancouver',
        ];
    }

    public function unverified(): static
    {
        return $this->afterMaking(function (User $user): void {
            $user->forceFill(['email_verified_at' => null]);
        });
    }

    public function studio(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::VfxStudio,
            'can_hire' => true,
            'can_provide_services' => true,
            'title' => 'Studio producer',
        ]);
    }

    public function production(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::ProductionCompany,
            'can_hire' => true,
            'can_provide_services' => false,
            'title' => 'Production supervisor',
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::Admin,
            'can_hire' => false,
            'can_provide_services' => false,
            'title' => 'Platform admin',
        ]);
    }
}
