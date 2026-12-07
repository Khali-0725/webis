<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Provider-specific data, 1:1 with a provider-role user.
 *
 * Rating/booking aggregates are recomputed transactionally when a booking
 * completes or a review is stored — search sorting never runs a live AVG().
 */
class ProviderProfile extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'business_name',
        'bio',
        'experience_years',
        'service_category_id',
        'birthdate',
        'show_age_publicly',
        'base_barangay_id',
        'latitude',
        'longitude',
        'is_accepting_bookings',
        'welcome_message',
        'performance_rate',
        'violation_count',
    ];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'experience_years' => 'integer',
            'birthdate' => 'date',
            'show_age_publicly' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'verification_status' => VerificationStatus::class,
            'verified_at' => 'datetime',
            'rating_avg' => 'decimal:2',
            'rating_count' => 'integer',
            'completed_bookings_count' => 'integer',
            'performance_rate' => 'integer',
            'violation_count' => 'integer',
            'is_accepting_bookings' => 'boolean',
            'exclude_all_holidays' => 'boolean',
        ];
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public function scopeVerified($query)
    {
        return $query->where('verification_status', VerificationStatus::Approved);
    }

    /**
     * Adds the accepting bookings condition to an existing query. The caller decides when to run
     * it.
     */
    public function scopeAcceptingBookings($query)
    {
        return $query->where('is_accepting_bookings', true);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    public function isVerified(): bool
    {
        return $this->verification_status === VerificationStatus::Approved;
    }

    /**
     * Handles age for provider profile.
     */
    public function age(): ?int
    {
        return $this->birthdate?->age;
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Defines the base barangay relationship to the record referenced by this row’s foreign key.
     * Eloquent can load it with this record or use it in a query.
     */
    public function baseBarangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class, 'base_barangay_id');
    }

    /**
     * Defines the service category relationship to the record referenced by this row’s foreign
     * key. Eloquent can load it with this record or use it in a query.
     */
    public function serviceCategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    /**
     * Defines the verified by user relationship to the record referenced by this row’s foreign
     * key. Eloquent can load it with this record or use it in a query.
     */
    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Defines the skills relationship to the rows that reference this record. Eloquent can load it
     * with this record or use it in a query.
     */
    public function skills(): HasMany
    {
        return $this->hasMany(ProviderSkill::class);
    }

    /**
     * Defines the work experiences relationship to the rows that reference this record. Eloquent
     * can load it with this record or use it in a query.
     */
    public function workExperiences(): HasMany
    {
        return $this->hasMany(ProviderWorkExperience::class)->orderByDesc('started_on');
    }

    /**
     * Defines the verification documents relationship to the rows that reference this record.
     * Eloquent can load it with this record or use it in a query.
     */
    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(ProviderVerificationDocument::class);
    }

    /**
     * Defines the services relationship to the rows that reference this record. Eloquent can load
     * it with this record or use it in a query.
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * Defines the service areas relationship to the rows that reference this record. Eloquent can
     * load it with this record or use it in a query.
     */
    public function serviceAreas(): HasMany
    {
        return $this->hasMany(ProviderServiceArea::class);
    }

    /**
     * Defines the availability rules relationship to the rows that reference this record. Eloquent
     * can load it with this record or use it in a query.
     */
    public function availabilityRules(): HasMany
    {
        return $this->hasMany(ProviderAvailabilityRule::class);
    }

    /**
     * Defines the availability exceptions relationship to the rows that reference this record.
     * Eloquent can load it with this record or use it in a query.
     */
    public function availabilityExceptions(): HasMany
    {
        return $this->hasMany(ProviderAvailabilityException::class);
    }

    /**
     * Defines the bookings relationship to the rows that reference this record. Eloquent can load
     * it with this record or use it in a query.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Defines the payment methods relationship to the rows that reference this record. Eloquent
     * can load it with this record or use it in a query.
     */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(ProviderPaymentMethod::class);
    }

    /**
     * Defines the payments relationship to the rows that reference this record. Eloquent can load
     * it with this record or use it in a query.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Defines the reviews relationship to the rows that reference this record. Eloquent can load
     * it with this record or use it in a query.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Defines the violations relationship to the rows that reference this record. Eloquent can
     * load it with this record or use it in a query.
     */
    public function violations(): HasMany
    {
        return $this->hasMany(ProviderViolation::class);
    }
}
