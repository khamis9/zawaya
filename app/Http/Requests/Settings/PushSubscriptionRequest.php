<?php

namespace App\Http\Requests\Settings;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\PushSubscription;

/**
 * A browser's push subscription (`PushSubscription.toJSON()`), sent when the
 * user turns notifications on for this device, or only its endpoint to turn
 * them off.
 */
class PushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The browsers' push services (Chrome, Edge, Opera, Samsung and Brave use
     * Google's; Edge on Windows may use WNS). The server POSTs to a saved
     * endpoint on every notification, so any other address would let a
     * signed-in user make the server call into its own network.
     */
    public const array PUSH_SERVICE_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
        '*.push.apple.com',
        '*.notify.windows.com',
    ];

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $subscribing = $this->isMethod('post');

        return [
            'endpoint' => [
                'required',
                'string',
                $subscribing ? 'url:https' : 'url:https,http',
                'max:'.PushSubscription::ENDPOINT_MAX_LENGTH,
                ...($subscribing ? [$this->knownPushService(...)] : []),
            ],
            'keys.p256dh' => [$subscribing ? 'required' : 'nullable', 'string', 'max:255'],
            'keys.auth' => [$subscribing ? 'required' : 'nullable', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ];
    }

    private function knownPushService(string $attribute, mixed $value, Closure $fail): void
    {
        $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

        if (! Str::is(self::PUSH_SERVICE_HOSTS, $host)) {
            $fail('validation.url')->translate();
        }
    }
}
