<?php

namespace Tests\Feature\Provider;

use App\Models\ProviderProfile;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tests provider audit and payment information test behavior with the application's test
 * configuration.
 */
class ProviderAuditAndPaymentInformationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that provider audit includes own decisions and never another providers records.
     */
    public function test_provider_audit_includes_own_decisions_and_never_another_providers_records(): void
    {
        $provider = User::factory()->provider()->create();
        $other = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();
        $url = '/api/admin/users/'.$provider->id.'/suspend';

        $this->actingAs($other)->patchJson($url, ['reason_category' => 'policy_breach'])->assertForbidden();
        $this->actingAs($admin)->patchJson($url, [
            'reason_category' => 'other', 'basis' => 'account_review', 'days' => 3,
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson($url, [
            'reason_category' => 'policy_breach', 'basis' => 'account_review', 'days' => 3,
        ])->assertOk();
        $this->assertDatabaseHas('users', ['id' => $provider->id, 'suspension_reason' => 'Violation of platform policies']);
        $this->patchJson('/api/admin/users/'.$provider->id.'/activate')->assertOk();

        AuditLogger::provider($other, 'profile_updated', ['details' => 'Other provider only']);
        AuditLogger::provider($provider, 'booking_accepted', ['details' => 'BK-012']);

        $response = $this->actingAs($provider->fresh())->getJson('/api/provider/audit-logs?user_id='.$other->id)->assertOk();
        $response->assertJsonFragment(['action_label' => 'Accepted booking', 'details' => 'BK-012']);
        $response->assertJsonFragment(['action_label' => 'Account suspended']);
        $response->assertSee('Violation of platform policies')->assertDontSee('Other provider only');
        $response->assertDontSee($admin->full_name);
    }

    /**
     * Checks that payment information is owner only encrypted and editable.
     */
    public function test_payment_information_is_owner_only_encrypted_and_editable(): void
    {
        $owner = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $owner->id]);
        $other = User::factory()->provider()->create();
        ProviderProfile::factory()->verified()->create(['user_id' => $other->id]);
        $path = '/api/provider/payment-information';
        $payload = ['account_name' => 'Test Holder', 'account_number' => '09171234567', 'instructions' => 'Use the booking reference.'];

        $this->actingAs($owner)->postJson($path, ['account_name' => 'Test Holder'])->assertUnprocessable();
        $this->postJson($path, $payload)->assertOk()->assertJsonPath('data.account_number', $payload['account_number']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.account_number', $payload['account_number']);
        $raw = DB::table('provider_payment_methods')->where('provider_profile_id', $profile->id)->first();
        $this->assertNotSame($payload['account_number'], $raw->account_number);
        $this->assertSame('**** 4567', $raw->account_ref_masked);
        $this->getJson('/api/provider/payment-methods')->assertDontSee($payload['account_number']);
        $this->postJson($path, [...$payload, 'account_number' => '09999888877'])->assertOk();
        $this->getJson($path)->assertJsonPath('data.account_number', '09999888877');
        $this->actingAs($other)->getJson($path.'?provider_id='.$profile->id)->assertOk()->assertJsonPath('data', null);
        $this->actingAs(User::factory()->client()->create())->getJson($path)->assertForbidden();
    }
}
