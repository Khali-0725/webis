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

    public function test_admin_cannot_access_audit_endpoints_and_existing_records_are_preserved(): void
    {
        $admin = User::factory()->admin()->create();
        $log = AuditLog::create(['actor_id' => $admin->id, 'action' => 'user.suspended']);

        $this->actingAs($admin)->getJson('/api/admin/audit-logs')->assertNotFound();
        $this->getJson('/api/admin/audit-logs/export?from=2026-12-07&to=2026-12-07')->assertNotFound();
        $this->getJson('/api/provider/audit-logs')->assertForbidden();
        $this->getJson('/api/provider/audit-logs/export?from=2026-12-07&to=2026-12-07')->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    /**
     * Checks that non admin is forbidden.
     */
    public function test_non_admin_is_forbidden(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)
            ->getJson('/api/admin/audit-logs')
            ->assertNotFound();
    }

    /**
     * Checks that super admin cannot list or export audit logs.
     */
    public function test_super_admin_cannot_list_or_export_audit_logs(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->getJson('/api/admin/audit-logs')->assertNotFound();
        $this->getJson('/api/admin/audit-logs/export?from=2026-12-07&to=2026-12-07')->assertNotFound();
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
        $this->getJson('/api/admin/audit-logs')->assertNotFound();
    }

    /**
     * Checks the Manila date range, pagination, and timestamps used by both the table and PDF.
     */
    public function test_provider_listing_uses_manila_date_boundaries_across_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $provider = User::factory()->provider()->create();
        foreach ([
            'outside-before' => '2026-12-06 15:59:59',
            'inside-start' => '2026-12-06 16:00:00',
            'inside-end' => '2026-12-07 15:59:59',
            'outside-after' => '2026-12-07 16:00:00',
        ] as $action => $timestamp) {
            $log = new AuditLog(['actor_id' => $admin->id, 'action' => 'user.suspended', 'auditable_type' => User::class,
                'auditable_id' => $provider->id, 'metadata' => ['reason' => $action]]);
            $log->created_at = $timestamp;
            $log->save();
        }

        $url = '/api/provider/audit-logs?from=2026-12-07&to=2026-12-07&per_page=1';
        $this->actingAs($provider)->getJson($url)->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.details', 'inside-end')
            ->assertJsonPath('data.0.created_at', '2026-12-07T15:59:59.000000Z');
        $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonPath('data.0.details', 'inside-start')
            ->assertJsonPath('data.0.created_at', '2026-12-06T16:00:00.000000Z');
        $this->getJson('/api/provider/audit-logs/export')->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 4);
    }

    public function test_new_provider_log_records_the_actual_instant_in_utc(): void
    {
        $provider = User::factory()->provider()->create();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-09 11:30:00', 'Asia/Manila')->utc());
        \App\Support\AuditLogger::provider($provider, 'profile_updated');

        $this->assertDatabaseHas('audit_logs', ['created_at' => '2026-12-09 03:30:00']);
        $this->actingAs($provider)->getJson('/api/provider/audit-logs?from=2026-12-09&to=2026-12-09')
            ->assertOk()
            ->assertJsonPath('data.0.created_at', '2026-12-09T03:30:00.000000Z');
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
        $this->assertDatabaseCount('notifications', 0);
    }
}
