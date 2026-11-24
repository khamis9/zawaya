<?php

use NotificationChannels\WebPush\PushSubscription;

/*
| Standard Web Push (VAPID), no third-party service. Generate the keys once with
| `php artisan webpush:vapid` and never change them: every device subscribed
| with the old public key would stop receiving notifications.
*/

return [

    'vapid' => [
        // A contact the push services can reach: "mailto:owner@example.com" or an https URL.
        'subject' => env('VAPID_SUBJECT', 'mailto:admin@zawaya.test'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],

    'model' => PushSubscription::class,

    'table_name' => 'push_subscriptions',

    'database_connection' => env('DB_CONNECTION', 'pgsql'),

    'client_options' => [],

    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),

];
