<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\BarangayResource;
use App\Models\Barangay;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Handles barangay API requests and returns responses to the React application.
 */
class BarangayController extends Controller
{
    /**
     * Lists barangay records for the caller. It reads matching records, returns the standard API
     * response.
     */
    public function index(): JsonResponse
    {
        $barangays = Barangay::active()->orderBy('name')->get();

        return ApiResponse::ok(BarangayResource::collection($barangays));
    }
}
