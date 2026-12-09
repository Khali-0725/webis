<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\AccountEventNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_account_changes_are_persisted_once_and_can_be_read_by_the_recipient(): void
    {
        $admin = User::factory()->admin()->create(['first_name' => 'Jamie', 'last_name' => 'Reyes']);
        $superAdmin = User::factory()->superAdmin()->create();
        $otherRecipient = User::factory()->superAdmin()->create();
        $this->actingAs($admin, 'web');

        $this->patchJson('/api/me/profile', ['phone' => '09171234567'])->assertOk();
        $this->patchJson('/api/me/profile', ['phone' => '09171234567'])->assertOk();
        $this->putJson('/api/me/password', [
            'current_password' => 'invalid', 'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
        ])->assertUnprocessable();
        $this->putJson('/api/me/password', [
            'current_password' => 'password', 'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
        ])->assertOk();
        $this->putJson('/api/me/password', [
            'current_password' => 'Secret123!', 'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
        ])->assertOk();

        $this->assertSame(2, $otherRecipient->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
        $legacy = new AccountEventNotification('report.submitted', 'Older unrelated notification.', '/admin/reports');
        $superAdmin->notify($legacy);
        $this->assertSame(3, $superAdmin->notifications()->count());

        // Switching users in the same test must start a fresh browser session.
        $this->flushSession();
        app('auth')->forgetGuards();
        $payload = $this->actingAs($superAdmin, 'web')->getJson('/api/notifications')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.unread_count', 2)
            ->assertJsonFragment(['message' => 'Jamie Reyes updated their account information.'])
            ->assertJsonFragment(['message' => 'Jamie Reyes changed their password.']);
        $this->assertNotEmpty($payload->json('data.0.created_at'));
        $this->assertStringNotContainsString('Secret123!', $payload->getContent());
        $this->assertStringNotContainsString('09171234567', $payload->getContent());

        $this->patchJson('/api/notifications/'.$otherRecipient->notifications()->first()->id.'/read')->assertNotFound();
        $this->patchJson('/api/notifications/'.$payload->json('data.0.id').'/read')->assertOk();
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.unread_count', 1);
        $this->assertNotNull($superAdmin->notifications()->findOrFail($payload->json('data.0.id'))->read_at);
        $this->assertSame(3, $superAdmin->notifications()->count());
    }

    public function test_super_admin_own_changes_do_not_generate_notifications(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin, 'web')->patchJson('/api/me/profile', ['first_name' => 'Maria'])->assertOk();
        $this->putJson('/api/me/password', [
            'current_password' => 'password', 'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
        ])->assertOk();

        $this->assertDatabaseCount('notifications', 0);
    }
}
