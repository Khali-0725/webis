<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles email verification API requests and returns responses to the React application.
 */
class EmailVerificationController extends Controller
{
    /**
     * Handles verify for email verification. It returns the standard API response. Receives $id,
     * $hash, $service.
     */
    public function verify(int $id, string $hash, \App\Services\VerificationService $service): JsonResponse
    {
        $service->verify($id, $hash);
        return ApiResponse::ok(null, 'Email verified successfully.');
    }

    /**
     * Handles resend for email verification. It returns the standard API response. Receives
     * $request, $service.
     */
    public function resend(Request $request, \App\Services\VerificationService $service): JsonResponse
    {
        $service->resend($request->user());
        return ApiResponse::ok(null, 'Verification link resent.');
    }
}
