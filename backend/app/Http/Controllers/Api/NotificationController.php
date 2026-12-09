<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Notifications\AccountEventNotification;
use App\Support\Api\ApiResponse;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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
        $query = $this->visibleNotifications($request);
        $unreadCount = (clone $query)->whereNull('read_at')->count();
        $notifications = $query->paginate(max(1, min($request->integer('per_page', 20), 50)));

        return ApiResponse::paginated($notifications, null, [
            'unread_count' => $unreadCount,
        ]);
    }

    /**
     * Mark read. It reads matching records, returns the standard API response. Receives $request,
     * $notification.
     */
    public function markRead(Request $request, string $notification): JsonResponse
    {
        $record = $this->visibleNotifications($request)->findOrFail($notification);
        $record->markAsRead();

        return ApiResponse::ok(null, 'Notification marked as read.');
    }

    private function visibleNotifications(Request $request): MorphMany
    {
        $user = $request->user();
        $query = $user->notifications();
        if ($user->isSuperAdmin()) {
            $query->whereIn('data->event', AccountEventNotification::SUPER_ADMIN_EVENTS);
        }

        return $query;
    }
}
