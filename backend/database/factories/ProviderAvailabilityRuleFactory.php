<?php

namespace Database\Factories;

use App\Models\ProviderAvailabilityRule;
use App\Models\ProviderProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds provider availability rule records for automated tests using Laravel factories.
 *
 * @extends Factory<ProviderAvailabilityRule>
 */
class ProviderAvailabilityRuleFactory extends Factory
{
    protected $model = ProviderAvailabilityRule::class;

    /**
     * Returns default values for a new provider availability rule fixture. Laravel persists the
     * fixture only when the caller requests creation.
     */
    public function definition(): array
    {
        return [
            'provider_profile_id' => ProviderProfile::factory(),
            'day_of_week' => fake()->numberBetween(1, 5), // Mon-Fri default
            'start_time' => '08:00',
            'end_time' => '17:00',
            'slot_minutes' => 60,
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
