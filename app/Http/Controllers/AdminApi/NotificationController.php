<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Staff;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $query = NotificationService::scopeForUser(AdminNotification::query(), $request->user());


        // Filter: Type
        if ($request->has('type') && !empty($request->type) && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        // Filter: Priority
        if ($request->has('priority') && !empty($request->priority) && $request->priority !== 'all') {
            $query->where('priority', $request->priority);
        }

        // Filter: Unread Only
        if ($request->boolean('unread_only')) {
            $query->where('is_read', false);
        }

        $unreadCount = (clone $query)->where('is_read', false)->count();

        $notifications = $query->orderBy('created_at', 'desc')
            ->limit(50)
            ->get()
            ->map(function ($notif) {
                return [
                    'id' => $notif->id,
                    'title' => $notif->title,
                    'message' => $notif->message,
                    'type' => $notif->type,
                    'eventType' => $notif->event_type ?? null,
                    'priority' => $notif->priority ?? 'normal',
                    'isRead' => (bool)$notif->is_read,
                    'link' => $notif->link,
                    'metadata' => $notif->metadata ?? null,
                    'time' => $notif->created_at ? $notif->created_at->diffForHumans() : 'Recently',
                    'createdAt' => $notif->created_at ? $notif->created_at->toIso8601String() : null,
                ];
            });

        return response()->json([
            'status' => 'success',
            'unreadCount' => $unreadCount,
            'data' => $notifications
        ]);
    }

    public function markAsRead(Request $request, $id)
    {
        $user = $request->user();
        $notification = AdminNotification::findOrFail($id);

        // Security check: only recipient or admin can mark as read
        if ($notification->user_id && $notification->user_id !== $user->id) {
            $staff = Staff::where('user_id', $user->id)->first();
            if (!$staff || !in_array($staff->role, ['super_admin', 'administrator'])) {
                return response()->json(['message' => 'Unauthorized to update this notification'], 403);
            }
        }

        $notification->update(['is_read' => true]);

        return response()->json([
            'status' => 'success',
            'message' => 'Notification marked as read'
        ]);
    }

    public function markAllAsRead(Request $request)
    {
        NotificationService::scopeForUser(AdminNotification::query(), $request->user())
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'status' => 'success',
            'message' => 'All notifications marked as read'
        ]);
    }
}

