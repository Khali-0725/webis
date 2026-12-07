<?php

namespace Tests\Feature\Provider;

use App\Models\Payment;
use App\Models\ProviderProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests earnings test behavior with the application's test configuration.
 */
class EarningsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that provider sees only their own verified earnings.
     */
    public function test_provider_sees_only_their_own_verified_earnings(): void
    {
        $mine = ProviderProfile::factory()->verified()->create();
        $theirs = ProviderProfile::factory()->create();

        Payment::factory()->verified()->create(['provider_profile_id' => $mine->id, 'amount' => 1000]);
        Payment::factory()->verified()->create(['provider_profile_id' => $theirs->id, 'amount' => 9999]);
        Payment::factory()->create(['provider_profile_id' => $mine->id, 'amount' => 500]); // pending, must not count

        $response = $this->actingAs($mine->user)
            ->getJson('/api/provider/earnings/summary')
            ->assertOk();

        $this->assertEquals(1000, $response->json('data.total_earnings'));
        $this->assertEquals(1, $response->json('data.verified_count'));
    }

    /**
     * Checks that earnings over time is scoped to the caller.
     */
    public function test_earnings_over_time_is_scoped_to_the_caller(): void
    {
        $mine = ProviderProfile::factory()->verified()->create();
        $theirs = ProviderProfile::factory()->create();

        Payment::factory()->verified()->create(['provider_profile_id' => $mine->id, 'amount' => 300]);
        Payment::factory()->verified()->create(['provider_profile_id' => $theirs->id, 'amount' => 5000]);

        $response = $this->actingAs($mine->user)
            ->getJson('/api/provider/earnings/over-time')
            ->assertOk();

        $rows = $response->json('data');
        $this->assertCount(1, $rows);
        $this->assertEquals(300, $rows[0]['total']);
    }

    /**
     * Checks that transactions and breakdown are scoped to provider.
     */
    public function test_transactions_and_breakdown_are_scoped_to_provider(): void
    {
        $mine = ProviderProfile::factory()->verified()->create();
        $other = ProviderProfile::factory()->verified()->create();
        Payment::factory()->verified()->create(['provider_profile_id' => $mine->id, 'amount' => 250]);
        Payment::factory()->verified()->create(['provider_profile_id' => $other->id, 'amount' => 900]);
        Payment::factory()->create(['provider_profile_id' => $mine->id, 'amount' => 100]);

        $this->actingAs($mine->user)->getJson('/api/provider/earnings/summary')
            ->assertOk()->assertJsonPath('data.total_earnings', 250)
            ->assertJsonPath('data.pending_amount', 100);
        $this->actingAs($mine->user)->getJson('/api/provider/earnings/transactions')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount', '250.00');
    }

    /**
     * Checks that a client is forbidden.
     */
    public function test_a_client_is_forbidden(): void
    {
        $client = \App\Models\User::factory()->client()->create();

        $this->actingAs($client)
            ->getJson('/api/provider/earnings/summary')
            ->assertForbidden();
    }
}
