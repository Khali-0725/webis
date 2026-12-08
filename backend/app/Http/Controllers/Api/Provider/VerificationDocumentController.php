<?php

namespace App\Http\Controllers\Api\Provider;

use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\ProviderVerificationDocument;
use App\Models\ProviderProfile;
use App\Http\Resources\VerificationDocumentResource;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use App\Services\OptionalProviderDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Handles verification document API requests and returns responses to the React application.
 */
class VerificationDocumentController extends Controller
{
    /**
     * Lists verification document records for the caller. It reads matching records, returns the
     * standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        // Older provider accounts may predate provider-profile creation.
        // Create the default pending profile when it is missing.
        $profile = $request->user()->providerProfile()->firstOrCreate([]);

        return ApiResponse::ok([
            'verification_status' => $profile->verification_status->value,
            'rejection_reason' => $profile->rejection_reason,
            'documents' => VerificationDocumentResource::collection(
                $profile->verificationDocuments()->with('providerProfile.user')->orderByDesc('id')->get()
            )->resolve(),
        ]);
    }

    /**
     * Creates a verification document record from the submitted input. It uses validated input,
     * groups changes in a database transaction, locks rows while the transaction is active, reads
     * matching records, saves changes through the database or model layer. Receives $request.
     */
    public function store(Request $request, OptionalProviderDocuments $optional): JsonResponse
    {
        $type = VerificationDocumentType::tryFrom($request->string('document_type')->toString());
        if ($type === VerificationDocumentType::SkillCertificate || ($type === VerificationDocumentType::Other && $request->input('document_subtype') === 'resume')) {
            $data = $request->validate([
                'document' => OptionalProviderDocuments::fileRules(),
                'document_subtype' => ['nullable', Rule::in($type === VerificationDocumentType::SkillCertificate ? OptionalProviderDocuments::CERTIFICATES : ['resume'])],
                'replace_id' => ['nullable', 'integer', 'min:1'],
                'id_classification' => ['prohibited'],
            ]);
            $document = $optional->save($request->user(), $data['document'], $type, $data['document_subtype'] ?? 'other_certificate', $data['replace_id'] ?? null);

            return ApiResponse::ok(new VerificationDocumentResource($document->fresh()->load('providerProfile.user')), 'Document uploaded successfully.');
        }
        $imageOnlyTypes = [
            VerificationDocumentType::GovernmentId->value,
            VerificationDocumentType::SelfieWithId->value,
            VerificationDocumentType::BarangayClearance->value,
        ];
        $rules = [
            'document_type' => ['required', 'string', Rule::in(VerificationDocumentType::values())],
            'replace_id' => ['prohibited'],
            'document_subtype' => ['nullable', Rule::in(['front', 'back', 'portfolio'])],
            'id_classification' => ['nullable', Rule::in(['driver_license', 'umid', 'philid', 'tin', 'passport'])],
        ];
        $request->validate($rules + [
            'document' => [
                'required',
                File::types(in_array($request->input('document_type'), $imageOnlyTypes, true)
                    ? config('webis.uploads.image_mimes')
                    : config('webis.uploads.document_mimes'))
                    ->max(in_array($request->input('document_type'), $imageOnlyTypes, true)
                        ? config('webis.uploads.image_max_kb')
                        : config('webis.uploads.document_max_kb')),
            ],
        ]);

        if ($request->document_type === VerificationDocumentType::GovernmentId->value) {
            $request->validate([
                'document_subtype' => ['required', Rule::in(['front', 'back'])],
                'id_classification' => ['required', Rule::in(['driver_license', 'umid', 'philid', 'tin', 'passport'])],
            ]);
        } elseif (($request->document_subtype && ! ($request->document_type === VerificationDocumentType::Other->value && $request->document_subtype === 'portfolio')) || $request->id_classification) {
            return ApiResponse::error('ID classification and front/back are only used for government ID uploads.', [], 422);
        }

        if (in_array($request->document_type, $imageOnlyTypes, true) && $request->file('document')->getMimeType() === 'application/pdf') {
            return ApiResponse::error('This verification document must be an image file (JPG, PNG, or WebP).', [], 422);
        }

        $profile = $request->user()->providerProfile()->firstOrCreate([]);

        if (!$profile) {
            return ApiResponse::error('Provider profile not found.', [], 404);
        }

        $current = $profile->verificationDocuments()
            ->where('document_type', $request->document_type)
            ->when(in_array($request->document_type, [VerificationDocumentType::GovernmentId->value, VerificationDocumentType::Other->value], true), fn ($query) => $query->where('document_subtype', $request->document_subtype))
            ->latest('id')
            ->first();
        if ($request->document_type !== VerificationDocumentType::Other->value && $current?->status === \App\Enums\DocumentStatus::Approved && ! $current->replacement_requested) {
            return ApiResponse::error('This approved document cannot be replaced unless an administrator requests a new copy.', [], 422);
        }
        if ($request->document_type !== VerificationDocumentType::Other->value && $current?->status === \App\Enums\DocumentStatus::Pending && ! $current->replacement_requested) {
            return ApiResponse::error('This document is already submitted and pending administrator review.', [], 422);
        }
        if ($request->document_type === VerificationDocumentType::Other->value
            && $request->document_subtype === 'portfolio'
            && $current?->status === \App\Enums\DocumentStatus::Pending
            && $current->original_name === $request->file('document')->getClientOriginalName()) {
            return ApiResponse::error('This portfolio file is already submitted and pending administrator review.', [], 422);
        }

        $disk = config('webis.uploads.disk');
        $path = $request->file('document')->store('documents', $disk);
        try {
            $document = DB::transaction(function () use ($request, $profile, $path, $current) {
                $locked = ProviderProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
                $document = $locked->verificationDocuments()->create([
                    'document_type' => $request->document_type,
                    'document_subtype' => $request->document_subtype,
                    'id_classification' => $request->id_classification,
                    'file_path' => $path,
                    'original_name' => $request->file('document')->getClientOriginalName(),
                    'mime_type' => $request->file('document')->getMimeType(),
                    'size_bytes' => $request->file('document')->getSize(),
                ]);

                $required = in_array($request->document_type, [VerificationDocumentType::GovernmentId->value, VerificationDocumentType::SelfieWithId->value, VerificationDocumentType::BarangayClearance->value], true);
                if ($required && $locked->verification_status !== VerificationStatus::Pending) {
                    $locked->forceFill([
                        'verification_status' => VerificationStatus::Pending,
                        'verified_at' => null,
                        'verified_by' => null,
                        'rejection_reason' => null,
                    ])->save();
                    AuditLogger::record($request->user(), 'verification.provider_review_reopened', $locked, [
                        'document_id' => $document->id,
                    ], $request);
                }
                AuditLogger::record($request->user(), $current?->status === \App\Enums\DocumentStatus::Rejected
                    ? 'verification.document_resubmitted' : 'verification.document_uploaded', $document, [
                    'details' => $document->document_type->label(),
                ], $request);

                return $document;
            });
        } catch (\Throwable $error) {
            Storage::disk($disk)->delete($path);
            throw $error;
        }

        return ApiResponse::ok(new VerificationDocumentResource($document->fresh()->load('providerProfile.user')), 'Document uploaded successfully.');
    }

    public function destroy(Request $request, ProviderVerificationDocument $document, OptionalProviderDocuments $optional): JsonResponse
    {
        $this->authorize('delete', $document);
        $optional->delete($request->user(), $document);

        return ApiResponse::noContent('Document removed.');
    }
}
