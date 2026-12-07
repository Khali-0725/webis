<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\StoreWorkExperienceRequest;
use App\Http\Requests\Provider\UpdateWorkExperienceRequest;
use App\Http\Resources\ProviderWorkExperienceResource;
use App\Models\ProviderWorkExperience;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles work experience API requests and returns responses to the React application.
 */
class WorkExperienceController extends Controller
{
    /**
     * Lists work experience records for the caller. It reads matching records, returns the
     * standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();

        return ApiResponse::ok(ProviderWorkExperienceResource::collection($profile->workExperiences));
    }

    /**
     * Creates a work experience record from the submitted input. It uses validated input, reads
     * matching records, saves changes through the database or model layer, returns the standard
     * API response. Receives $request.
     */
    public function store(StoreWorkExperienceRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $experience = $profile->workExperiences()->create($request->validated());

        return ApiResponse::created(new ProviderWorkExperienceResource($experience), 'Work experience added.');
    }

    /**
     * Applies the requested work experience changes. It uses validated input, checks permission,
     * saves changes through the database or model layer, returns the standard API response.
     * Receives $request, $experience.
     */
    public function update(UpdateWorkExperienceRequest $request, ProviderWorkExperience $experience): JsonResponse
    {
        $this->authorize('update', $experience);

        $experience->update($request->validated());

        return ApiResponse::ok(new ProviderWorkExperienceResource($experience->fresh()), 'Work experience updated.');
    }

    /**
     * Removes the selected work experience record according to the model’s deletion rules. It
     * checks permission, changes the record’s stored or archived state, returns the standard API
     * response. Receives $request, $experience.
     */
    public function destroy(Request $request, ProviderWorkExperience $experience): JsonResponse
    {
        $this->authorize('delete', $experience);

        $experience->delete();

        return ApiResponse::noContent('Work experience deleted.');
    }
}
