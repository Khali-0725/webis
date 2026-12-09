<?php

namespace Tests\Feature\Provider;

use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OptionalProviderDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_ignores_document_fields_and_saves_only_a_password_hash(): void
    {
        Storage::fake(config('webis.uploads.disk'));
        $password = 'Provider123!';
        $response = $this->post('/api/auth/register', [
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'tesda@example.com',
            'role' => 'provider', 'password' => $password, 'password_confirmation' => $password,
            'accepted_terms' => '1', 'accepted_provider_agreement' => '1',
            'certificates' => [['type' => 'tesda', 'file' => $this->pdf('tesda.pdf')]],
            'resume' => $this->pdf('resume.pdf'),
            'portfolio' => $this->pdf('portfolio.pdf'),
        ])->assertCreated();

        $user = User::findOrFail($response->json('data.id'));
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(password_verify($password, $user->password));
        $response->assertJsonMissingPath('data.password');
        $this->assertSame(0, $user->providerProfile->verificationDocuments()->count());
        $this->assertSame([], Storage::disk(config('webis.uploads.disk'))->allFiles());

    }

    public function test_certificate_review_is_independent_of_account_verification_and_requires_ownership(): void
    {
        Storage::fake(config('webis.uploads.disk'));
        $provider = User::factory()->provider()->create();
        $profile = ProviderProfile::factory()->verified()->create(['user_id' => $provider->id]);
        $other = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($provider);
        $tesda = $this->upload('skill_certificate', 'tesda', 'tesda.pdf');
        $this->assertDatabaseHas('provider_verification_documents', [
            'id' => $tesda, 'provider_profile_id' => $profile->id, 'document_subtype' => 'tesda', 'status' => 'pending',
        ]);
        $prc = $this->upload('skill_certificate', 'prc', 'prc.pdf');
        $training = $this->upload('skill_certificate', 'training', 'training.pdf');

        $this->actingAs($other)->getJson('/api/files/verification-document/'.$prc)->assertForbidden();
        $this->deleteJson('/api/provider/verification/documents/'.$prc)->assertForbidden();
        $this->post('/api/provider/verification/documents', [
            'document_type' => 'skill_certificate', 'document_subtype' => 'prc',
            'document' => $this->pdf('different.pdf'), 'replace_id' => $prc,
        ])->assertNotFound();

        $this->actingAs($admin)->get('/api/files/verification-document/'.$prc)->assertOk();
        $this->patchJson('/api/admin/verification/documents/'.$prc.'/approve')->assertOk();
        $this->patchJson('/api/admin/verification/documents/'.$training.'/reject', [
            'reason_category' => 'other', 'reason' => 'The issuer is unreadable.',
        ])->assertOk();
        $this->assertDatabaseHas('provider_verification_documents', [
            'id' => $training, 'status' => 'rejected', 'review_notes' => 'The issuer is unreadable.', 'reviewed_by' => $admin->id,
        ]);
        $this->assertTrue($profile->fresh()->isVerified());

        $this->actingAs($provider)->getJson('/api/provider/verification')
            ->assertJsonFragment(['id' => $prc, 'status' => 'approved'])
            ->assertJsonFragment(['id' => $training, 'status' => 'rejected', 'review_notes' => 'The issuer is unreadable.']);
    }

    public function test_resume_can_be_replaced_and_removed_but_an_invalid_file_is_rejected(): void
    {
        Storage::fake(config('webis.uploads.disk'));
        $provider = User::factory()->provider()->create();
        $this->actingAs($provider);
        $first = $this->upload('other', 'resume', 'first.pdf');
        $second = $this->upload('other', 'resume', 'updated.pdf', $first);
        $this->assertSoftDeleted('provider_verification_documents', ['id' => $first]);
        $this->getJson('/api/files/verification-document/'.$first)->assertNotFound();
        $this->getJson('/api/provider/verification')->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.documents.0.original_name', 'updated.pdf');
        $plainText = UploadedFile::fake()->createWithContent('fake.pdf', 'This plain text is not a PDF.');
        $this->post('/api/provider/verification/documents', [
            'document_type' => 'other', 'document_subtype' => 'resume',
            'document' => new UploadedFile($plainText->getPathname(), 'fake.pdf', 'application/pdf', null, true),
        ])->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->deleteJson('/api/provider/verification/documents/'.$second)->assertOk();
        $this->getJson('/api/provider/verification')->assertJsonCount(0, 'data.documents');
    }

    private function upload(string $type, string $subtype, string $filename, ?int $replace = null): int
    {
        return $this->post('/api/provider/verification/documents', [
            'document_type' => $type, 'document_subtype' => $subtype, 'document' => $this->pdf($filename),
            ...($replace ? ['replace_id' => $replace] : []),
        ])->assertOk()->json('data.id');
    }

    private function pdf(string $filename): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
    }
}
