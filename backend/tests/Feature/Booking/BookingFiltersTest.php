<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests booking filters test behavior with the application's test configuration.
 */
class BookingFiltersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that name search filters before pagination and preserves provider scope.
     */
    public function test_name_search_filters_before_pagination_and_preserves_provider_scope(): void
    {
        $profile = ProviderProfile::factory()->verified()->create();
        $client = User::factory()->client()->create(['first_name' => 'Ethan', 'last_name' => 'Hayes']);
        $match = Booking::factory()->create(['provider_profile_id' => $profile->id, 'client_id' => $client->id]);
        Booking::factory()->create(['provider_profile_id' => $profile->id]);
        Booking::factory()->create(['client_id' => $client->id]);
        $this->actingAs($profile->user)->getJson('/api/bookings?search=Ethan%20Hayes&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $match->id);
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/bookings?search=Ethan%20Hayes&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
    }

    /**
     * Checks that admin filters bookings by provider category and date with sorting.
     */
    public function test_admin_filters_bookings_by_provider_category_and_date_with_sorting(): void
    {
        $admin = User::factory()->admin()->create();
        $provider = ProviderProfile::factory()->verified()->create();
        $otherProvider = ProviderProfile::factory()->verified()->create();
        $category = ServiceCategory::factory()->create();
        $otherCategory = ServiceCategory::factory()->create();
        $service = Service::factory()->create(['provider_profile_id' => $provider->id, 'service_category_id' => $category->id]);
        $otherService = Service::factory()->create(['provider_profile_id' => $otherProvider->id, 'service_category_id' => $otherCategory->id]);
        $first = Booking::factory()->create(['provider_profile_id' => $provider->id, 'service_id' => $service->id, 'scheduled_date' => '2026-11-10']);
        $second = Booking::factory()->create(['provider_profile_id' => $provider->id, 'service_id' => $service->id, 'scheduled_date' => '2026-11-12']);
        Booking::factory()->create(['provider_profile_id' => $otherProvider->id, 'service_id' => $otherService->id, 'scheduled_date' => '2026-11-11']);

        $this->actingAs($admin)->getJson("/api/bookings?provider_id={$provider->id}&category_id={$category->id}&start_date=2026-11-10&end_date=2026-11-12&sort=oldest")
            ->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);

        $this->actingAs($admin)->getJson('/api/bookings?start_date=2026-11-13&end_date=2026-11-10')
            ->assertUnprocessable();
    }

    /**
     * Checks that provider report queries only return own bookings within inclusive scheduled
     * dates.
     */
    public function test_provider_report_queries_only_return_own_bookings_within_inclusive_scheduled_dates(): void
    {
        $provider = ProviderProfile::factory()->verified()->create();
        $other = ProviderProfile::factory()->verified()->create();
        $attributes = ['provider_profile_id' => $provider->id];
        $start = Booking::factory()->create([...$attributes, 'scheduled_date' => '2026-12-06']);
        $end = Booking::factory()->create([...$attributes, 'scheduled_date' => '2026-12-08']);
        Booking::factory()->create([...$attributes, 'scheduled_date' => '2026-12-05']);
        Booking::factory()->create([...$attributes, 'scheduled_date' => '2026-12-09']);
        Booking::factory()->create(['provider_profile_id' => $other->id, 'scheduled_date' => '2026-12-07']);

        \App\Models\Payment::factory()->verified()->create([
            'booking_id' => $start->id,
            'client_id' => $start->client_id,
            'provider_profile_id' => $provider->id,
        ]);

        $path = '/api/bookings?start_date=2026-12-06&end_date=2026-12-08&per_page=1&sort=oldest&provider_id='.$other->id;
        $this->actingAs($provider->user)->getJson($path)
            ->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $start->id)
            ->assertJsonPath('data.0.provider_name', $provider->user->full_name)
            ->assertJsonPath('data.0.payment_status_label', 'Verified')
            ->assertJsonMissingPath('data.0.location')
            ->assertJsonMissingPath('data.0.payment');
        $this->getJson($path.'&page=2')->assertOk()->assertJsonPath('data.0.id', $end->id);
        $this->getJson('/api/bookings?start_date=2026-12-08&end_date=2026-12-06')->assertUnprocessable();
    }
}
