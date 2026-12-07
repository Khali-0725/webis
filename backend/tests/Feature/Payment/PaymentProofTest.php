<?php

namespace Tests\Feature\Payment;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tests payment proof test behavior with the application's test configuration.
 */
class PaymentProofTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepares or reads booking with payment data for this test suite.
     *
     * @return array{0: User, 1: User, 2: Booking, 3: Payment}
     */
    private function bookingWithPayment(): array
    {
        $client = User::factory()->client()->create();
        $providerUser = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $providerUser->id]);
        $booking = Booking::factory()->accepted()->create(['client_id' => $client->id, 'provider_profile_id' => $profile->id]);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'provider_profile_id' => $profile->id,
        ]);

        return [$client, $providerUser, $booking, $payment];
    }

    /**
     * Checks that client can submit payment proof.
     */
    public function test_client_can_submit_payment_proof(): void
    {
        Storage::fake('local');
        [$client, $provider, $booking, $payment] = $this->bookingWithPayment();

        $this->actingAs($client)
            ->post("/api/bookings/{$booking->id}/payment/proof", [
                'proof' => UploadedFile::fake()->image('proof.jpg'),
                'reference_number' => 'REF-12345',
                'declared_amount' => $payment->amount,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'proof_submitted')
            ->assertJsonPath('data.reference_number', 'REF-12345');

        $this->assertDatabaseCount('payment_proofs', 1);
        $this->actingAs($provider)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.data.event', 'payment.proof_submitted');
        $this->actingAs($client)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('meta.unread_count', 0);
    }

    /**
     * Checks that a php file disguised as an image is rejected.
     */
    public function test_a_php_file_disguised_as_an_image_is_rejected(): void
    {
        Storage::fake('local');
        [$client, , $booking] = $this->bookingWithPayment();

        $this->actingAs($client)
            ->post("/api/bookings/{$booking->id}/payment/proof", [
                'proof' => UploadedFile::fake()->create('proof.php', 10, 'image/jpeg'),
                'reference_number' => 'REF-12345',
                'declared_amount' => \App\Models\Payment::where('booking_id', $booking->id)->value('amount'),
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('payment_proofs', 0);
    }

    /**
     * Checks that resubmitting a proof supersedes the previous one.
     */
    public function test_resubmitting_a_proof_supersedes_the_previous_one(): void
    {
        Storage::fake('local');
        [$client, $provider, $booking, $payment] = $this->bookingWithPayment();

        $this->actingAs($client)->post("/api/bookings/{$booking->id}/payment/proof", [
            'proof' => UploadedFile::fake()->image('first.jpg'),
            'reference_number' => 'FIRST-123',
            'declared_amount' => $payment->amount,
        ])->assertOk();

        $this->actingAs($client)->post("/api/bookings/{$booking->id}/payment/proof", [
            'proof' => UploadedFile::fake()->image('duplicate.jpg'),
            'reference_number' => 'DUP-123',
            'declared_amount' => $payment->amount,
        ])->assertStatus(409);

        $this->actingAs($provider)->postJson("/api/payments/{$payment->id}/reject", ['reason' => 'Unreadable image'])->assertOk();

        $this->actingAs($client)->post("/api/bookings/{$booking->id}/payment/proof", [
            'proof' => UploadedFile::fake()->image('second.jpg'),
            'reference_number' => 'SECOND-123',
            'declared_amount' => $payment->amount,
        ])->assertOk();

        $this->assertDatabaseCount('payment_proofs', 2);
        $this->assertSame(1, \App\Models\PaymentProof::whereNull('superseded_at')->count());
    }

    /**
     * Checks that proof cannot be submitted for a cash booking.
     */
    public function test_proof_cannot_be_submitted_for_a_cash_booking(): void
    {
        Storage::fake('local');
        $client = User::factory()->client()->create();
        $providerUser = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $providerUser->id]);
        $booking = Booking::factory()->create(['client_id' => $client->id, 'provider_profile_id' => $profile->id]);
        Payment::factory()->cash()->create([
            'booking_id' => $booking->id,
            'client_id' => $client->id,
            'provider_profile_id' => $profile->id,
        ]);

        $this->actingAs($client)
            ->post("/api/bookings/{$booking->id}/payment/proof", [
                'proof' => UploadedFile::fake()->image('proof.jpg'),
                'reference_number' => 'CASH-123',
                'declared_amount' => '100.00',
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('payment_proofs', 0);
    }

    /**
     * Checks that someone else cannot submit proof for a booking that is not theirs.
     */
    public function test_someone_else_cannot_submit_proof_for_a_booking_that_is_not_theirs(): void
    {
        Storage::fake('local');
        [, , $booking] = $this->bookingWithPayment();
        $stranger = User::factory()->client()->create();

        $this->actingAs($stranger)
            ->post("/api/bookings/{$booking->id}/payment/proof", [
                'proof' => UploadedFile::fake()->image('proof.jpg'),
                'reference_number' => 'REF-123',
                'declared_amount' => \App\Models\Payment::where('booking_id', $booking->id)->value('amount'),
            ])
            ->assertStatus(403);
    }
}
