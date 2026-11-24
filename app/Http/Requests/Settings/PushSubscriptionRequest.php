<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $subscribing = $this->isMethod('post');

        return [
            'endpoint' => ['required', 'string', 'url:https,http', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH],
            'keys.p256dh' => [$subscribing ? 'required' : 'nullable', 'string', 'max:255'],
            'keys.auth' => [$subscribing ? 'required' : 'nullable', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ];
    }
}
