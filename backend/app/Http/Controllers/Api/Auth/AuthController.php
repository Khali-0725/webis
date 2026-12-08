<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GoogleAuthRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\GoogleAuthService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Handles auth API requests and returns responses to the React application.
 */
class AuthController extends Controller
{
    /**
     * Stores the dependencies or values needed by this object. Receives $auth.
     */
    public function __construct(private readonly AuthService $auth) {}

    /**
     * POST /api/auth/register
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->validated());

        // Sign the new account in immediately so the SPA can go straight to
        // the role dashboard instead of bouncing through the login form.
        $this->auth->login($request, $user->email, $request->validated('password'));

        return ApiResponse::created(
            new UserResource($user->fresh()),
            'Welcome to SERBISYOLINK, '.$user->first_name.'.'
        );
    }

    /**
     * POST /api/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $key = 'login:'.$request->throttleKey();

        if (RateLimiter::tooManyAttempts($key, maxAttempts: 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => ["Too many sign-in attempts. Try again in {$seconds} seconds."],
            ])->status(429);
        }

        try {
            $user = $this->auth->login(
                $request,
                $request->validated('email'),
                $request->validated('password'),
                (bool) $request->boolean('remember'),
            );
        } catch (\Throwable $e) {
            RateLimiter::hit($key, decaySeconds: 60);

            throw $e;
        }

        RateLimiter::clear($key);

        return ApiResponse::ok(
            new UserResource($user),
            'Signed in successfully.'
        );
    }

    /**
     * POST /api/auth/google
     *
     * "Continue with Google" - verifies the ID token from Google Identity
     * Services, then signs in (linking onto a matching email if needed) or,
     * when `role` was sent, creates the account first.
     */
    public function google(GoogleAuthRequest $request, GoogleAuthService $googleAuth): JsonResponse
    {
        $claims = $googleAuth->verify($request->validated('credential'));

        ['user' => $user, 'created' => $created] = $this->auth->loginWithGoogle(
            $request,
            $claims,
            $request->validated('role'),
            $request->validated('password'),
            $request->safe()->only(['certificates', 'resume']),
        );

        return $created
            ? ApiResponse::created(new UserResource($user->fresh()), 'Welcome to SERBISYOLINK, '.$user->first_name.'.')
            : ApiResponse::ok(new UserResource($user), 'Signed in successfully.');
    }

    /**
     * POST /api/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request);

        return ApiResponse::noContent('Signed out.');
    }

    /**
     * GET /api/auth/me
     *
     * Called once on SPA boot to rehydrate the session.
     */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new UserResource($request->user()));
    }

    /**
     * Handles activity for auth. It saves changes through the database or model layer, returns the
     * standard API response. Receives $request.
     */
    public function activity(Request $request): JsonResponse
    {
        $request->user()->forceFill(['last_seen_at' => now()])->saveQuietly();

        return ApiResponse::noContent();
    }

    /**
     * Handles presence for auth. It saves changes through the database or model layer, returns the
     * standard API response. Receives $request.
     */
    public function presence(Request $request): JsonResponse
    {
        $request->user()->forceFill(['last_seen_at' => now()])->saveQuietly();

        return ApiResponse::noContent();
    }
}
