<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('test-password-123'),
            'remember_token' => Str::random(10),
            'role' => 'sales_engineer',
            'is_active' => true,
        ];
    }

    public function role(string $role, ?int $branchId = null): static
    {
        return $this->state(fn () => ['role' => $role, 'branch_id' => $branchId]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
