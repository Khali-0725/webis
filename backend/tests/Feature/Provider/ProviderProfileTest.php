<?php

namespace Tests\Feature\Provider;

use App\Models\Barangay;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests provider profile test behavior with the application's test configuration.
 */
class ProviderProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that provider can view and update their own profile.
     */
    public function test_provider_can_view_and_update_their_own_profile(): void
    {
        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);
        $barangay = Barangay::factory()->create();

        $this->actingAs($user)->getJson('/api/provider/profile')->assertOk();

        $this->actingAs($user)
            ->patchJson('/api/provider/profile', [
                'business_name' => 'Josh Plumbing Services',
                'bio' => 'I repair residential plumbing and explain each job before work begins.',
                'base_barangay_id' => $barangay->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.business_name', 'Josh Plumbing Services')
            ->assertJsonPath('data.bio', 'I repair residential plumbing and explain each job before work begins.');
    }

    /**
     * Checks that provider can set birthdate and opt into public age.
     */
    public function test_provider_can_set_birthdate_and_opt_into_public_age(): void
    {
        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->patchJson('/api/provider/profile', [
                'birthdate' => now()->subYears(25)->toDateString(),
                'show_age_publicly' => true,
            ])
            ->assertOk();

        $this->assertTrue($response->json('data.show_age_publicly'));
        $this->assertNotNull($response->json('data.birthdate'));
    }

    /**
     * Checks that provider birthdate must be at least 18 years old.
     */
    public function test_provider_birthdate_must_be_at_least_18_years_old(): void
    {
        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson('/api/provider/profile', [
                'birthdate' => now()->subYears(17)->toDateString(),
            ])
            ->assertStatus(422);
    }

    /**
     * Checks that client cannot access provider profile routes.
     */
    public function test_client_cannot_access_provider_profile_routes(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)->getJson('/api/provider/profile')->assertStatus(403);
    }

    /**
     * Checks that provider can replace their skills.
     */
    public function test_provider_can_replace_their_skills(): void
    {
        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->putJson('/api/provider/skills', [
            'skills' => ['Pipe fitting', 'Leak repair'],
        ])->assertOk();

        $this->assertCount(2, $response->json('data.skills'));
    }

    /**
     * Checks that skills reject case insensitive duplicates.
     */
    public function test_skills_reject_case_insensitive_duplicates(): void
    {
        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->putJson('/api/provider/skills', ['skills' => ['Pipe fitting', 'pipe fitting']])
            ->assertStatus(422);
    }

    /**
     * Checks that provider can replace their service areas.
     */
    public function test_provider_can_replace_their_service_areas(): void
    {
        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);
        $barangays = Barangay::factory()->count(2)->create();

        $this->actingAs($user)
            ->putJson('/api/provider/service-areas', ['barangay_ids' => $barangays->pluck('id')->all()])
            ->assertOk()
            ->assertJsonCount(2, 'data.service_areas');
    }
}
