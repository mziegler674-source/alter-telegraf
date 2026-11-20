<?php

namespace Database\Factories;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Nur fuer Tests. Adressen auf .invalid, damit nie jemand angeschrieben wird.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public const TEST_PASSWORD = 'Testpasswort-2026';

    public function definition(): array
    {
        return [
            'email' => 'konto-'.fake()->unique()->numberBetween(1000, 999999).'@test.invalid',
            'password_hash' => Hash::make(self::TEST_PASSWORD),
            'role' => User::ROLE_ADMIN,
            'restaurant_id' => Restaurant::factory(),
        ];
    }

    public function employee(): static
    {
        return $this->state(['role' => User::ROLE_EMPLOYEE]);
    }

    public function role(string $role): static
    {
        return $this->state(['role' => $role]);
    }
}
