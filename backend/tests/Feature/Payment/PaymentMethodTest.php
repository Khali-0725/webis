<?php

namespace Tests\Feature\Payment;

use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tests payment method test behavior with the application's test configuration.
 */
class PaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepares or reads provider with profile data for this test suite.
     */
    private function providerWithProfile(): array
    {
        $user = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $user->id]);

        return [$user, $profile];
    }

    /**
     * Checks that provider can add a payment method with a qr image.
     */
    public function test_provider_can_add_a_payment_method_with_a_qr_image(): void
    {
        Storage::fake('local');
        [$user] = $this->providerWithProfile();

        $response = $this->actingAs($user)->post('/api/provider/payment-methods', [
            'type' => 'gcash',
            'account_name' => 'Juan Dela Cruz',
            'account_ref_masked' => '**** 1234',
            'is_default' => true,
            'qr_image' => UploadedFile::fake()->image('qr.jpg'),
        ]);

        $response->assertStatus(201);
        $this->assertNotNull($response->json('data.qr_image_url'));
        $this->assertDatabaseHas('provider_payment_methods', [
            'account_name' => 'Juan Dela Cruz',
            'is_default' => true,
        ]);
    }

    /**
     * Checks that bank transfer cannot be added.
     */
    public function test_bank_transfer_cannot_be_added(): void
    {
        [$user] = $this->providerWithProfile();

        $this->actingAs($user)->postJson('/api/provider/payment-methods', [
            'type' => 'bank',
            'account_name' => 'Juan Dela Cruz',
            'account_ref_masked' => 'BPI **** 5678',
        ])->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    /**
     * Checks that qr based method requires a qr image.
     */
    public function test_qr_based_method_requires_a_qr_image(): void
    {
        [$user] = $this->providerWithProfile();

        $this->actingAs($user)->postJson('/api/provider/payment-methods', [
            'type' => 'gcash',
            'account_name' => 'Juan Dela Cruz',
        ])->assertStatus(422);
    }

    /**
     * Checks that setting a new default unsets the previous one.
     */
    public function test_setting_a_new_default_unsets_the_previous_one(): void
    {
        Storage::fake('local');
        [$user, $profile] = $this->providerWithProfile();

        $first = $profile->paymentMethods()->create([
            'type' => 'gcash',
            'account_name' => 'First',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)->post('/api/provider/payment-methods', [
            'type' => 'maya',
            'account_name' => 'Second',
            'is_default' => true,
            'qr_image' => UploadedFile::fake()->image('second-qr.jpg'),
        ])->assertStatus(201);

        $this->assertFalse($first->fresh()->is_default);
    }

    /**
     * Checks that a provider cannot update another providers payment method.
     */
    public function test_a_provider_cannot_update_another_providers_payment_method(): void
    {
        [, $ownerProfile] = $this->providerWithProfile();
        [$intruder] = $this->providerWithProfile();

        $method = $ownerProfile->paymentMethods()->create([
            'type' => 'bank',
            'account_name' => 'Owner',
            'is_active' => true,
        ]);

        $this->actingAs($intruder)
            ->patchJson("/api/provider/payment-methods/{$method->id}", ['account_name' => 'Hijacked'])
            ->assertStatus(403);
    }
}
