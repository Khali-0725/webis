<?php

namespace Database\Factories;

use App\Models\Barangay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds barangay records for automated tests using Laravel factories.
 *
 * @extends Factory<Barangay>
 */
class BarangayFactory extends Factory
{
    protected $model = Barangay::class;

    /**
     * Returns default values for a new barangay fixture. Laravel persists the fixture only when
     * the caller requests creation.
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city(),
            'municipality' => 'Tanza',
            'province' => 'Cavite',
            'latitude' => fake()->latitude(14.25, 14.40),
            'longitude' => fake()->longitude(120.80, 120.95),
            'is_active' => true,
        ];
    }

    /**
     * Returns a factory configured for the inactive state. The caller can build or save the
     * resulting fixture.
     */
    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
