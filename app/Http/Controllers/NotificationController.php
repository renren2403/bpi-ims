<?php
#NotificationController.php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    /**
     * Display the authenticated user's notification inbox or JSON bell payload.
     */
    public function index(Request $request): View|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $request->input('filter') === 'unread' ? 'unread' : 'all';

        if ($request->expectsJson()) {
            $unreadCount = $user->unreadNotifications()->count();
            $items = $user->notifications()
                ->latest()
                ->limit(15)
                ->get()
                ->map(fn (DatabaseNotification $notification): array => [
                    'id' => $notification->id,
                    'title' => (string) ($notification->data['title'] ?? 'Notification'),
                    'body' => (string) ($notification->data['body'] ?? ''),
                    'event_key' => (string) ($notification->data['event_key'] ?? 'workflow.alert'),
                    'tone' => (string) ($notification->data['tone'] ?? 'sky'),
                    'action_url' => (string) ($notification->data['action_url'] ?? route('notifications.index')),
                    'action_label' => (string) ($notification->data['action_label'] ?? 'Open'),
                    'is_read' => $notification->read_at !== null,
                    'created_human' => $notification->created_at?->diffForHumans() ?? 'Just now',
                    'read_url' => route('notifications.read', $notification->id),
                ])
                ->values();

            return response()->json([
                'unread_count' => $unreadCount,
                'items' => $items,
            ]);
        }

        $query = $filter === 'unread'
            ? $user->unreadNotifications()->latest()
            : $user->notifications()->latest();

        $notifications = $query->paginate(20)->withQueryString();
        $unreadCount = $user->unreadNotifications()->count();

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'filter' => $filter,
        ]);
    }

    /**
     * Mark a single database notification owned by the user as read and redirect or return JSON.
     */
    public function markAsRead(Request $request, string $id): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()
            ->where('id', $id)
            ->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => $user->unreadNotifications()->count(),
            ]);
        }

        $targetUrl = trim((string) ($notification->data['action_url'] ?? ''));

        return redirect()->to($targetUrl !== '' ? $targetUrl : route('notifications.index'));
    }

    /**
     * Mark all unread notifications owned by the user as read.
     */
    public function markAllAsRead(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->unreadNotifications()->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => 0,
            ]);
        }

        return back()->with('status', 'All notifications marked as read.');
    }
}
