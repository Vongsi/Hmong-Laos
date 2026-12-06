<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Someone voted in the poll on a post (App\Support\Polls). Open pages showing it redraw its results (public/js/live.js):
 * a public channel, as the results are shown to everyone.
 */
class PollUpdated implements ShouldBroadcastNow
{
    public function __construct(public string $entryId) {}

    public function broadcastOn(): Channel
    {
        return new Channel('polls.'.$this->entryId);
    }

    public function broadcastAs(): string
    {
        return 'poll.updated';
    }

    public function broadcastWith(): array
    {
        return ['entry' => $this->entryId];
    }
}
