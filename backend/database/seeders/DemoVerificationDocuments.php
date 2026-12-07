<?php

namespace Database\Seeders;

use App\Enums\DocumentStatus;
use App\Enums\VerificationDocumentType;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** Private, visibly invalid image fixtures for approved demo providers only. */
class DemoVerificationDocuments
{
    /**
     * Create for. It reads matching records, saves changes through the database or model layer,
     * uses the configured file storage. Receives $profile, $admin.
     */
    public static function createFor(ProviderProfile $profile, User $admin): void
    {
        foreach ([
            [VerificationDocumentType::GovernmentId, 'front'],
            [VerificationDocumentType::GovernmentId, 'back'],
            [VerificationDocumentType::SelfieWithId, null],
            [VerificationDocumentType::BarangayClearance, null],
        ] as [$type, $subtype]) {
            if ($profile->verificationDocuments()->where('document_type', $type->value)->when($subtype, fn ($query) => $query->where('document_subtype', $subtype))->exists()) {
                continue;
            }

            $label = $type->label();
            $image = imagecreatetruecolor(900, 540);
            $background = imagecolorallocate($image, 244, 245, 247);
            $ink = imagecolorallocate($image, 26, 40, 63);
            $warning = imagecolorallocate($image, 175, 40, 32);
            imagefilledrectangle($image, 0, 0, 899, 539, $background);
            imagestring($image, 5, 270, 145, 'SERBISYOLINK TEST DATA', $ink);
            imagestring($image, 5, 240, 240, 'DEMO ONLY - NOT VALID', $warning);
            imagestring($image, 5, 300, 325, $label, $ink);
            ob_start();
            imagepng($image);
            $bytes = ob_get_clean();
            imagedestroy($image);

            $suffix = $subtype ? "-{$subtype}" : '';
            $path = "documents/demo/{$profile->id}/{$type->value}{$suffix}.png";
            if (! Storage::disk(config('webis.uploads.disk'))->put($path, $bytes)) {
                throw new \RuntimeException('Could not write the demo verification fixture.');
            }
            $profile->verificationDocuments()->create([
                'document_type' => $type->value,
                'document_subtype' => $subtype,
                'id_classification' => $type === VerificationDocumentType::GovernmentId ? 'driver_license' : null,
                'file_path' => $path,
                'original_name' => "DEMO-ONLY-{$type->value}{$suffix}.png",
                'mime_type' => 'image/png',
                'size_bytes' => strlen($bytes),
            ])->forceFill([
                'status' => DocumentStatus::Approved,
                'review_notes' => 'Synthetic fixture for local demonstration only; not a valid credential.',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();
        }
    }
}
