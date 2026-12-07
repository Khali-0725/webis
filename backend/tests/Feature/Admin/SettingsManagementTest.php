<?php

namespace Tests\Feature\Admin;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests settings management test behavior with the application's test configuration.
 */
class SettingsManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that admin can list settings.
     */
    public function test_admin_can_list_settings(): void
    {
        $admin = User::factory()->admin()->create();
        SystemSetting::create(['key' => 'platform.name', 'value' => 'WEBIS']);

        $this->actingAs($admin)
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonFragment(['key' => 'platform.name']);
    }

    /**
     * Checks that admin can update a known setting and it persists.
     */
    public function test_admin_can_update_a_known_setting_and_it_persists(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->putJson('/api/admin/settings', [
                'settings' => [['key' => 'booking.min_lead_hours', 'value' => 48]],
            ])
            ->assertOk()
            ->assertJsonFragment(['key' => 'booking.min_lead_hours']);

        $this->assertEquals(48, SystemSetting::getValue('booking.min_lead_hours'));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'settings.updated',
        ]);
    }

    /**
     * Checks that super admin can clear the public announcement.
     */
    public function test_super_admin_can_clear_the_public_announcement(): void
    {
        $admin = User::factory()->superAdmin()->create();
        SystemSetting::create(['key' => 'platform.announcement', 'value' => 'Old notice']);

        $this->actingAs($admin)
            ->putJson('/api/admin/settings', [
                'settings' => [['key' => 'platform.announcement', 'value' => '']],
            ])
            ->assertOk();

        $this->assertSame('', SystemSetting::getValue('platform.announcement'));
        $this->getJson('/api/announcement')->assertOk()->assertJsonPath('data.text', '');
    }

    /**
     * Checks that invalid announcement shows its field error without saving other settings.
     */
    public function test_invalid_announcement_shows_its_field_error_without_saving_other_settings(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->putJson('/api/admin/settings', [
                'settings' => [
                    ['key' => 'platform.name', 'value' => 'WEBIS'],
                    ['key' => 'platform.announcement', 'value' => str_repeat('a', 501)],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.1.value');

        $this->assertDatabaseMissing('system_settings', ['key' => 'platform.name']);
    }

    /**
     * Checks that an unknown setting key is rejected.
     */
    public function test_an_unknown_setting_key_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->putJson('/api/admin/settings', [
                'settings' => [['key' => 'not.a.real.key', 'value' => 'x']],
            ])
            ->assertStatus(422);
    }

    /**
     * Checks that non admin is forbidden.
     */
    public function test_non_admin_is_forbidden(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)
            ->getJson('/api/admin/settings')
            ->assertForbidden();
    }
}
