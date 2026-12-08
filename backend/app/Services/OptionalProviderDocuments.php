<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\VerificationDocumentType;
use App\Exceptions\DomainException;
use App\Models\ProviderProfile;
use App\Models\ProviderVerificationDocument;
use App\Models\User;
use App\Support\AuditLogger;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class OptionalProviderDocuments
{
    public const CERTIFICATES = ['tesda', 'prc', 'training', 'other_certificate'];

    public static function registrationRules(): array
    {
        return [
            'certificates' => ['exclude_unless:role,provider', 'sometimes', 'array', 'max:5'],
            'certificates.*' => ['required', 'array:type,file'],
            'certificates.*.type' => ['required', Rule::in(self::CERTIFICATES)],
            'certificates.*.file' => self::fileRules(config('webis.uploads.image_max_kb')),
            'resume' => ['exclude_unless:role,provider', 'sometimes', ...self::fileRules(config('webis.uploads.image_max_kb'))],
        ];
    }

    public static function fileRules(?int $maxKilobytes = null): array
    {
        return [
            'required', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max($maxKilobytes ?? config('webis.uploads.document_max_kb')),
            'extensions:pdf,jpg,jpeg,png',
            'mimetypes:application/pdf,image/jpeg,image/png',
        ];
    }

    /** Creates the account and its optional document rows together, cleaning up files on rollback. */
    public function register(array $data, Closure $createUser): User
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($data, $createUser, &$paths) {
                $user = $createUser();
                if (! $user->isProvider() || (empty($data['certificates']) && empty($data['resume']))) {
                    return $user;
                }

                $profile = $user->providerProfile()->firstOrFail();
                foreach ($data['certificates'] ?? [] as $certificate) {
                    $this->persist($user, $profile, $certificate['file'], VerificationDocumentType::SkillCertificate, $certificate['type'], $paths);
                }
                if (isset($data['resume'])) {
                    $this->persist($user, $profile, $data['resume'], VerificationDocumentType::Other, 'resume', $paths);
                }

                return $user;
            });
        } catch (\Throwable $exception) {
            Storage::disk(config('webis.uploads.disk'))->delete($paths);
            throw $exception;
        }
    }

    public function save(User $user, UploadedFile $file, VerificationDocumentType $type, string $subtype, ?int $replaceId): ProviderVerificationDocument
    {
        $profile = $user->providerProfile()->firstOrCreate([]);
        $paths = [];
        try {
            return DB::transaction(function () use ($user, $profile, $file, $type, $subtype, $replaceId, &$paths) {
                $profile = ProviderProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
                $current = $replaceId
                    ? $profile->verificationDocuments()->whereKey($replaceId)->lockForUpdate()->firstOrFail()
                    : ($subtype === 'resume' ? $profile->verificationDocuments()->where('document_type', $type->value)
                        ->where('document_subtype', 'resume')->latest('id')->lockForUpdate()->first() : null);

                if ($current && (! $current->isOptionalManaged() || $current->document_type !== $type)) {
                    throw DomainException::unprocessable('This document cannot be replaced with the selected type.');
                }

                $document = $this->persist($user, $profile, $file, $type, $subtype, $paths, $current);
                if ($current) {
                    $this->remove($user, $current);
                }

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk(config('webis.uploads.disk'))->delete($paths);
            throw $exception;
        }
    }

    public function delete(User $user, ProviderVerificationDocument $document): void
    {
        DB::transaction(function () use ($user, $document) {
            ProviderProfile::whereKey($document->provider_profile_id)->lockForUpdate()->firstOrFail();
            $this->remove($user, ProviderVerificationDocument::whereKey($document->id)->lockForUpdate()->firstOrFail());
        });
    }

    private function persist(User $user, ProviderProfile $profile, UploadedFile $file, VerificationDocumentType $type, string $subtype, array &$paths, ?ProviderVerificationDocument $current = null): ProviderVerificationDocument
    {
        $path = $file->store('documents', ['disk' => config('webis.uploads.disk'), 'visibility' => 'private']);
        if (! is_string($path)) {
            throw DomainException::unprocessable('The document could not be stored. Please try again.');
        }
        $paths[] = $path;

        $document = $profile->verificationDocuments()->create([
            'document_type' => $type,
            'document_subtype' => $subtype,
            'file_path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
        ]);
        AuditLogger::record($user, $current?->status === DocumentStatus::Rejected
            ? 'verification.document_resubmitted' : 'verification.document_uploaded', $document, ['details' => $type->label()]);

        return $document;
    }

    private function remove(User $user, ProviderVerificationDocument $document): void
    {
        $document->delete();
        AuditLogger::record($user, 'verification.document_removed', $document);
        DB::afterCommit(function () use ($document) {
            try {
                Storage::disk(config('webis.uploads.disk'))->delete($document->file_path);
            } catch (\Throwable) {
                // The archived record is no longer routable, even if storage needs a later cleanup.
                report(new \RuntimeException('Could not remove an archived provider document.'));
            }
        });
    }
}
