<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Handles profile API requests and returns responses to the React application.
 */
class ProfileController extends Controller
{
    /**
     * Set password. It uses validated input, saves changes through the database or model layer,
     * records an audit entry, returns the standard API response. Receives $request.
     */
    public function setPassword(SetPasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->forceFill([
            'password' => $request->validated('password'),
            'password_setup_required' => false,
        ])->save();

        \App\Support\AuditLogger::provider($user, 'password_changed');
        return ApiResponse::ok(new UserResource($user->fresh()), 'Password saved successfully.');
    }

    /**
     * Applies the requested profile changes. It uses validated input, saves changes through the
     * database or model layer, records an audit entry, returns the standard API response. Receives
     * $request.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $values = $request->validated();
        $emailChanged = isset($values['email']) && $values['email'] !== $user->email;
        if ($emailChanged) {
            $values['email_verified_at'] = null;
        }
        $user->forceFill($values)->save();
        \App\Support\AuditLogger::provider($user, 'profile_updated');
        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return ApiResponse::ok(
            new UserResource($user->fresh()),
            $emailChanged ? 'Profile updated. Verify your new email address.' : 'Profile updated successfully.'
        );
    }
}
