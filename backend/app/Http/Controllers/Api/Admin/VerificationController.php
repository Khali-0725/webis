<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\DocumentStatus;
use App\Enums\VerificationStatus;
use App\Enums\VerificationDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Resources\VerificationDocumentResource;
use App\Http\Resources\Admin\VerificationProviderResource;
use App\Models\ProviderVerificationDocument;
use App\Models\ProviderProfile;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use App\Exceptions\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Handles verification API requests and returns responses to the React application.
 */
class VerificationController extends Controller
{
    /**
     * Lists verification records for the caller. It uses validated input, reads matching records,
     * returns the standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in([...DocumentStatus::values(), 'all'])],
            'profile_status' => ['nullable', Rule::in(VerificationStatus::values())],
            'optional_only' => ['sometimes', 'boolean'],
        ]);

        $query = ProviderVerificationDocument::with('providerProfile.user');
        if (! empty($validated['optional_only'])) {
            $query->whereIn('document_type', [VerificationDocumentType::SkillCertificate->value, VerificationDocumentType::Other->value]);
        }
        if (($validated['status'] ?? 'pending') !== 'all') {
            $query->where('status', $validated['status'] ?? DocumentStatus::Pending->value);
        }
        if (! empty($validated['profile_status'])) {
            $query->whereHas('providerProfile', fn ($q) => $q->where('verification_status', $validated['profile_status']));
        }

        $perPage = min($request->integer('per_page', config('webis.pagination.default')), config('webis.pagination.max'));

        return ApiResponse::paginated(
            $query->orderByDesc('created_at')->paginate($perPage),
            VerificationDocumentResource::class,
            ['counts' => [
                'pending' => ProviderVerificationDocument::where('status', DocumentStatus::Pending->value)->count(),
                'verified' => ProviderProfile::where('verification_status', VerificationStatus::Approved->value)->count(),
                'pending_activation' => $this->pendingActivationQuery()->count(),
                'unverified' => $this->unverifiedQuery()->count(),
                'rejected' => ProviderProfile::where('verification_status', VerificationStatus::Rejected->value)->count(),
            ]],
        );
    }

    /** Overall provider status, including accounts that have not uploaded a document yet. */
    public function providers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(VerificationStatus::values())],
            'ready' => ['nullable', Rule::in(['0', '1', 0, 1, 'true', 'false', true, false])],
        ]);
        $perPage = min(max(1, $request->integer('per_page', config('webis.pagination.default'))), config('webis.pagination.max'));
        $query = ProviderProfile::query()->where('verification_status', $validated['status']);

        if ($validated['status'] === VerificationStatus::Pending->value && array_key_exists('ready', $validated)) {
            $query = filter_var($validated['ready'], FILTER_VALIDATE_BOOLEAN)
                ? $this->pendingActivationQuery($query)
                : $this->unverifiedQuery($query);
        }

        $query->with(['user', 'verificationDocuments']);

        return ApiResponse::paginated(
            $query->orderByDesc('created_at')->paginate($perPage),
            VerificationProviderResource::class,
        );
    }

    /** Approve one document; the provider still requires a separate final decision. */
    public function approve(Request $request, ProviderVerificationDocument $document): JsonResponse
    {
        DB::transaction(function () use ($request, $document) {
            $document = ProviderVerificationDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->status !== DocumentStatus::Pending) {
                throw \App\Exceptions\DomainException::conflict('Only a pending document can be approved.');
            }
            $document->forceFill([
                'status' => DocumentStatus::Approved,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
            ])->save();
            AuditLogger::record($request->user(), 'verification.document_approved', $document, [], $request);
        });
        return ApiResponse::ok(null, $document->isOptionalManaged()
            ? 'Optional document approved.'
            : 'Document approved. Final provider approval is still required.');
    }

    /**
     * Handles reject for verification. It groups changes in a database transaction, locks rows
     * while the transaction is active, reads matching records, saves changes through the database
     * or model layer, records an audit entry. Receives $request, $document.
     */
    public function reject(Request $request, ProviderVerificationDocument $document): JsonResponse
    {
        $validated = \App\Support\DecisionReason::read($request, \App\Support\DecisionReason::VERIFICATION, max: 500);

        DB::transaction(function () use ($request, $document, $validated) {
            $document = ProviderVerificationDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($document->status !== DocumentStatus::Pending) {
                throw \App\Exceptions\DomainException::conflict('Only a pending document can be rejected.');
            }
            $document->forceFill([
                'status' => DocumentStatus::Rejected,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
                'review_notes' => $validated['reason'] ?? null,
            ])->save();

            if ($this->isCurrentRequiredDocument($document)) {
                $document->providerProfile->forceFill([
                    'verification_status' => VerificationStatus::Rejected,
                    'verified_at' => null,
                    'verified_by' => null,
                    'rejection_reason' => $validated['reason'],
                ])->save();
                AuditLogger::record($request->user(), 'verification.provider_rejected', $document->providerProfile, $validated, $request);
            }
            AuditLogger::record($request->user(), 'verification.document_rejected', $document, $validated, $request);
        });

        return ApiResponse::ok(null, 'Document rejected.');
    }

    /**
     * Request replacement. It saves changes through the database or model layer, records an audit
     * entry, returns the standard API response. Receives $request, $document.
     */
    public function requestReplacement(Request $request, ProviderVerificationDocument $document): JsonResponse
    {
        if ($document->status !== DocumentStatus::Approved) {
            throw DomainException::conflict('Only an approved document can be sent back for replacement.');
        }

        $document->forceFill(['replacement_requested' => true])->save();
        AuditLogger::record($request->user(), 'verification.document_replacement_requested', $document, [], $request);

        return ApiResponse::ok(new VerificationDocumentResource($document->fresh()->load('providerProfile.user')), 'Replacement requested from provider.');
    }

    /**
     * Approve provider. It groups changes in a database transaction, locks rows while the
     * transaction is active, reads matching records, saves changes through the database or model
     * layer, records an audit entry. Receives $request, $providerProfile.
     */
    public function approveProvider(Request $request, ProviderProfile $providerProfile): JsonResponse
    {
        DB::transaction(function () use ($request, $providerProfile) {
            $profile = ProviderProfile::whereKey($providerProfile->id)->lockForUpdate()->firstOrFail();
            foreach ($this->requiredDocumentRequirements() as [$requiredType, $subtype]) {
                $currentDocument = $profile->verificationDocuments()
                    ->where('document_type', $requiredType->value)
                    ->when($subtype, fn ($query) => $query->where('document_subtype', $subtype))
                    ->orderByDesc('id')
                    ->first();
                if ($currentDocument?->status !== DocumentStatus::Approved) {
                    throw \App\Exceptions\DomainException::unprocessable("The latest {$requiredType->label()} must be approved before provider approval.");
                }
            }

            $profile->forceFill([
                'verification_status' => VerificationStatus::Approved,
                'verified_at' => now(),
                'verified_by' => $request->user()->id,
                'rejection_reason' => null,
            ])->save();
            AuditLogger::record($request->user(), 'verification.provider_approved', $profile, [], $request);
        });

        return ApiResponse::ok(null, 'Provider verified.');
    }

    /**
     * Handles bulk for verification. It uses validated input, groups changes in a database
     * transaction, locks rows while the transaction is active, reads matching records, saves
     * changes through the database or model layer. Receives $request.
     */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'document_ids' => ['required', 'array', 'min:1', 'max:100'],
            'document_ids.*' => ['required', 'integer', 'distinct', 'exists:provider_verification_documents,id'],
            'action' => ['required', Rule::in(['approve', 'reject'])],
        ]);
        if ($data['action'] === 'reject') {
            $data += \App\Support\DecisionReason::read($request, \App\Support\DecisionReason::VERIFICATION, max: 500);
        }

        $processed = DB::transaction(function () use ($request, $data) {
            $documents = ProviderVerificationDocument::whereIn('id', $data['document_ids'])
                ->where('status', DocumentStatus::Pending->value)
                ->lockForUpdate()->get();

            foreach ($documents as $document) {
                $approve = $data['action'] === 'approve';
                $document->forceFill([
                    'status' => $approve ? DocumentStatus::Approved : DocumentStatus::Rejected,
                    'reviewed_at' => now(),
                    'reviewed_by' => $request->user()->id,
                    'review_notes' => $approve ? null : $data['reason'],
                ])->save();
                if (! $approve && $this->isCurrentRequiredDocument($document)) {
                    $document->providerProfile->forceFill([
                        'verification_status' => VerificationStatus::Rejected,
                        'verified_at' => null,
                        'verified_by' => null,
                        'rejection_reason' => $data['reason'],
                    ])->save();
                    AuditLogger::record($request->user(), 'verification.provider_rejected', $document->providerProfile, array_intersect_key($data, array_flip(['reason', 'reason_category'])), $request);
                }
                AuditLogger::record($request->user(), $approve ? 'verification.document_approved' : 'verification.document_rejected', $document, $approve ? [] : array_intersect_key($data, array_flip(['reason', 'reason_category'])), $request);
            }

            return $documents->count();
        });

        return ApiResponse::ok(['processed' => $processed, 'skipped' => count($data['document_ids']) - $processed]);
    }

    /**
     * Returns whether the current value satisfies the current required document check. Receives
     * $document.
     */
    private function isCurrentRequiredDocument(ProviderVerificationDocument $document): bool
    {
        if (! in_array($document->document_type, [
            VerificationDocumentType::GovernmentId,
            VerificationDocumentType::SelfieWithId,
            VerificationDocumentType::BarangayClearance,
        ], true)) {
            return false;
        }

        return $document->providerProfile->verificationDocuments()
            ->where('document_type', $document->document_type->value)
            ->when($document->document_subtype, fn ($query) => $query->where('document_subtype', $document->document_subtype))
            ->orderByDesc('id')
            ->value('id') === $document->id;
    }

    /**
     * Handles pending activation query for verification. Receives $query.
     */
    private function pendingActivationQuery(?Builder $query = null): Builder
    {
        $query ??= ProviderProfile::query();

        $query->where('verification_status', VerificationStatus::Pending->value);
        foreach ($this->requiredDocumentRequirements() as [$type, $subtype]) {
            $this->whereCurrentRequiredDocument($query, $type, DocumentStatus::Approved, $subtype);
        }

        return $query;
    }

    /**
     * Handles unverified query for verification. Receives $query.
     */
    private function unverifiedQuery(?Builder $query = null): Builder
    {
        $query ??= ProviderProfile::query();

        $query->where('verification_status', VerificationStatus::Pending->value)
            ->where(function (Builder $pending) {
                $pending->whereDoesntHave('verificationDocuments', function (Builder $documents) {
                    $this->constrainCurrentRequiredDocument($documents, VerificationDocumentType::GovernmentId, DocumentStatus::Approved, 'front');
                })->orWhereDoesntHave('verificationDocuments', function (Builder $documents) {
                    $this->constrainCurrentRequiredDocument($documents, VerificationDocumentType::GovernmentId, DocumentStatus::Approved, 'back');
                })->orWhereDoesntHave('verificationDocuments', function (Builder $documents) {
                    $this->constrainCurrentRequiredDocument($documents, VerificationDocumentType::SelfieWithId, DocumentStatus::Approved);
                })->orWhereDoesntHave('verificationDocuments', function (Builder $documents) {
                    $this->constrainCurrentRequiredDocument($documents, VerificationDocumentType::BarangayClearance, DocumentStatus::Approved);
                });
            });

        return $query;
    }

    /**
     * Handles where current required document for verification. Receives $query, $type, $status,
     * $subtype.
     */
    private function whereCurrentRequiredDocument(Builder $query, VerificationDocumentType $type, DocumentStatus $status, ?string $subtype = null): void
    {
        $query->whereHas('verificationDocuments', function (Builder $documents) use ($type, $status, $subtype) {
            $this->constrainCurrentRequiredDocument($documents, $type, $status, $subtype);
        });
    }

    /**
     * Handles constrain current required document for verification. Receives $query, $type,
     * $status, $subtype.
     */
    private function constrainCurrentRequiredDocument(Builder $query, VerificationDocumentType $type, DocumentStatus $status, ?string $subtype = null): void
    {
        $query->where('document_type', $type->value)
            ->where('status', $status->value)
            ->when($subtype, fn ($query) => $query->where('document_subtype', $subtype))
            ->whereRaw(
                'provider_verification_documents.id = (SELECT MAX(latest.id) FROM provider_verification_documents latest WHERE latest.provider_profile_id = provider_verification_documents.provider_profile_id AND latest.document_type = ? AND (latest.document_subtype = ? OR (? IS NULL AND latest.document_subtype IS NULL)))',
                [$type->value, $subtype, $subtype],
            );
    }

    /** @return array<int, array{0: VerificationDocumentType, 1: ?string}> */
    private function requiredDocumentRequirements(): array
    {
        return [
            [VerificationDocumentType::GovernmentId, 'front'],
            [VerificationDocumentType::GovernmentId, 'back'],
            [VerificationDocumentType::SelfieWithId, null],
            [VerificationDocumentType::BarangayClearance, null],
        ];
    }
}
