<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side role gate. Usage: ->middleware('role:admin') or 'role:client,provider'.
 *
 * This is the coarse gate that keeps whole route groups apart. Record-level
 * ownership is still enforced by Policies - never rely on this alone.
 */
class EnsureUserRole
{
    /**
     * Handles the incoming request or command. It returns the standard API response, passes
     * eligible requests to the next middleware or controller. Receives $request, $next, $roles.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error('You must be signed in to do that.', [], 401);
        }

        if (! $user->canAccessAccount()) {
            return ApiResponse::error('This account is suspended or terminated.', [], 403);
        }

        if (! in_array($user->role->value, $roles, true)) {
            return ApiResponse::error('You are not allowed to perform this action.', [], 403);
        }

        // Read current account approval from the database because replacing required ID
        // documents revokes approval. Optional documents have their own review status.
        if ($user->isProvider()
            && ! $user->providerProfile()->first()?->isVerified()
            && ! $request->is(
                'api/provider/ping',
                'api/provider/audit-logs',
                'api/provider/audit-logs/export',
                'api/provider/verification/documents',
                'api/provider/verification/documents/*',
                'api/provider/verification',
                'api/provider/profile',
                'api/provider/skills',
                'api/provider/service-areas',
                'api/provider/work-experiences*',
            )) {
            return ApiResponse::error('Complete both government ID sides, selfie with ID, and proof of address review before using provider features.', [], 403);
        }

        return $next($request);
    }
}
