<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the audit log fields included in JSON responses from the API.
 *
 * @mixin \App\Models\AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * Converts the audit log model into an API response array. Fields and loaded relationships are
     * selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        if ($request->user()->isProvider()) {
            return self::providerEntry($this->resource, $request->user()->id);
        }

        return [
            'id' => $this->id,
            'actor' => $this->whenLoaded('actor', fn () => $this->actor ? [
                'id' => $this->actor->id,
                'full_name' => $this->actor->full_name,
            ] : null),
            'action' => $this->action,
            'auditable_type' => $this->auditable_type ? class_basename($this->auditable_type) : null,
            'auditable_id' => $this->auditable_id,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Handles provider entry for audit log. Receives $log, $providerId.
     */
    public static function providerEntry(\App\Models\AuditLog $log, int $providerId): array
    {
        $metadata = $log->metadata ?? [];
        $activity = \Illuminate\Support\Str::after($log->action, 'provider.activity.');
        $action = match ($activity) {
            'login' => 'Signed in',
            'logout' => 'Signed out',
            'idle_timeout' => 'Signed out due to inactivity',
            'login_failed' => 'Failed sign-in attempt',
            'booking_accepted' => 'Accepted booking',
            'booking_rejected' => 'Declined booking',
            'booking_completed' => 'Completed booking',
            'user.suspended' => 'Account suspended',
            'user.warned' => 'Account warned',
            'user.updated' => 'Account information updated by administrator',
            'user.password_changed' => 'Password changed by administrator',
            'verification.provider_approved' => 'Account approved',
            'verification.provider_rejected' => 'Account rejected',
            'verification.document_rejected' => 'Verification document rejected',
            'verification.provider_review_reopened' => 'Verification review reopened',
            'payment.record_created' => 'Payment record created',
            'payment.proof_submitted' => 'Payment proof recorded',
            'payment.verified' => 'Payment confirmed',
            'suspension.appealed' => 'Appeal submitted',
            'suspension.appeal_decided' => ($metadata['decision'] ?? null) === 'approved' ? 'Appeal approved' : 'Appeal rejected',
            default => ucfirst(str_replace(['.', '_'], ' ', $activity)),
        };
        $details = array_filter([
            $metadata['details'] ?? null,
            isset($metadata['basis']) ? self::reasonLabel($metadata['basis']) : null,
            isset($metadata['reason_category']) ? self::reasonLabel($metadata['reason_category']) : null,
            $metadata['reason'] ?? $metadata['rationale'] ?? null,
            isset($metadata['days']) ? 'Suspension duration: '.(int) $metadata['days'].' day(s)' : null,
        ], fn ($value) => is_string($value) && $value !== '');

        return [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => $action,
            'details' => implode(' · ', array_unique($details)),
            'status' => $activity === 'login_failed' ? 'Failed' : 'Success',
            'auditable_id' => $providerId,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * Handles reason label for audit log. Receives $reason.
     */
    private static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            'policy_breach' => 'Violation of platform policies',
            'other' => 'Others',
            default => ucfirst(str_replace('_', ' ', $reason)),
        };
    }
}
