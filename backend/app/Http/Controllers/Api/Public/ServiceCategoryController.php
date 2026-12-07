<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceCategoryResource;
use App\Models\ServiceCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Handles service category API requests and returns responses to the React application.
 */
class ServiceCategoryController extends Controller
{
    /**
     * Lists service category records for the caller. It reads matching records, returns the
     * standard API response.
     */
    public function index(): JsonResponse
    {
        // Cache the materialised array, never the models - see ApiResponse::toArray().
        $categories = Cache::remember('public:service-categories', now()->addMinutes(10), function () {
            return ApiResponse::toArray(ServiceCategoryResource::collection(
                ServiceCategory::active()->ordered()->get(),
            ));
        });

        return ApiResponse::ok($categories);
    }
}
