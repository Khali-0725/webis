<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Builds user records for automated tests using Laravel factories.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    /**
     * `role` and `status` are intentionally NOT mass-assignable on the model
     * (a user must never be able to set their own role). Factories legitimately
     * need to set them, so instances are force-filled here. Casts still apply.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = [])
    {
        $model = $this->modelName();

        return (new $model)->forceFill($attributes);
    }

    /**
     * Returns default values for a new user fixture. Laravel persists the fixture only when the caller requests creation.
     *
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
            'phone' => '09'.fake()->numerify('#########'),
            'avatar_path' => null,
            'role' => UserRole::Client,
            'status' => UserStatus::Active,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Returns a factory configured for the client state. The caller can build or save the
     * resulting fixture.
     */
    public function client(): static
    {
        return $this->state(fn () => ['role' => UserRole::Client]);
    }

    /**
     * Returns a factory configured for the provider state. The caller can build or save the
     * resulting fixture.
     */
    public function provider(): static
    {
        return $this->state(fn () => ['role' => UserRole::Provider]);
    }

    /**
     * Returns a factory configured for the admin state. The caller can build or save the resulting
     * fixture.
     */
    public function admin(): static
    {
        return $this->state(fn () => ['role' => UserRole::Admin]);
    }

    /**
     * Returns a factory configured for the super admin state. The caller can build or save the
     * resulting fixture.
     */
    public function superAdmin(): static
    {
        return $this->state(fn () => ['role' => UserRole::SuperAdmin]);
    }

    /**
     * Returns a factory configured for the suspended state. The caller can build or save the
     * resulting fixture.
     */
    public function suspended(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Suspended]);
    }

    /**
     * Returns a factory configured for the unverified state. The caller can build or save the
     * resulting fixture.
     */
    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
