<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\VerificationDocumentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documents a provider uploads for verification (clearances, certificates, …).
 *
 * Files live on the private disk and are served only through a policy-checked
 * file controller — file_path is never a public URL.
 */
class ProviderVerificationDocument extends Model
{
    use HasFactory, \Illuminate\Database\Eloquent\SoftDeletes;

    public function isOptionalManaged(): bool
    {
        return $this->document_type === VerificationDocumentType::SkillCertificate
            || ($this->document_type === VerificationDocumentType::Other && $this->document_subtype === 'resume');
    }

    protected $fillable = [
        'provider_profile_id',
        'document_type',
        'document_subtype',
        'id_classification',
        'file_path',
        'original_name',
        'mime_type',
        'size_bytes',
    ];

    /**
     * Returns the types Eloquent applies when reading and writing this model’s fields.
     */
    protected function casts(): array
    {
        return [
            'document_type' => VerificationDocumentType::class,
            'document_subtype' => 'string',
            'id_classification' => 'string',
            'status' => DocumentStatus::class,
            'replacement_requested' => 'boolean',
            'size_bytes' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /**
     * Defines the reviewed by user relationship to the record referenced by this row’s foreign
     * key. Eloquent can load it with this record or use it in a query.
     */
    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
