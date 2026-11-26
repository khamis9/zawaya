<?php

namespace App\Support;

/**
 * Turns a stored notification (translation key + parameters) into text in the
 * current language. Shared by the bell (NotificationResource) and push.
 */
final class NotificationText
{
    /**
     * @param  array<string, mixed>  $data  The notification's `data` column.
     */
    public static function render(array $data, ?string $locale = null): string
    {
        $key = is_string($data['key'] ?? null) ? $data['key'] : 'notifications.text.unknown';
        $stored = is_array($data['params'] ?? null) ? $data['params'] : [];
        $translate = is_array($data['translate'] ?? null) ? $data['translate'] : [];

        /** @var array<string, string|int> $params */
        $params = [];

        foreach ($stored as $name => $value) {
            if (! is_string($name) || ! (is_string($value) || is_int($value))) {
                continue;
            }

            $translated = is_string($value) && in_array($name, $translate, true) ? __($value, [], $locale) : $value;
            $params[$name] = is_string($translated) || is_int($translated) ? $translated : $value;
        }

        $text = __($key, $params, $locale);

        return is_string($text) ? Bidi::isolateLtrRuns($text) : $key;
    }
}
