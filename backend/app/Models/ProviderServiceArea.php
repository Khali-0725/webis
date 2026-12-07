<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Barangays a provider is willing to serve — a plain pivot.
 */
class ProviderServiceArea extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'provider_profile_id',
        'barangay_id',
    ];

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /**
     * Defines the barangay relationship to the record referenced by this row’s foreign key.
     * Eloquent can load it with this record or use it in a query.
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }
}
