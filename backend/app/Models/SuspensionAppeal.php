<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents suspension appeal records and their relationships in Eloquent.
 */
class SuspensionAppeal extends Model
{
    protected $fillable = ['user_id', 'suspended_at', 'explanation'];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return ['suspended_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /**
     * Defines the user relationship to the record referenced by this row’s foreign key. Eloquent
     * can load it with this record or use it in a query.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
