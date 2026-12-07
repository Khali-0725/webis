<?php

namespace Tests\Feature\Public;

use App\Models\Barangay;
use App\Models\ProviderProfile;
use App\Models\ProviderWorkExperience;
use App\Models\ProviderServiceArea;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests provider directory test behavior with the application's test configuration.
 */
class ProviderDirectoryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that only verified providers are listed.
     */
    public function test_only_verified_providers_are_listed(): void
    {
        ProviderProfile::factory()->verified()->create(['business_name' => 'Verified Plumbing']);
        ProviderProfile::factory()->create(['business_name' => 'Pending Plumbing']);

        $response = $this->getJson('/api/providers')->assertOk();

        $names = collect($response->json('data'))->pluck('business_name');

        $this->assertTrue($names->contains('Verified Plumbing'));
        $this->assertFalse($names->contains('Pending Plumbing'));
    }

    /**
     * Checks that search matches business name.
     */
    public function test_search_matches_business_name(): void
    {
        ProviderProfile::factory()->verified()->create(['business_name' => 'Ace Electricians']);
        ProviderProfile::factory()->verified()->create(['business_name' => 'Zen Cleaning']);

        $response = $this->getJson('/api/providers?search=Ace')->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    /**
     * Checks that filter by barangay.
     */
    public function test_filter_by_barangay(): void
    {
        $barangay = Barangay::factory()->create();
        ProviderProfile::factory()->verified()->create(['base_barangay_id' => $barangay->id]);
        ProviderProfile::factory()->verified()->create();

        $response = $this->getJson("/api/providers?barangay_id={$barangay->id}")->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    /**
     * Checks that public map uses only configured service area centers.
     */
    public function test_public_map_uses_only_configured_service_area_centers(): void
    {
        $base = Barangay::factory()->create(['municipality' => 'Tanza', 'latitude' => 14.31, 'longitude' => 120.86]);
        $area = Barangay::factory()->create(['municipality' => 'Naic', 'latitude' => 14.32, 'longitude' => 120.77]);
        $provider = ProviderProfile::factory()->verified()->create([
            'base_barangay_id' => $base->id, 'latitude' => 1.2345, 'longitude' => 2.3456,
        ]);
        ProviderServiceArea::create(['provider_profile_id' => $provider->id, 'barangay_id' => $area->id]);
        Service::factory()->published()->create(['provider_profile_id' => $provider->id]);
        $pending = ProviderProfile::factory()->create();
        Service::factory()->published()->create(['provider_profile_id' => $pending->id]);

        $this->getJson('/api/providers-map?municipality=Naic')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.provider_id', $provider->id)
            ->assertJsonPath('data.0.latitude', '14.3200000')
            ->assertDontSee('1.2345');
    }

    /**
     * Checks that age is hidden by default and birthdate is never public.
     */
    public function test_age_is_hidden_by_default_and_birthdate_is_never_public(): void
    {
        $provider = ProviderProfile::factory()->verified()->create([
            'birthdate' => now()->subYears(30)->toDateString(),
            'show_age_publicly' => false,
        ]);

        $response = $this->getJson("/api/providers/{$provider->id}")->assertOk();

        $this->assertNull($response->json('data.age'));
        $this->assertArrayNotHasKey('birthdate', $response->json('data'));
    }

    /**
     * Checks that age is shown when provider opts in.
     */
    public function test_age_is_shown_when_provider_opts_in(): void
    {
        $provider = ProviderProfile::factory()->verified()->create([
            'birthdate' => now()->subYears(30)->toDateString(),
            'show_age_publicly' => true,
        ]);

        $response = $this->getJson("/api/providers/{$provider->id}")->assertOk();

        $this->assertEquals(30, $response->json('data.age'));
        $this->assertArrayNotHasKey('birthdate', $response->json('data'));
    }

    /**
     * Checks that work experience is visible on the public provider profile.
     */
    public function test_work_experience_is_visible_on_the_public_provider_profile(): void
    {
        $provider = ProviderProfile::factory()->verified()->create();
        ProviderWorkExperience::factory()->create([
            'provider_profile_id' => $provider->id,
            'role_title' => 'Electrician',
        ]);

        $response = $this->getJson("/api/providers/{$provider->id}")->assertOk();

        $this->assertCount(1, $response->json('data.work_experiences'));
        $this->assertEquals('Electrician', $response->json('data.work_experiences.0.role_title'));
    }
}
