<?php

namespace App\Notifications;

use App\Enums\Locale;
use App\Enums\NotificationType;
use App\Models\User;
use App\Support\NotificationText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Every notification Zawaya sends: a bell entry (database) and, when the user
 * enabled it on a device and didn't mute the type, a Web Push.
 *
 * Nothing rendered is stored: `toArray()` keeps the translation key and its
 * parameters, so the bell shows each entry in the reader's current language.
 * Queued, and only after the surrounding transaction commits. Built by
 * `App\Support\Notifier`, which picks the recipients.
 */
final class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string|int>  $params  Values for the text's placeholders. Never money.
     * @param  string|null  $url  Relative link to the record ("/preforms/16").
     * @param  string|null  $key  A variant of the type's text (e.g. several orders at once).
     * @param  list<string>  $translate  Parameters whose value is itself a translation key.
     */
    public function __construct(
        public readonly NotificationType $type,
        public readonly array $params = [],
        public readonly ?string $url = null,
        public readonly ?string $key = null,
        public readonly array $translate = [],
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable->wantsPush($this->type) && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function databaseType(User $notifiable): string
    {
        return $this->type->value;
    }

    /**
     * @return array{key: string, params: array<string, string|int>, translate: list<string>, url: string|null}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'key' => $this->key ?? $this->type->textKey(),
            'params' => $this->params,
            'translate' => $this->translate,
            'url' => $this->url,
        ];
    }

    /**
     * Rendered in the recipient's language: queued notifications run in the
     * notifiable's preferred locale.
     */
    public function toWebPush(User $notifiable): WebPushMessage
    {
        $locale = Locale::tryFrom(App::getLocale()) ?? Locale::default();

        $message = (new WebPushMessage)
            ->title(__('app.brand'))
            ->body(NotificationText::render($this->toArray($notifiable)))
            ->icon('/brand/icon-192.png')
            ->badge('/brand/badge-96.png')
            ->lang($locale->value)
            ->dir($locale->direction())
            ->data(['url' => $this->url ?? '/notifications']);

        // Daily reminders and the plan replace yesterday's instead of piling up.
        if (in_array($this->type, [NotificationType::DeliveriesTomorrow, NotificationType::DeliveriesOverdue, NotificationType::WeeklyPlanReady], true)) {
            $message->tag($this->type->value)->renotify();
        }

        return $message;
    }
}
