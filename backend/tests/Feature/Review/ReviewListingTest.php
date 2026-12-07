<?php

namespace Tests\Feature\Review;

use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests review listing test behavior with the application's test configuration.
 */
class ReviewListingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that provider review identifies the reviewed booking.
     */
    public function test_provider_review_identifies_the_reviewed_booking(): void
    {
        $profile = ProviderProfile::factory()->verified()->create();
        $review = Review::factory()->create(['provider_profile_id' => $profile->id]);
        $this->actingAs($profile->user)->getJson('/api/provider/reviews')->assertOk()
            ->assertJsonPath('data.0.booking_reference', $review->booking->booking_code)
            ->assertJsonPath('data.0.scheduled_date', $review->booking->scheduled_date->toDateString());
    }

    /**
     * Checks that public provider reviews only returns visible ones with a distribution.
     */
    public function test_public_provider_reviews_only_returns_visible_ones_with_a_distribution(): void
    {
        $profile = ProviderProfile::factory()->create();
        Review::factory()->create(['provider_profile_id' => $profile->id, 'rating' => 5]);
        Review::factory()->create(['provider_profile_id' => $profile->id, 'rating' => 5]);
        Review::factory()->create(['provider_profile_id' => $profile->id, 'rating' => 3]);
        Review::factory()->hidden()->create(['provider_profile_id' => $profile->id, 'rating' => 1]);

        $response = $this->getJson("/api/providers/{$profile->id}/reviews")->assertOk();

        $response->assertJsonCount(3, 'data');
        $this->assertSame(2, $response->json('meta.distribution.5'));
        $this->assertSame(1, $response->json('meta.distribution.3'));
        $this->assertSame(0, $response->json('meta.distribution.1'));
    }

    /**
     * Checks that a provider sees their own hidden reviews via their own endpoint.
     */
    public function test_a_provider_sees_their_own_hidden_reviews_via_their_own_endpoint(): void
    {
        $providerUser = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $providerUser->id]);
        Review::factory()->hidden()->create(['provider_profile_id' => $profile->id]);

        $this->actingAs($providerUser)
            ->getJson('/api/provider/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /**
     * Checks that a client can list their own written reviews.
     */
    public function test_a_client_can_list_their_own_written_reviews(): void
    {
        $client = User::factory()->client()->create();
        Review::factory()->create(['client_id' => $client->id]);
        Review::factory()->create(); // someone else's review

        $this->actingAs($client)
            ->getJson('/api/me/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
