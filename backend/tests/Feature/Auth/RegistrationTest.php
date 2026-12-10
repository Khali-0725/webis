<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tests registration test behavior with the application's test configuration.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepares or reads payload data for this test suite. Receives $overrides.
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com',
            'phone' => '09171234567',
            'role' => 'client',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'accepted_terms' => true,
        ], $overrides);
    }

    /**
     * Checks that registration succeeds even if the verification email fails to send.
     */
    public function test_registration_succeeds_even_if_the_verification_email_fails_to_send(): void
    {
        // Simulates a mail-provider failure (e.g. a rejected send) - the
        // account must still be created and the request must still succeed.
        Event::listen(Registered::class, function () {
            throw new \RuntimeException('Simulated mail provider failure.');
        });

        $this->postJson('/api/auth/register', $this->payload())
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', ['email' => 'juan@example.com']);
    }

    /**
     * Checks that a visitor can register as a client.
     */
    public function test_a_visitor_can_register_as_a_client(): void
    {
        $this->postJson('/api/auth/register', $this->payload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'client')
            ->assertJsonPath('data.home_path', '/client/dashboard');

        $user = User::where('email', 'juan@example.com')->firstOrFail();

        $this->assertSame(UserRole::Client, $user->role);
        $this->assertSame(UserStatus::Active, $user->status);
    }

    /**
     * Checks that a visitor can register as a provider.
     */
    public function test_a_visitor_can_register_as_a_provider(): void
    {
        $this->postJson('/api/auth/register', $this->payload([
            'email' => 'plumber@example.com',
            'role' => 'provider',
        ]))->assertCreated()
            ->assertJsonPath('data.role', 'provider');

        $profile = User::where('email', 'plumber@example.com')->firstOrFail()->providerProfile;
        $this->assertNotNull($profile);
        $this->assertNull($profile->agreement_accepted_at);
        $this->assertNull($profile->agreement_version);
    }

    /**
     * Checks that older clients may send a declined agreement without blocking registration.
     */
    public function test_provider_registration_ignores_the_legacy_agreement_field(): void
    {
        $this->postJson('/api/auth/register', $this->payload(['role' => 'provider', 'accepted_provider_agreement' => false]))
            ->assertCreated()->assertJsonPath('data.role', 'provider');
    }

    /**
     * Checks that password missing a required character is rejected.
     */
    public function test_password_missing_a_required_character_is_rejected(): void
    {
        foreach (['Ab1!', 'password123!', 'PASSWORD123!', 'PasswordAbc!', 'Password123'] as $password) {
            $this->postJson('/api/auth/register', $this->payload([
                'password' => $password, 'password_confirmation' => $password,
            ]))->assertUnprocessable()->assertJsonValidationErrors('password');
        }
    }

    /**
     * Checks that passwords are hashed and never returned.
     */
    public function test_passwords_are_hashed_and_never_returned(): void
    {
        $response = $this->postJson('/api/auth/register', $this->payload());

        $user = User::where('email', 'juan@example.com')->firstOrFail();

        $this->assertNotSame('Password123!', $user->password);
        $this->assertTrue(Hash::check('Password123!', $user->password));
        $this->assertArrayNotHasKey('password', $response->json('data'));
    }

    /**
     * Checks that a visitor cannot register as an admin.
     */
    public function test_a_visitor_cannot_register_as_an_admin(): void
    {
        $this->postJson('/api/auth/register', $this->payload([
            'email' => 'attacker@example.com',
            'role' => 'admin',
        ]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'attacker@example.com']);
    }

    /**
     * Checks that registration rejects a duplicate email.
     */
    public function test_registration_rejects_a_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/auth/register', $this->payload(['email' => 'taken@example.com']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    /**
     * Checks that registration rejects a weak password.
     */
    public function test_registration_rejects_a_weak_password(): void
    {
        $this->postJson('/api/auth/register', $this->payload([
            'password' => 'abc',
            'password_confirmation' => 'abc',
        ]))->assertStatus(422)->assertJsonValidationErrors('password');
    }

    /**
     * Checks that registration rejects profanity in display name.
     */
    public function test_registration_rejects_profanity_in_display_name(): void
    {
        $this->postJson('/api/auth/register', $this->payload([
            'first_name' => 'Puta',
            'email' => 'bad-name@example.com',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('first_name');

        $this->assertDatabaseMissing('users', ['email' => 'bad-name@example.com']);
    }

    /**
     * Checks that registration rejects a mismatched confirmation.
     */
    public function test_registration_rejects_a_mismatched_confirmation(): void
    {
        $this->postJson('/api/auth/register', $this->payload([
            'password_confirmation' => 'DifferentPassword1',
        ]))->assertStatus(422)->assertJsonValidationErrors('password');
    }

    /**
     * Checks that registration rejects an invalid philippine mobile number.
     */
    public function test_registration_rejects_an_invalid_philippine_mobile_number(): void
    {
        $this->postJson('/api/auth/register', $this->payload(['phone' => '12345']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    /**
     * Checks that registration rejects country code and formatted mobile numbers.
     */
    public function test_registration_rejects_country_code_and_formatted_mobile_numbers(): void
    {
        foreach (['+639171234567', '0917 123 4567', '0917-123-4567'] as $phone) {
            $this->postJson('/api/auth/register', $this->payload([
                'phone' => $phone,
                'email' => str_replace(['+', ' ', '-'], '', $phone).'@example.com',
            ]))->assertStatus(422)->assertJsonValidationErrors('phone');
        }
    }

    /**
     * Checks that registration requires accepting the terms.
     */
    public function test_registration_requires_accepting_the_terms(): void
    {
        $this->postJson('/api/auth/register', $this->payload(['accepted_terms' => false]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('accepted_terms');
    }

    /**
     * Checks that a signed in user cannot register another account.
     */
    public function test_a_signed_in_user_cannot_register_another_account(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/auth/register', $this->payload(['email' => 'second@example.com']))
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }
}
