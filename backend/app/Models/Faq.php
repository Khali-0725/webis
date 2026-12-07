<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Represents faq records and their relationships in Eloquent.
 */
class Faq extends Model
{
    use SoftDeletes;

    protected $fillable = ['question', 'answer', 'sort_order', 'is_published'];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'sort_order' => 'integer'];
    }
}
