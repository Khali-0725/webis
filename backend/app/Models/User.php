<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Represents user records and their relationships in Eloquent.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'phone',
        'address_line',
        'avatar_path',
        'barangay_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'terminated_at' => 'datetime',
            'suspended_until' => 'datetime',
            'suspended_at' => 'datetime',
            'chat_muted_until' => 'datetime',
            'password' => 'hashed',
            'password_setup_required' => 'boolean',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    public function activeChatMuteUntil(): ?\Illuminate\Support\Carbon
    {
        if ($this->getRawOriginal('chat_muted_until') === null) {
            return null;
        }
        $until = $this->chat_muted_until;

        return $until && $until->isFuture() ? $until : null;
    }

    // Role helpers
    public function isClient(): bool { return $this->role === UserRole::Client; }
    /**
     * Returns whether the current value satisfies the provider check.
     */
    public function isProvider(): bool { return $this->role === UserRole::Provider; }
    /**
     * Returns whether the current value satisfies the admin check.
     */
    public function isAdmin(): bool { return in_array($this->role, [UserRole::Admin, UserRole::SuperAdmin], true); }
    /**
     * Returns whether the current value satisfies the super admin check.
     */
    public function isSuperAdmin(): bool { return $this->role === UserRole::SuperAdmin; }
    /**
     * Returns whether the current value satisfies the active check.
     */
    public function isActive(): bool { return $this->status === UserStatus::Active; }
    /**
     * Returns the result of the can access account check. It saves changes through the database or
     * model layer.
     */
    public function canAccessAccount(): bool
    {
        // Fresh factory models used by actingAs() may not have reloaded nullable
        // migration columns yet; the raw attribute lookup is safe for those.
        if ($this->getRawOriginal('terminated_at') !== null) {
            return false;
        }

        if ($this->status === UserStatus::Suspended
            && $this->getRawOriginal('suspended_until') !== null
            && $this->suspended_until->isPast()) {
            $endedAt = $this->suspended_until->toIso8601String();
            $this->forceFill([
                'status' => UserStatus::Active,
                'suspended_until' => null,
            ])->saveQuietly();
            AuditLog::create([
                'actor_id' => null,
                'action' => 'user.suspension_expired',
                'auditable_type' => self::class,
                'auditable_id' => $this->id,
                'metadata' => ['scheduled_end' => $endedAt],
            ]);
        }

        return $this->status->canSignIn();
    }

    // Accessors
    public function getFullNameAttribute(): string { return trim($this->first_name.' '.$this->last_name); }
    /**
     * Get initials attribute.
     */
    public function getInitialsAttribute(): string {
        $first = mb_substr($this->first_name ?? '', 0, 1);
        $last = mb_substr($this->last_name ?? '', 0, 1);
        return mb_strtoupper($first.$last);
    }

    // Relationships
    public function barangay(): BelongsTo { return $this->belongsTo(Barangay::class); }
    /**
     * Defines the provider profile relationship to the single row that references this record.
     * Eloquent can load it with this record or use it in a query.
     */
    public function providerProfile(): HasOne { return $this->hasOne(ProviderProfile::class); }
    /**
     * Defines the client bookings relationship to the rows that reference this record. Eloquent
     * can load it with this record or use it in a query.
     */
    public function clientBookings(): HasMany { return $this->hasMany(Booking::class, 'client_id'); }
    /**
     * Defines the provider bookings relationship to the related rows reached through an
     * intermediate model. Eloquent can load it with this record or use it in a query.
     */
    public function providerBookings(): HasManyThrough { return $this->hasManyThrough(Booking::class, ProviderProfile::class); }
    /**
     * Defines the client conversations relationship to the rows that reference this record.
     * Eloquent can load it with this record or use it in a query.
     */
    public function clientConversations(): HasMany { return $this->hasMany(Conversation::class, 'client_id'); }
    /**
     * Defines the provider conversations relationship to the rows that reference this record.
     * Eloquent can load it with this record or use it in a query.
     */
    public function providerConversations(): HasMany { return $this->hasMany(Conversation::class, 'provider_user_id'); }
    /**
     * Defines the written reviews relationship to the rows that reference this record. Eloquent
     * can load it with this record or use it in a query.
     */
    public function writtenReviews(): HasMany { return $this->hasMany(Review::class, 'client_id'); }
    /**
     * Defines the filed reports relationship to the rows that reference this record. Eloquent can
     * load it with this record or use it in a query.
     */
    public function filedReports(): HasMany { return $this->hasMany(Report::class, 'reporter_id'); }
    /**
     * Defines the audit logs relationship to the rows that reference this record. Eloquent can
     * load it with this record or use it in a query.
     */
    public function auditLogs(): HasMany { return $this->hasMany(AuditLog::class, 'actor_id'); }
    /**
     * Defines the client payments relationship to the rows that reference this record. Eloquent
     * can load it with this record or use it in a query.
     */
    public function clientPayments(): HasMany { return $this->hasMany(Payment::class, 'client_id'); }

}
