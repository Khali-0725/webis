<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The client's exact service location — physically separated from bookings
 * to enforce the privacy rule (R-26). Must be deliberately eager-loaded
 * behind a policy check.
 */
class BookingLocation extends Model
{
    protected $fillable = [
        'booking_id',
        'barangay_id',
        'address_line',
        'latitude',
        'longitude',
        'landmark_notes',
    ];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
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
