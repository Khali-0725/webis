<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Handles faq API requests and returns responses to the React application.
 */
class FaqController extends Controller
{
    /**
     * Lists faq records for the caller. It reads matching records, returns the standard API
     * response.
     */
    public function index(): JsonResponse
    {
        return ApiResponse::ok(Faq::query()->where('is_published', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'question', 'answer']));
    }
}
