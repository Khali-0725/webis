<?php

namespace Tests\Feature\Admin;

use App\Enums\UserStatus;
use App\Enums\ViolationAdminStatus;
use App\Models\AuditLog;
use App\Models\ChatViolation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests chat violation action test behavior with the application's test configuration.
 */
class ChatViolationActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that regular admin cannot moderate an administrator account.
     */
    public function test_regular_admin_cannot_moderate_an_administrator_account(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['warn', 'suspend'] as $action) {
            $violation = ChatViolation::factory()->create(['user_id' => User::factory()->superAdmin()->create()->id]);
            $this->actingAs($admin)->postJson("/api/admin/chat-violations/{$violation->id}/{$action}", [
                'reason' => 'A confirmed conduct incident', 'basis' => 'Messaging policy', 'days' => 1,
            ])->assertForbidden();
            $this->assertEquals(ViolationAdminStatus::Open, $violation->fresh()->admin_status);
        }
    }

    /**
     * Checks that warning notifies the account and clients cannot issue it.
     */
    public function test_warning_notifies_the_account_and_clients_cannot_issue_it(): void
    {
        $violation = ChatViolation::factory()->create();
        $this->actingAs(User::factory()->client()->create())->postJson("/api/admin/chat-violations/{$violation->id}/warn")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->postJson("/api/admin/chat-violations/{$violation->id}/warn")->assertOk();
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $violation->user_id]);
        $this->assertSame('chat.warning', $violation->user->notifications()->first()->data['event']);
    }

    /**
     * Checks that admin can dismiss a violation.
     */
    public function test_admin_can_dismiss_a_violation(): void
    {
        $admin = User::factory()->admin()->create();
        $violation = ChatViolation::factory()->create();

        $this->actingAs($admin)
            ->postJson("/api/admin/chat-violations/{$violation->id}/dismiss")
            ->assertOk()
            ->assertJsonPath('data.admin_status', ViolationAdminStatus::Dismissed->value);
    }

    /**
     * Checks that admin suspend action sets actioned and suspends the user.
     */
    public function test_admin_suspend_action_sets_actioned_and_suspends_the_user(): void
    {
        $admin = User::factory()->admin()->create();
        $offender = User::factory()->client()->create();
        $violation = ChatViolation::factory()->create(['user_id' => $offender->id]);

        $this->actingAs($admin)
            ->postJson("/api/admin/chat-violations/{$violation->id}/suspend", [
                'reason' => 'Repeated confirmed off-platform requests',
                'basis' => 'Messaging conduct policy',
                'days' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('data.admin_status', ViolationAdminStatus::Actioned->value);

        $this->assertEquals(UserStatus::Suspended, $offender->fresh()->status);
        $this->assertNotNull($offender->fresh()->suspended_until);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.suspended', 'auditable_id' => $offender->id]);
        $this->actingAs($admin)->postJson("/api/admin/chat-violations/{$violation->id}/suspend", [
            'reason' => 'Repeated confirmed off-platform requests',
            'basis' => 'Messaging conduct policy',
            'days' => 3,
        ])->assertStatus(409);
        $this->assertSame(1, AuditLog::where('action', 'user.suspended')->where('auditable_id', $offender->id)->count());
    }

    /**
     * Checks that chat case cannot bypass suspension policy.
     */
    public function test_chat_case_cannot_bypass_suspension_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $offender = User::factory()->client()->create();
        $violation = ChatViolation::factory()->create(['user_id' => $offender->id]);

        $this->actingAs($admin)->postJson("/api/admin/chat-violations/{$violation->id}/suspend")
            ->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/chat-violations/{$violation->id}/suspend", [
            'reason' => 'Repeated confirmed off-platform requests',
            'basis' => 'Messaging conduct policy',
            'days' => 16,
        ])->assertUnprocessable();

        $this->assertEquals(UserStatus::Active, $offender->fresh()->status);
        $this->assertEquals(ViolationAdminStatus::Open, $violation->fresh()->admin_status);
    }

    /**
     * Checks that non admin is forbidden.
     */
    public function test_non_admin_is_forbidden(): void
    {
        $client = User::factory()->client()->create();
        $violation = ChatViolation::factory()->create();

        $this->actingAs($client)
            ->getJson('/api/admin/chat-violations')
            ->assertForbidden();
    }

    /**
     * Checks that viewing a violation writes an audit log.
     */
    public function test_viewing_a_violation_writes_an_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        $violation = ChatViolation::factory()->create();

        $this->actingAs($admin)
            ->getJson("/api/admin/chat-violations/{$violation->id}")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'chat_violation.viewed',
            'auditable_id' => $violation->id,
        ]);
    }
}
