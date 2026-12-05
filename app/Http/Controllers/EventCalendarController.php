<?php

namespace App\Http\Controllers;

use App\Support\EventCalendar;
use Illuminate\Support\Str;
use Statamic\Facades\Entry;

/**
 * /calendar/{event}.ics: a live event's calendar file (App\Support\EventCalendar), for "Add to calendar" on its page.
 * {event} is the id of that page's entry, so the calendar gets the page's language.
 */
class EventCalendarController
{
    public function __invoke(string $event)
    {
        $entry = Entry::find($event);
        abort_unless($entry && $entry->collectionHandle() === 'events' && $entry->status() === 'published'
            && EventCalendar::times($entry), 404);

        return response(EventCalendar::ics($entry), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug((string) $entry->slug()) ?: 'event').'.ics"',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
