<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/** The reminder about a day before an event (App\Support\EventReminders): like a new post's, until the event starts. */
class EventReminderPushed extends NewEntryPushed
{
    public function __construct(string $entryId, string $title, string $body, string $url, public int $ttl = 86400)
    {
        parent::__construct($entryId, $title, $body, $url);
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return parent::toWebPush($notifiable, $notification)
            ->tag('event-reminder-'.$this->entryId)
            // A phone that's offline gets it until the event starts, not after.
            ->options(['TTL' => $this->ttl, 'urgency' => 'normal']);
    }
}
