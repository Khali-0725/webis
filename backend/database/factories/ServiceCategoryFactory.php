<?php

namespace Database\Factories;

use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds service category records for automated tests using Laravel factories.
 *
 * @extends Factory<ServiceCategory>
 */
class ServiceCategoryFactory extends Factory
{
    protected $model = ServiceCategory::class;

    /**
     * Returns default values for a new service category fixture. Laravel persists the fixture only
     * when the caller requests creation.
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => ucwords($name),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'icon' => null,
            'min_price' => null,
            'max_price' => null,
            'is_active' => true,
            'sort_order' => 0,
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

    /**
     * Returns a factory configured for the with price range state. The caller can build or save
     * the resulting fixture.
     */
    public function withPriceRange(float $min, float $max): static
    {
        return $this->state(fn () => [
            'min_price' => $min,
            'max_price' => $max,
        ]);
    }
}
