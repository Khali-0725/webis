<?php

namespace Tests\Feature\Admin;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\ChatViolation;
use App\Models\Conversation;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ChatMuteTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['client'])]
    #[TestWith(['provider'])]
    public function test_admin_mute_blocks_sending_and_expires_without_suspending_access(string $role): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();
        $provider = User::factory()->provider()->create();
        ProviderProfile::factory()->verified()->create(['user_id' => $provider->id]);
        $offender = $role === 'client' ? $client : $provider;
        $conversation = Conversation::factory()->create(['client_id' => $client->id, 'provider_user_id' => $provider->id]);
        $secondConversation = Conversation::factory()->create([
            'client_id' => $role === 'client' ? $client->id : User::factory()->client()->create()->id,
            'provider_user_id' => $role === 'provider' ? $provider->id : User::factory()->provider()->create()->id,
        ]);
        $existing = $conversation->messages()->create(['sender_id' => $offender->id, 'body' => 'Existing message', 'moderation_status' => 'allowed']);
        $case = ChatViolation::factory()->create(['user_id' => $offender->id, 'conversation_id' => $conversation->id]);
        $otherCase = ChatViolation::factory()->create(['user_id' => $offender->id]);

        $this->freezeSecond();
        $this->actingAs($admin)->postJson("/api/admin/chat-violations/{$case->id}/mute", ['duration_hours' => 6])
            ->assertOk()->assertJsonPath('data.user.chat_muted_until', now()->addHours(6)->toISOString());
        $this->postJson("/api/admin/chat-violations/{$otherCase->id}/mute", ['duration_hours' => 1])->assertConflict();
        $this->getJson("/api/admin/chat-violations/{$otherCase->id}")->assertOk()
            ->assertJsonPath('data.user.chat_muted_until', now()->addHours(6)->toISOString());
        $audit = AuditLog::where('action', 'chat_violation.muted')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($case->id, $audit->auditable_id);
        $this->assertSame($offender->id, $audit->metadata['user_id']);
        $this->assertSame(6, $audit->metadata['duration_hours']);
        $this->assertSame($case->category->label(), $audit->metadata['reason']);
        $this->assertSame(now()->toISOString(), $audit->metadata['starts_at']);
        $this->assertSame(UserStatus::Active, $offender->fresh()->status);

        $this->flushSession();
        app('auth')->forgetGuards();
        $this->actingAs($offender->fresh(), 'web')->getJson('/api/bookings')->assertOk();
        $this->getJson("/api/conversations/{$conversation->id}/messages")->assertOk();
        foreach ([$conversation, $secondConversation] as $thread) {
            $this->postJson("/api/conversations/{$thread->id}/messages", ['body' => 'Can we confirm the schedule?'])
                ->assertForbidden()->assertJsonPath('message', 'Chat is muted until '.now()->addHours(6)->setTimezone('Asia/Manila')->format('F j, Y g:i A').' (Philippine time).');
        }
        $this->patchJson("/api/conversations/{$conversation->id}/messages/{$existing->id}", ['body' => 'Edited text'])->assertForbidden();
        $this->assertDatabaseCount('messages', 1);

        $this->travel(6)->hours();
        $this->withSession(['webis.last_user_activity' => now()->timestamp])
            ->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'Can we confirm the schedule?'])->assertCreated();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_only_admin_can_issue_a_mute_and_duration_must_be_valid(): void
    {
        $case = ChatViolation::factory()->create();
        $url = "/api/admin/chat-violations/{$case->id}/mute";
        $this->actingAs(User::factory()->superAdmin()->create())->postJson($url, ['duration_hours' => 1])->assertForbidden();
        $this->actingAs(User::factory()->client()->create())->postJson($url, ['duration_hours' => 1])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->postJson($url, ['duration_hours' => 721])
            ->assertUnprocessable()->assertJsonValidationErrors('duration_hours');
        $this->assertNull($case->user->chat_muted_until);
    }
}
