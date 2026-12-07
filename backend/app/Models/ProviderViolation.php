<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents provider violation records and their relationships in Eloquent.
 */
class ProviderViolation extends Model
{
    use HasFactory;

    protected $fillable = ['report_id', 'provider_profile_id', 'issued_by', 'penalty_points', 'reason'];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return ['penalty_points' => 'integer'];
    }

    /**
     * Defines the report relationship to the record referenced by this row’s foreign key.
     * Eloquent can load it with this record or use it in a query.
     */
    public function report(): BelongsTo { return $this->belongsTo(Report::class); }
    /**
     * Defines the provider profile relationship to the record referenced by this row’s foreign
     * key. Eloquent can load it with this record or use it in a query.
     */
    public function providerProfile(): BelongsTo { return $this->belongsTo(ProviderProfile::class); }
    /**
     * Defines the issued by relationship to the record referenced by this row’s foreign key.
     * Eloquent can load it with this record or use it in a query.
     */
    public function issuedBy(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
}
