<?php

namespace App\Listeners;

use App\Models\EventRsvp;
use Statamic\Events\EntrySaving;

/**
 * An event whose start date changes (postponed, or a typo fixed) is reminded again to members going to it
 * (App\Support\EventReminders): the reminder they had was for the old date. Its date is kept on the original entry.
 */
class RemindAgainWhenEventMoves
{
    public function handle(EntrySaving $event): void
    {
        $entry = $event->entry;
        if ($entry->collectionHandle() !== 'events' || $entry->hasOrigin() || ! $entry->id()
            || ! $entry->getOriginal('start_date') || ! $entry->isDirty('start_date')) {
            return;
        }

        EventRsvp::where('entry_id', $entry->id())->whereNotNull('reminded_at')->update(['reminded_at' => null]);
    }
}
