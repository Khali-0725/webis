<?php

namespace App\Services;

use App\Enums\ViolationAdminStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\ChatViolation;
use App\Models\User;
use App\Notifications\AccountEventNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Admin disposition of a flagged message. Suspensions use the same account
 * policy and audit trail as the user-management action.
 */
class ChatViolationService
{
    /**
     * Stores the dependencies or values needed by this object. Receives $suspensions.
     */
    public function __construct(private readonly AccountSuspensionService $suspensions) {}

    /** Mutes the user across conversations and records the originating case. */
    public function mute(ChatViolation $violation, User $admin, int $hours, Request $request): ChatViolation
    {
        abort_unless($admin->role === UserRole::Admin, 403);

        return DB::transaction(function () use ($violation, $admin, $hours, $request) {
            $case = ChatViolation::query()->lockForUpdate()->findOrFail($violation->id);
            $user = $case->user()->lockForUpdate()->first();
            if (! $user) {
                throw DomainException::conflict('The account for this case is unavailable.');
            }
            Gate::forUser($admin)->authorize('manage', $user);
            if ($user->activeChatMuteUntil()) {
                throw DomainException::conflict('This user is already muted.');
            }

            $startsAt = now();
            $endsAt = $startsAt->copy()->addHours($hours);
            $user->forceFill(['chat_muted_until' => $endsAt])->save();
            AuditLogger::record($admin, 'chat_violation.muted', $case, [
                'user_id' => $user->id,
                'reason' => $case->category->label(),
                'matched_rule' => $case->matched_rule,
                'duration_hours' => $hours,
                'starts_at' => $startsAt->toISOString(),
                'ends_at' => $endsAt->toISOString(),
            ], $request);

            return $case->setRelation('user', $user);
        });
    }

    /**
     * Handles action for chat violation. It checks permission, groups changes in a database
     * transaction, locks rows while the transaction is active, reads matching records, saves
     * changes through the database or model layer. Receives $violation, $admin, $action,
     * $suspension, $request.
     */
    public function action(ChatViolation $violation, User $admin, string $action, array $suspension = [], ?Request $request = null): ChatViolation
    {
        return DB::transaction(function () use ($violation, $admin, $action, $suspension, $request) {
            $violation = ChatViolation::query()->lockForUpdate()->findOrFail($violation->id);
            if (! in_array($violation->admin_status, [ViolationAdminStatus::Open, ViolationAdminStatus::Reviewed], true)) {
                throw DomainException::conflict('This moderation case has already been closed.');
            }
            $adminStatus = match ($action) {
                'dismiss' => ViolationAdminStatus::Dismissed,
                'warn', 'suspend' => ViolationAdminStatus::Actioned,
                default => throw DomainException::unprocessable('Unknown violation action.'),
            };

            if (in_array($action, ['warn', 'suspend'], true) && ! $violation->user) {
                throw DomainException::conflict('The account for this case is unavailable.');
            }

            if (in_array($action, ['warn', 'suspend'], true)) {
                Gate::forUser($admin)->authorize('manage', $violation->user);
            }

            $violation->forceFill([
                'admin_status' => $adminStatus,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            if ($action === 'suspend') {
                $this->suspensions->suspend(
                    $violation->user, $admin, $suspension, $request, 'chat_violation:'.$violation->id,
                );
            }

            if ($action === 'warn' && $violation->user) {
                \App\Support\AuditLogger::record($admin, 'user.warned', $violation->user, [
                    'basis' => $suspension['basis'] ?? 'Messaging conduct policy',
                    'reason' => $suspension['reason'] ?? 'An administrator reviewed a flagged message.',
                    'reason_category' => $suspension['reason_category'] ?? null,
                ], $request);
                $audience = $violation->user->isProvider() ? 'provider' : 'client';
                $violation->user->notify(new AccountEventNotification(
                    'chat.warning',
                    'An administrator reviewed your flagged message and issued a warning. Please follow the messaging conduct policy.',
                    "/{$audience}/notifications",
                ));
            }

            return $violation->fresh();
        });
    }
}
