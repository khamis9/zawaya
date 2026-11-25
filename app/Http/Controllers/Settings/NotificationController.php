<?php

namespace App\Http\Controllers\Settings;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\NotificationPreferencesRequest;
use App\Http\Requests\Settings\PushSubscriptionRequest;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\Notifier;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Notifications: push on this device (several devices per user),
 * a test notification, and which types reach the devices. The bell always
 * keeps every notification.
 */
class NotificationController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = self::user($request);

        return Inertia::render('settings/notifications', [
            'types' => array_map(fn (NotificationType $type): array => [
                'type' => $type->value,
                'push' => $user->wantsPush($type),
            ], NotificationType::configurableFor($user)),
            'devices' => $user->pushSubscriptions()->count(),
        ]);
    }

    public function update(NotificationPreferencesRequest $request): RedirectResponse
    {
        $user = self::user($request);
        $user->notification_preferences = $request->preferences();
        $user->save();

        Toast::success('settings.notifications.toasts.saved');

        return back();
    }

    /**
     * Subscribe this device (or refresh its keys). A device belongs to the
     * last user who turned notifications on with it.
     */
    public function subscribe(PushSubscriptionRequest $request): HttpResponse
    {
        self::user($request)->updatePushSubscription(
            (string) $request->validated('endpoint'),
            $request->validated('keys.p256dh'),
            $request->validated('keys.auth'),
            $request->validated('content_encoding') ?? 'aes128gcm',
        );

        return response()->noContent();
    }

    /**
     * Stop this device's push (also done when signing out). While
     * impersonating, the device is the administrator's, so it is their
     * subscription that goes.
     */
    public function unsubscribe(PushSubscriptionRequest $request): HttpResponse
    {
        $owner = Impersonation::trustedImpersonator() ?? self::user($request);
        $owner->deletePushSubscription((string) $request->validated('endpoint'));

        return response()->noContent();
    }

    public function test(Request $request): RedirectResponse
    {
        Notifier::test(self::user($request));

        Toast::success('settings.notifications.toasts.test_sent');

        return back();
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
