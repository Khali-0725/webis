<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests audit log listing test behavior with the application's test configuration.
 */
class AuditLogListingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that admin can list and filter audit logs.
     */
    public function test_admin_can_list_and_filter_audit_logs(): void
    {
        $admin = User::factory()->admin()->create();

        AuditLog::create(['actor_id' => $admin->id, 'action' => 'user.suspended']);
        AuditLog::create(['actor_id' => $admin->id, 'action' => 'verification.approved']);

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/audit-logs?action=suspend')
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    /**
     * Checks that non admin is forbidden.
     */
    public function test_non_admin_is_forbidden(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)
            ->getJson('/api/admin/audit-logs')
            ->assertForbidden();
    }

    /**
     * Checks that super admin cannot list or export audit logs.
     */
    public function test_super_admin_cannot_list_or_export_audit_logs(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
        $this->getJson('/api/admin/audit-logs/export?from=2026-12-07&to=2026-12-07')->assertForbidden();
        $this->getJson('/api/provider/audit-logs')->assertForbidden();
    }

    /**
     * Checks that provider only sees own account activity with private fields removed.
     */
    public function test_provider_only_sees_own_account_activity_with_private_fields_removed(): void
    {
        $provider = User::factory()->provider()->create();
        $other = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();
        foreach ([$provider, $other] as $subject) {
            AuditLog::create(['actor_id' => $admin->id, 'action' => 'user.suspended',
                'auditable_type' => User::class, 'auditable_id' => $subject->id,
                'metadata' => ['reason' => 'Private decision']]);
        }

        $response = $this->actingAs($provider)->getJson('/api/provider/audit-logs?user_id='.$other->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.auditable_id', $provider->id);
        $this->assertArrayNotHasKey('actor', $response->json('data.0'));
        $this->assertArrayNotHasKey('metadata', $response->json('data.0'));
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    /**
     * Checks that export uses both manila date boundaries and includes all matching rows.
     */
    public function test_export_uses_both_manila_date_boundaries_and_includes_all_matching_rows(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([
            'outside-before' => '2026-12-06 15:59:59',
            'inside-start' => '2026-12-06 16:00:00',
            'inside-end' => '2026-12-07 15:59:59',
            'outside-after' => '2026-12-07 16:00:00',
        ] as $action => $timestamp) {
            $log = new AuditLog(['actor_id' => $admin->id, 'action' => $action]);
            $log->created_at = $timestamp;
            $log->save();
        }

        $csv = $this->actingAs($admin)
            ->get('/api/admin/audit-logs/export?from=2026-12-07&to=2026-12-07&per_page=1')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('inside-start', $csv);
        $this->assertStringContainsString('inside-end', $csv);
        $this->assertStringNotContainsString('outside-', $csv);
    }

    /**
     * Checks that account flags require an admin and store the structured decision.
     */
    public function test_account_flags_require_an_admin_and_store_the_structured_decision(): void
    {
        $provider = User::factory()->provider()->create();
        $path = '/api/admin/users/'.$provider->id.'/flags';
        $payload = ['basis' => 'user_report', 'reason_category' => 'other', 'reason' => 'Missed an agreed follow-up.'];
        $this->actingAs(User::factory()->superAdmin()->create())->postJson($path, $payload)->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson($path, [...$payload, 'reason_category' => 'unknown'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason_category');
        $this->postJson($path, $payload)->assertOk();
        $log = AuditLog::where('action', 'user.flagged')->sole();
        $this->assertSame($provider->id, $log->auditable_id);
        $this->assertSame($payload, $log->metadata);
    }

    /**
     * Checks that account history is scoped to one user.
     */
    public function test_account_history_is_scoped_to_one_user(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = User::factory()->client()->create();
        $other = User::factory()->client()->create();
        AuditLog::create(['actor_id' => $admin->id, 'action' => 'user.suspended',
            'auditable_type' => User::class, 'auditable_id' => $subject->id]);
        AuditLog::create(['actor_id' => $admin->id, 'action' => 'user.suspended',
            'auditable_type' => User::class, 'auditable_id' => $other->id]);

        $response = $this->actingAs($admin)->getJson("/api/admin/audit-logs?user_id={$subject->id}")
            ->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame($subject->id, $response->json('data.0.auditable_id'));
    }
}
