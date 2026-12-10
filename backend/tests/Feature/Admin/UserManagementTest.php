<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests user management test behavior with the application's test configuration.
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_user_management_is_limited_to_admin_accounts(): void
    {
        $super = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $restricted = [
            $super, User::factory()->superAdmin()->create(),
            User::factory()->client()->create(), User::factory()->provider()->create(),
        ];
        $this->actingAs($super)->getJson('/api/admin/users')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $admin->id);
        foreach ($restricted as $target) {
            $url = "/api/admin/users/{$target->id}";
            $this->getJson($url)->assertForbidden();
            $this->patchJson($url, ['first_name' => 'Changed'])->assertForbidden();
            $this->patchJson($url.'/suspend')->assertForbidden();
            $this->deleteJson($url)->assertForbidden();
        }
        foreach (['client', 'provider', 'super_admin'] as $role) {
            $this->postJson('/api/admin/users', ['role' => $role])->assertForbidden();
            $this->patchJson("/api/admin/users/{$admin->id}", ['role' => $role])->assertForbidden();
        }
        $this->patchJson("/api/admin/users/{$admin->id}", ['first_name' => 'Updated'])->assertOk();
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertOk();
        $this->getJson('/api/admin/users?trashed=only')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $admin->id);
        $this->postJson("/api/admin/users/{$admin->id}/restore")->assertOk();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'first_name' => 'Updated', 'role' => 'admin', 'deleted_at' => null]);
    }

    public function test_admin_lists_only_client_and_provider_accounts_and_cannot_submit_terminated_status(): void
    {
        $admin = User::factory()->admin()->create();
        $super = User::factory()->superAdmin()->create();
        $client = User::factory()->client()->create();
        User::factory()->provider()->create();

        $this->actingAs($admin)->getJson('/api/admin/users')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/admin/users?role=admin')->assertUnprocessable();
        $this->getJson('/api/admin/users?status=terminated')->assertUnprocessable();
        $this->getJson("/api/admin/users/{$super->id}")->assertForbidden();
        $this->patchJson("/api/admin/users/{$super->id}", ['first_name' => 'Changed'])->assertForbidden();
        $this->patchJson("/api/admin/users/{$client->id}", ['status' => 'terminated'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertDatabaseHas('users', ['id' => $client->id, 'status' => 'active', 'terminated_at' => null]);
    }

    /**
     * Checks that admin can suspend user.
     */
    public function test_admin_can_suspend_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->client()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$user->id}/suspend", ['basis' => 'Conduct policy', 'reason' => 'Repeated confirmed violations', 'days' => 7])
            ->assertOk();

        $this->assertEquals(UserStatus::Suspended, $user->fresh()->status);
    }

    /**
     * Checks that suspending a user writes an audit row.
     */
    public function test_suspending_a_user_writes_an_audit_row(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->client()->create();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/suspend", ['basis' => 'Conduct policy', 'reason' => 'Repeated confirmed violations', 'days' => 7])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'user.suspended',
            'auditable_id' => $user->id,
        ]);
        $metadata = AuditLog::where('action', 'user.suspended')->where('auditable_id', $user->id)->firstOrFail()->metadata;
        $this->assertSame('Conduct policy', $metadata['basis']);
        $this->assertArrayHasKey('starts_at', $metadata);
        $this->assertArrayHasKey('ends_at', $metadata);
    }

    /**
     * Checks that admin can filter users by role and search.
     */
    public function test_admin_can_filter_users_by_role_and_search(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->client()->create(['first_name' => 'Findme']);
        User::factory()->provider()->create();

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/users?role=client&search=Findme')
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    /**
     * Checks that suspension cannot exceed fifteen days and expires.
     */
    public function test_suspension_cannot_exceed_fifteen_days_and_expires(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->client()->create();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/suspend", [
            'basis' => 'Conduct policy', 'reason' => 'Repeated confirmed violations', 'days' => 16,
        ])->assertUnprocessable();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/suspend", [
            'basis' => 'Conduct policy', 'reason' => 'Repeated confirmed violations', 'days' => 1,
        ])->assertOk();

        $user = $user->fresh();
        $user->forceFill(['suspended_until' => now()->subMinute()])->save();
        $this->assertTrue($user->canAccessAccount());
        $this->assertEquals(UserStatus::Active, $user->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.suspension_expired', 'auditable_id' => $user->id]);
    }

    /**
     * Checks that deployment can set a stricter suspension limit.
     */
    public function test_deployment_can_set_a_stricter_suspension_limit(): void
    {
        config()->set('webis.suspension.max_days', 3);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->client()->create();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/suspend", [
            'basis' => 'Conduct policy', 'reason' => 'Repeated confirmed violations', 'days' => 4,
        ])->assertUnprocessable();
        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/suspend", [
            'basis' => 'Conduct policy', 'reason' => 'Repeated confirmed violations', 'days' => 3,
        ])->assertOk();
    }

    /**
     * Checks that termination requires a reason and preserves the user record.
     */
    public function test_termination_requires_a_reason_and_preserves_the_user_record(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->client()->create();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/terminate")->assertUnprocessable();
        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/terminate", ['reason' => 'Repeated serious policy violations'])->assertOk();

        $this->assertNotNull($user->fresh()->terminated_at);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'user.terminated', 'auditable_id' => $user->id]);
        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/restore-terminated", ['reason' => 'Appeal accepted'])->assertOk();
        $this->assertNull($user->fresh()->terminated_at);
    }

    /**
     * Checks that non admin is forbidden from listing users.
     */
    public function test_non_admin_is_forbidden_from_listing_users(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }
}
