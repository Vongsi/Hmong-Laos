<?php

namespace App\Tags;

use App\Support\EventCalendar as Calendar;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Statamic\Tags\Tags;

/**
 * {{ event_calendar }}…{{ /event_calendar }} on an event's page: "Add to calendar" (App\Support\EventCalendar).
 * calendar_upcoming: the event hasn't ended; calendar_google: Google Calendar with the event filled in;
 * calendar_file: the calendar file for phones and Outlook. Prefixed so they can't be mistaken for the event's fields.
 * Elsewhere, such as the next event on the home page, name the event: {{ event_calendar :event="id" }}.
 */
class EventCalendar extends Tags
{
    const NONE = ['calendar_upcoming' => false, 'calendar_google' => '', 'calendar_file' => ''];

    public function index()
    {
        $id = $this->params->get('event') ?? $this->context->value('page.id') ?? $this->context->value('id');
        $event = Entry::find((string) $id);
        if (! $event instanceof EntryContract || $event->collectionHandle() !== 'events' || ! Calendar::upcoming($event)) {
            return self::NONE;
        }

        return [
            'calendar_upcoming' => true,
            'calendar_google' => e(Calendar::googleUrl($event)),
            'calendar_file' => e(route('events.calendar', $event->id())),
        ];
    }
}
