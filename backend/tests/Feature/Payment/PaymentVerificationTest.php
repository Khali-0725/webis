<?php

namespace Tests\Feature\Payment;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests payment verification test behavior with the application's test configuration.
 */
class PaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepares or reads proof submitted payment data for this test suite.
     *
     * @return array{0: User, 1: User, 2: Payment}
     */
    private function proofSubmittedPayment(): array
    {
        $client = User::factory()->client()->create();
        $providerUser = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $providerUser->id]);
        $booking = Booking::factory()->accepted()->create(['client_id' => $client->id, 'provider_profile_id' => $profile->id]);
        $payment = Payment::factory()->proofSubmitted()->create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'provider_profile_id' => $profile->id,
        ]);

        return [$client, $providerUser, $payment];
    }

    /**
     * Prepares or reads pending cash payment data for this test suite.
     *
     * @return array{0: User, 1: User, 2: Payment}
     */
    private function pendingCashPayment(): array
    {
        $client = User::factory()->client()->create();
        $providerUser = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $providerUser->id]);
        $booking = Booking::factory()->accepted()->create(['client_id' => $client->id, 'provider_profile_id' => $profile->id]);
        $payment = Payment::factory()->cash()->create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'provider_profile_id' => $profile->id,
        ]);

        return [$client, $providerUser, $payment];
    }

    /**
     * Checks that the provider can verify a submitted payment.
     */
    public function test_the_provider_can_verify_a_submitted_payment(): void
    {
        [$client, $providerUser, $payment] = $this->proofSubmittedPayment();

        $this->actingAs($providerUser)
            ->postJson("/api/payments/{$payment->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');
        $this->actingAs($client)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('data.0.data.event', 'payment.verified');
    }

    /**
     * Checks that the provider can verify a pending cash payment directly.
     */
    public function test_the_provider_can_verify_a_pending_cash_payment_directly(): void
    {
        [, $providerUser, $payment] = $this->pendingCashPayment();

        $this->actingAs($providerUser)
            ->postJson("/api/payments/{$payment->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'verified')
            ->assertJsonPath('data.settlement_method', 'cash');
    }

    /**
     * Checks that a pending online payment cannot be verified without a submitted proof.
     */
    public function test_a_pending_online_payment_cannot_be_verified_without_a_submitted_proof(): void
    {
        $client = User::factory()->client()->create();
        $providerUser = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $providerUser->id]);
        $booking = Booking::factory()->create(['client_id' => $client->id, 'provider_profile_id' => $profile->id]);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'provider_profile_id' => $profile->id,
        ]);

        $this->actingAs($providerUser)
            ->postJson("/api/payments/{$payment->id}/verify")
            ->assertStatus(409);
    }

    /**
     * Checks that the provider can reject a submitted payment.
     */
    public function test_the_provider_can_reject_a_submitted_payment(): void
    {
        [, $providerUser, $payment] = $this->proofSubmittedPayment();

        $this->actingAs($providerUser)
            ->postJson("/api/payments/{$payment->id}/reject", ['reason' => 'Amount does not match.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Amount does not match.');
    }

    /**
     * Checks that admin can also verify as a logged override.
     */
    public function test_admin_can_also_verify_as_a_logged_override(): void
    {
        [, , $payment] = $this->proofSubmittedPayment();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson("/api/payments/{$payment->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'verified');
    }

    /**
     * Checks that a stranger cannot verify someone elses payment.
     */
    public function test_a_stranger_cannot_verify_someone_elses_payment(): void
    {
        [, , $payment] = $this->proofSubmittedPayment();
        $strangerProviderUser = User::factory()->provider()->create();
        ProviderProfile::factory()->verified()->create(['user_id' => $strangerProviderUser->id]);

        $this->actingAs($strangerProviderUser)
            ->postJson("/api/payments/{$payment->id}/verify")
            ->assertStatus(403);
    }

    /**
     * Checks that a verified payment is immutable.
     */
    public function test_a_verified_payment_is_immutable(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$client, $providerUser, $payment] = $this->proofSubmittedPayment();

        $this->actingAs($providerUser)->postJson("/api/payments/{$payment->id}/verify")->assertOk();

        $this->actingAs($providerUser)
            ->postJson("/api/payments/{$payment->id}/verify")
            ->assertStatus(409);

        $this->actingAs($providerUser)
            ->postJson("/api/payments/{$payment->id}/reject", ['reason' => 'Changed my mind.'])
            ->assertStatus(409);

        $this->actingAs($client)
            ->post("/api/bookings/{$payment->booking_id}/payment/proof", [
                'proof' => \Illuminate\Http\UploadedFile::fake()->image('new.jpg'),
                'reference_number' => 'REF-NEW',
                'declared_amount' => $payment->amount,
            ])
            ->assertStatus(409);
    }
}
