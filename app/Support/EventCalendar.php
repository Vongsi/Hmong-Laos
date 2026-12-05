<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Throwable;

/**
 * "Add to calendar" for an event (resources/views/events/show.antlers.html): a calendar file (.ics, RFC 5545) that
 * phones and Outlook add to their calendar, and a link that opens Google Calendar with the event filled in. Both in
 * the language of the page they come from, at the event's own times (saved in UTC, as Statamic keeps dates).
 */
final class EventCalendar
{
    /** An event without an end time gets this long in the calendar. */
    const DEFAULT_HOURS = 2;

    /**
     * The event's start and end, in UTC, or null when it has no start date.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public static function times(EntryContract $event): ?array
    {
        $start = self::date($event->value('start_date'));
        if (! $start) {
            return null;
        }

        $end = self::date($event->value('end_date'));
        if (! $end || $end->lte($start)) {
            $end = $start->addHours(self::DEFAULT_HOURS);
        }

        return [$start, $end];
    }

    /** Whether the event hasn't ended yet. */
    public static function upcoming(EntryContract $event, ?DateTimeInterface $now = null): bool
    {
        $times = self::times($event);

        return $times !== null && $times[1]->gt($now ?? now());
    }

    /** The calendar file for the event. */
    public static function ics(EntryContract $event): string
    {
        [$start, $end] = self::times($event);
        $url = (string) $event->absoluteUrl();
        $summary = self::plain($event->value('summary'));
        $venue = self::plain($event->value('venue'));
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        $lines = array_filter([
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Daim Av Hlub//Events//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            // The original's id: the event added from its Hmong, Lao or English page is the same calendar event.
            'UID:'.$event->root()->id().'@'.$host,
            'DTSTAMP:'.self::stamp(now()),
            'DTSTART:'.self::stamp($start),
            'DTEND:'.self::stamp($end),
            'SUMMARY:'.self::text(self::plain($event->value('title'))),
            'DESCRIPTION:'.self::text(trim($summary."\n\n".$url)),
            $venue !== '' ? 'LOCATION:'.self::text($venue) : null,
            'URL:'.$url,
            'END:VEVENT',
            'END:VCALENDAR',
        ]);

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** A link that opens Google Calendar with the event filled in. */
    public static function googleUrl(EntryContract $event): string
    {
        [$start, $end] = self::times($event);
        $summary = Str::limit(self::plain($event->value('summary')), 500);

        return 'https://calendar.google.com/calendar/render?'.http_build_query(array_filter([
            'action' => 'TEMPLATE',
            'text' => self::plain($event->value('title')),
            'dates' => self::stamp($start).'/'.self::stamp($end),
            'details' => trim($summary."\n\n".$event->absoluteUrl()),
            'location' => self::plain($event->value('venue')),
        ], fn ($value) => $value !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    /** A saved date (UTC), or null when there is none or it can't be read. */
    private static function date(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc();
        }
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private static function stamp(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->utc()->format('Ymd\THis\Z');
    }

    private static function plain(mixed $value): string
    {
        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Text as a calendar file writes it: backslashes, semicolons, commas and line breaks escaped. */
    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $value);
    }

    /** Lines longer than 75 bytes go on, after a line break and a space, without splitting a character. */
    private static function fold(string $line): string
    {
        $parts = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }
        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
