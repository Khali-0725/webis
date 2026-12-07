<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\ProviderProfile;
use App\Services\SlotGenerator;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles availability API requests and returns responses to the React application.
 */
class AvailabilityController extends Controller
{
    /**
     * Stores the dependencies or values needed by this object. Receives $slots.
     */
    public function __construct(private readonly SlotGenerator $slots)
    {
    }

    /**
     * Returns the requested availability record. It uses validated input, returns the standard API
     * response. Receives $request, $providerProfile.
     */
    public function show(Request $request, ProviderProfile $providerProfile): JsonResponse
    {
        $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        if (! $providerProfile->isVerified() || ! $providerProfile->is_accepting_bookings
            || ! $providerProfile->user?->canAccessAccount()) {
            return ApiResponse::ok([]);
        }

        $slots = $this->slots->freeSlots($providerProfile->id, $request->string('date')->toString());

        return ApiResponse::ok($slots);
    }
}
