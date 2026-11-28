<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Test-only factory. Never used to seed real environments (D-010).
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_SUSPENDED, 'suspended_at' => now()]);
    }

    /** Attach roles by slug (roles must be seeded: RbacSeeder). */
    public function withRoles(string ...$slugs): static
    {
        return $this->afterCreating(function (User $user) use ($slugs) {
            $user->roles()->attach(Role::whereIn('slug', $slugs)->pluck('id'));
            $user->unsetRelation('roles');
        });
    }
}
