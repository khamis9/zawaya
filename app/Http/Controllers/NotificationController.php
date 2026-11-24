<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Each user's own notifications: the bell (JSON, so refreshing it never
 * interrupts a page visit) and the full list. Nobody reaches anyone else's.
 */
class NotificationController extends Controller
{
    public const int BELL_SIZE = 10;

    public function index(Request $request): Response
    {
        $user = self::user($request);
        $unreadOnly = $request->query('filter') === 'unread';

        $notifications = $user->notifications()
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('notifications/index', [
            'notifications' => NotificationResource::collection($notifications),
            'filter' => $unreadOnly ? 'unread' : 'all',
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * The bell: the unread count and the latest entries.
     */
    public function latest(Request $request): JsonResponse
    {
        $user = self::user($request);

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => NotificationResource::collection($user->notifications()->limit(self::BELL_SIZE)->get()),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $user = self::user($request);
        $user->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return $this->answer($request, $user);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $user = self::user($request);
        $user->unreadNotifications()->update(['read_at' => now()]);

        return $this->answer($request, $user);
    }

    private function answer(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['unread' => $user->unreadNotifications()->count()]);
        }

        return back();
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
