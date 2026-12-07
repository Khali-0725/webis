<?php

namespace App\Models;

use App\Enums\PricingType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A service listing offered by a provider.
 *
 * Only providers with verification_status = approved may set published_at.
 */
class Service extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'provider_profile_id',
        'service_category_id',
        'title',
        'description',
        'pricing_type',
        'price',
        'min_price',
        'max_price',
        'duration_minutes',
        'is_active',
    ];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'pricing_type' => PricingType::class,
            'price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'duration_minutes' => 'integer',
            'is_active' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Adds the published condition to an existing query. The caller decides when to run it.
     */
    public function scopePublished($query)
    {
        return $query->whereNotNull('published_at');
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /**
     * Defines the category relationship to the record referenced by this row’s foreign key.
     * Eloquent can load it with this record or use it in a query.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id')->withTrashed();
    }

    /**
     * Defines the bookings relationship to the rows that reference this record. Eloquent can load
     * it with this record or use it in a query.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
