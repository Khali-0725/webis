<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles notification API requests and returns responses to the React application.
 */
class NotificationController extends Controller
{
    /**
     * Lists notification records for the caller. It reads matching records, returns the standard
     * API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->latest()
            ->paginate(min($request->integer('per_page', 20), 50));

        return ApiResponse::paginated($notifications, null, [
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Mark read. It reads matching records, returns the standard API response. Receives $request,
     * $notification.
     */
    public function markRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()->notifications()->findOrFail($notification);
        $record->markAsRead();

        return ApiResponse::ok(null, 'Notification marked as read.');
    }
}
