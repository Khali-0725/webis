<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Tests profile test behavior with the application's test configuration.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that password change requires current password and a strong replacement.
     */
    public function test_password_change_requires_current_password_and_a_strong_replacement(): void
    {
        $user = User::factory()->client()->create(['password' => 'OldPassword123!']);
        $payload = ['password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
        $this->actingAs($user)->postJson('/api/me/password', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/me/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'WeakPassword123',
            'password_confirmation' => 'WeakPassword123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/me/password', [...$payload, 'current_password' => 'OldPassword123!'])->assertOk();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewPassword123!', $user->fresh()->password));
    }

    /**
     * Checks that new user without an address can load their account.
     */
    public function test_new_user_without_an_address_can_load_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.address_line', null);
    }

    /**
     * Checks that user can update profile.
     */
    public function test_user_can_update_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/me/profile', [
                'first_name' => 'New',
                'last_name' => 'Name',
                'phone' => '09171234567',
                'address_line' => '12 Rizal Street',
            ])
            ->assertOk()
            ->assertJsonPath('data.first_name', 'New')
            ->assertJsonPath('data.phone', '09171234567')
            ->assertJsonPath('data.address_line', '12 Rizal Street');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'address_line' => '12 Rizal Street',
            'phone' => '09171234567',
        ]);
    }

    /**
     * Checks that changing email requires new verification.
     */
    public function test_changing_email_requires_new_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->patchJson('/api/me/profile', ['email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.email_verified', false);

        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    /**
     * Checks that updating other details keeps email verified.
     */
    public function test_updating_other_details_keeps_email_verified(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->patchJson('/api/me/profile', ['address_line' => '18 Mabini Street'])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);

        Notification::assertNothingSent();
    }

    /**
     * Checks that duplicate email is rejected without changing profile.
     */
    public function test_duplicate_email_is_rejected_without_changing_profile(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/me/profile', [
                'email' => $other->email,
                'address_line' => 'Should not persist',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertNull($user->fresh()->address_line);
    }
}
