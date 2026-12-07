<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;

/**
 * Handles avatar API requests and returns responses to the React application.
 */
class AvatarController extends Controller
{
    /**
     * Creates a avatar record from the submitted input. It uses validated input, saves changes
     * through the database or model layer, changes the record’s stored or archived state,
     * records an audit entry, uses the configured file storage. Receives $request.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
        ]);

        $user = $request->user();
        $path = $request->file('avatar')->store('avatars', config('webis.uploads.disk'));

        if ($user->avatar_path) {
            Storage::disk(config('webis.uploads.disk'))->delete($user->avatar_path);
        }

        $user->avatar_path = $path;
        $user->save();
        \App\Support\AuditLogger::provider($user, 'profile_updated', ['details' => 'Profile photo'], $request);

        return ApiResponse::ok(null, 'Avatar updated successfully.');
    }
}
