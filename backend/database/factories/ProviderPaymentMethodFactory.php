<?php

namespace Database\Factories;

use App\Enums\PaymentMethodType;
use App\Models\ProviderPaymentMethod;
use App\Models\ProviderProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds provider payment method records for automated tests using Laravel factories.
 *
 * @extends Factory<ProviderPaymentMethod>
 */
class ProviderPaymentMethodFactory extends Factory
{
    protected $model = ProviderPaymentMethod::class;

    /**
     * Returns default values for a new provider payment method fixture. Laravel persists the
     * fixture only when the caller requests creation.
     */
    public function definition(): array
    {
        return [
            'provider_profile_id' => ProviderProfile::factory(),
            'type' => fake()->randomElement(PaymentMethodType::supportedValues()),
            'account_name' => fake()->name(),
            'account_ref_masked' => '**** '.fake()->numerify('####'),
            'qr_image_path' => null,
            'instructions' => fake()->optional(0.5)->sentence(),
            'is_default' => true,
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
