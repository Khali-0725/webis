<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only audit trail for important actions (verification decisions,
 * payment reviews, suspensions, moderation access).
 *
 * Only created_at is maintained (UPDATED_AT = null).
 */
class AuditLog extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'actor_id',
        'action',
        'auditable_type',
        'auditable_id',
        'metadata',
        'ip_address',
        'user_agent',
    ];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------


    /**
     * Restricts logs to this provider’s user ID, profiles, and records owned by those profiles.
     * Each subject type has an action allowlist. This keeps records outside the provider’s account
     * out of both listing and export queries.
     */
    public function scopeForProvider($query, User $provider)
    {
        $profiles = \Illuminate\Support\Facades\DB::table('provider_profiles')->where('user_id', $provider->id)->select('id');
        $owned = fn (string $table) => \Illuminate\Support\Facades\DB::table($table)->whereIn('provider_profile_id', clone $profiles)->select('id');

        return $query->where(function ($records) use ($provider, $profiles, $owned) {
            $records->where(fn ($users) => $users->where('auditable_type', User::class)->where('auditable_id', $provider->id)
                ->where(fn ($actions) => $actions->where('action', 'like', 'provider.activity.%')->orWhereIn('action', [
                    'user.suspended', 'user.warned', 'user.updated', 'user.password_changed', 'user.activated', 'user.restored', 'user.terminated', 'user.termination_restored', 'user.suspension_expired',
                ])))
                ->orWhere(fn ($profile) => $profile->where('auditable_type', ProviderProfile::class)->whereIn('auditable_id', $profiles)
                    ->whereIn('action', ['provider.updated', 'provider.violation_recorded', 'verification.provider_approved', 'verification.provider_rejected', 'verification.provider_review_reopened']))
                ->orWhere(fn ($documents) => $documents->where('auditable_type', ProviderVerificationDocument::class)
                    ->whereIn('auditable_id', $owned('provider_verification_documents'))->whereIn('action', [
                        'verification.document_uploaded', 'verification.document_resubmitted', 'verification.document_removed', 'verification.document_approved',
                        'verification.document_rejected', 'verification.document_replacement_requested',
                    ]))
                ->orWhere(fn ($reviews) => $reviews->where('auditable_type', Review::class)->whereIn('auditable_id', $owned('reviews'))
                    ->whereIn('action', ['review.visibility_changed', 'review.archived', 'review.restored']))
                ->orWhere(fn ($payments) => $payments->where('auditable_type', Payment::class)
                    ->whereIn('auditable_id', $owned('payments'))->whereIn('action', ['payment.record_created', 'payment.proof_submitted', 'payment.verified', 'payment.rejected']))
                ->orWhere(fn ($appeals) => $appeals->where('auditable_type', SuspensionAppeal::class)
                    ->whereIn('auditable_id', \Illuminate\Support\Facades\DB::table('suspension_appeals')->where('user_id', $provider->id)->select('id'))
                    ->whereIn('action', ['suspension.appealed', 'suspension.appeal_decided']));
        });
    }

    /**
     * Defines the actor relationship to the record referenced by this row’s foreign key.
     * Eloquent can load it with this record or use it in a query.
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Defines the auditable relationship to the related record selected by its stored type and ID.
     * Eloquent can load it with this record or use it in a query.
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
