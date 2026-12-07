<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\UpdateProviderProfileRequest;
use App\Http\Requests\Provider\UpdateProviderServiceAreasRequest;
use App\Http\Requests\Provider\UpdateProviderSkillsRequest;
use App\Http\Resources\ProviderProfileResource;
use App\Models\ProviderServiceArea;
use App\Models\ProviderSkill;
use App\Support\Api\ApiResponse;
use App\Services\ChatModerationService;
use App\Exceptions\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles profile API requests and returns responses to the React application.
 */
class ProfileController extends Controller
{
    /**
     * Returns the requested profile record. It reads matching records, returns the standard API
     * response. Receives $request.
     */
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()
            ->with(['baseBarangay', 'serviceCategory', 'skills', 'serviceAreas'])
            ->firstOrFail();

        return ApiResponse::ok(new ProviderProfileResource($profile));
    }

    /**
     * Applies the requested profile changes. It uses validated input, checks permission, reads
     * matching records, saves changes through the database or model layer, records an audit entry.
     * Receives $request.
     */
    public function update(UpdateProviderProfileRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $this->authorize('update', $profile);

        $data = $request->validated();
        if (! empty($data['welcome_message'])
            && app(ChatModerationService::class)->evaluate($data['welcome_message'])['tier'] !== 'allowed') {
            throw DomainException::unprocessable('The automatic welcome message contains content that SERBISYOLINK does not allow in chat.');
        }
        $profile->update($data);
        \App\Support\AuditLogger::provider($request->user(), 'profile_updated');
        if ($profile->wasChanged(['service_category_id', 'birthdate', 'base_barangay_id'])) {
            \App\Support\AuditLogger::provider($request->user(), 'verification_updated');
        }

        return ApiResponse::ok(new ProviderProfileResource($profile->fresh(['baseBarangay', 'serviceCategory', 'skills', 'serviceAreas'])), 'Profile updated successfully.');
    }

    /**
     * Update skills. It uses validated input, checks permission, groups changes in a database
     * transaction, reads matching records, saves changes through the database or model layer.
     * Receives $request.
     */
    public function updateSkills(UpdateProviderSkillsRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $this->authorize('update', $profile);

        $skills = collect($request->validated('skills'))
            ->map(fn ($skill) => trim($skill))
            ->filter()
            ->unique(fn ($skill) => mb_strtolower($skill))
            ->values();

        DB::transaction(function () use ($profile, $skills) {
            $profile->skills()->delete();

            foreach ($skills as $skill) {
                ProviderSkill::create(['provider_profile_id' => $profile->id, 'skill' => $skill]);
            }
        });

        \App\Support\AuditLogger::provider($request->user(), 'profile_updated', ['details' => 'Skills']);

        return ApiResponse::ok(new ProviderProfileResource($profile->fresh(['baseBarangay', 'skills', 'serviceAreas'])), 'Skills updated successfully.');
    }

    /**
     * Update service areas. It uses validated input, checks permission, groups changes in a
     * database transaction, reads matching records, saves changes through the database or model
     * layer. Receives $request.
     */
    public function updateServiceAreas(UpdateProviderServiceAreasRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $this->authorize('update', $profile);

        $barangayIds = $request->validated('barangay_ids');

        DB::transaction(function () use ($profile, $barangayIds) {
            $profile->serviceAreas()->delete();

            foreach ($barangayIds as $barangayId) {
                ProviderServiceArea::create(['provider_profile_id' => $profile->id, 'barangay_id' => $barangayId]);
            }
        });

        \App\Support\AuditLogger::provider($request->user(), 'profile_updated', ['details' => 'Service areas']);

        return ApiResponse::ok(new ProviderProfileResource($profile->fresh(['baseBarangay', 'skills', 'serviceAreas'])), 'Service areas updated successfully.');
    }
}
