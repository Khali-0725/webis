<?php

namespace Tests\Feature\Provider;

use App\Enums\DocumentStatus;
use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use App\Models\ProviderProfile;
use App\Models\ProviderVerificationDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tests verification document test behavior with the application's test configuration.
 */
class VerificationDocumentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Checks that provider can upload verification document.
     */
    public function test_provider_can_upload_verification_document(): void
    {
        Storage::fake('local');

        $user = User::factory()->provider()->create();
        ProviderProfile::factory()->create(['user_id' => $user->id]);

        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->actingAs($user)
            ->postJson('/api/provider/verification/documents', [
                'document_type' => 'government_id',
                'document' => $file,
            ]);
            
        $response->assertStatus(200);
        $response->assertJsonPath('message', 'Document uploaded successfully.');
    }

    /**
     * Checks that replacing required document reopens review and restricts business access.
     */
    public function test_replacing_required_document_reopens_review_and_restricts_business_access(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $provider->id]);
        foreach ([
            [VerificationDocumentType::GovernmentId, 'front'],
            [VerificationDocumentType::GovernmentId, 'back'],
            [VerificationDocumentType::SelfieWithId, null],
            [VerificationDocumentType::BarangayClearance, null],
        ] as [$type, $subtype]) {
            $document = ProviderVerificationDocument::create([
                'provider_profile_id' => $profile->id,
                'document_type' => $type,
                'document_subtype' => $subtype,
                'file_path' => 'documents/previous.pdf',
                'original_name' => 'previous.pdf',
                'mime_type' => 'application/pdf',
                'size_bytes' => 1024,
            ]);
            $document->forceFill(['status' => DocumentStatus::Approved])->save();
        }

        $this->actingAs($provider)->postJson('/api/provider/verification/documents', [
            'document_type' => VerificationDocumentType::GovernmentId->value,
            'document' => UploadedFile::fake()->create('replacement.pdf', 100, 'application/pdf'),
        ])->assertOk();

        $this->assertEquals(VerificationStatus::Pending, $profile->fresh()->verification_status);
        $this->assertNull($profile->fresh()->verified_at);
        $this->actingAs($provider)->getJson('/api/bookings')->assertForbidden();
    }

    /**
     * Checks that legacy optional document does not revoke approved status.
     */
    public function test_legacy_optional_document_does_not_revoke_approved_status(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $provider->id]);

        $this->actingAs($provider)->postJson('/api/provider/verification/documents', [
            'document_type' => VerificationDocumentType::BusinessPermit->value,
            'document' => UploadedFile::fake()->create('certificate.pdf', 100, 'application/pdf'),
        ])->assertOk();

        $this->assertEquals(VerificationStatus::Approved, $profile->fresh()->verification_status);
    }

    /**
     * Checks that provider can submit certificate and portfolio documents.
     */
    public function test_provider_can_submit_certificate_and_portfolio_documents(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $provider->id]);

        $this->actingAs($provider)->postJson('/api/provider/verification/documents', [
            'document_type' => VerificationDocumentType::SkillCertificate->value,
            'document' => UploadedFile::fake()->create('tesda-certificate.pdf', 100, 'application/pdf'),
        ])->assertOk();

        $this->actingAs($provider)->postJson('/api/provider/verification/documents', [
            'document_type' => VerificationDocumentType::Other->value,
            'document_subtype' => 'portfolio',
            'document' => UploadedFile::fake()->create('portfolio.png', 100, 'image/png'),
        ])->assertOk();

        $this->assertDatabaseHas('provider_verification_documents', [
            'provider_profile_id' => $profile->id,
            'document_type' => VerificationDocumentType::SkillCertificate->value,
            'original_name' => 'tesda-certificate.pdf',
        ]);
        $this->assertDatabaseHas('provider_verification_documents', [
            'provider_profile_id' => $profile->id,
            'document_type' => VerificationDocumentType::Other->value,
            'document_subtype' => 'portfolio',
            'original_name' => 'portfolio.png',
        ]);
    }
}
