<?php

namespace App\Models;

use App\Enums\PaymentMethodType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * How a provider gets paid: a QR Ph (or GCash/Maya/bank) channel.
 */
class ProviderPaymentMethod extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'provider_profile_id',
        'type',
        'account_name',
        'account_number',
        'account_ref_masked',
        'qr_image_path',
        'instructions',
        'is_default',
        'is_active',
    ];

    protected $hidden = ['account_number'];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentMethodType::class,
            'account_number' => 'encrypted',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public function scopeSupported($query)
    {
        return $query->whereIn('type', PaymentMethodType::supportedValues());
    }

    /**
     * Adds the active condition to an existing query. The caller decides when to run it.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /**
     * Defines the payments relationship to the rows that reference this record. Eloquent can load
     * it with this record or use it in a query.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
