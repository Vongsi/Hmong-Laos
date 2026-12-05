<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * The member's notifications changed (App\Support\Bell): public/js/live.js puts the new unread count on the bell and
 * redraws their open notifications page. Only the count: the page loads the rest itself.
 */
class BellRang implements ShouldBroadcastNow
{
    public function __construct(public int $userId, public int $unread) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'bell.rang';
    }

    public function broadcastWith(): array
    {
        return ['count' => $this->unread];
    }
}
