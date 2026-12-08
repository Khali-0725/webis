<?php

namespace App\Http\Resources\Admin;

use App\Enums\VerificationDocumentType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the verification provider fields included in JSON responses from the API.
 */
class VerificationProviderResource extends JsonResource
{
    /**
     * Converts the verification provider model into an API response array. Fields and loaded
     * relationships are selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        $documents = $this->verificationDocuments->sortByDesc('id')->values();
        $required = [];
        foreach ([
            [VerificationDocumentType::GovernmentId, 'front'],
            [VerificationDocumentType::GovernmentId, 'back'],
            [VerificationDocumentType::SelfieWithId, null],
            [VerificationDocumentType::BarangayClearance, null],
        ] as [$type, $subtype]) {
            $current = $documents->first(fn ($document) => $document->document_type === $type && $document->document_subtype === $subtype);
            $required[$subtype ? "{$type->value}_{$subtype}" : $type->value] = $current?->status->value ?? 'missing';
        }

        return [
            'id' => $this->id,
            'business_name' => $this->business_name,
            'owner_name' => $this->user?->full_name,
            'verification_status' => $this->verification_status->value,
            'rejection_reason' => $this->rejection_reason,
            'required_documents' => $required,
            'documents' => $documents->map(fn ($document) => [
                'id' => $document->id,
                'document_type' => $document->document_type->value,
                'document_subtype' => $document->document_subtype,
                'id_classification' => $document->id_classification,
                'original_name' => $document->original_name,
                'status' => $document->status->value,
                'review_notes' => $document->review_notes,
                'replacement_requested' => (bool) $document->replacement_requested,
                'preview_url' => '/api/files/verification-document/'.$document->id,
            ])->all(),
        ];
    }
}
