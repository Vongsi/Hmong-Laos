<?php

namespace App\Support;

use App\Appearance\Background;
use App\Models\EventRsvp;
use App\Models\User;
use App\Notifications\EventReminderPushed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Throwable;

/**
 * A phone notification about a day before an event, to members who said they're going and have notifications turned
 * on, in their own language (`php artisan events:remind`, every ten minutes; routes/console.php). Each member is
 * reminded once per event (event_rsvps.reminded_at); App\Listeners\RemindAgainWhenEventMoves clears that when the
 * event's date changes, so a postponed event is reminded again. Nobody is reminded of an event they said they're going
 * to less than a day before it starts: they've only just decided.
 */
final class EventReminders
{
    const HOURS_BEFORE = 24;

    /** Sends the reminders that are due; returns how many members got one, or null when web push isn't set up. */
    public static function send(): ?int
    {
        if (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')) {
            return null;
        }

        $now = CarbonImmutable::now();
        $sent = 0;

        $eventIds = EventRsvp::where('status', 'going')->whereNull('reminded_at')->distinct()->pluck('entry_id');
        foreach ($eventIds as $eventId) {
            $rsvps = EventRsvp::where('entry_id', $eventId)->where('status', 'going')->whereNull('reminded_at');
            $event = Entry::find($eventId);
            $times = $event ? EventCalendar::times($event) : null;

            // A deleted event can't be reminded; one with no date yet may get one later.
            if (! $event) {
                $rsvps->update(['reminded_at' => $now]);

                continue;
            }
            if (! $times) {
                continue;
            }

            [$start] = $times;
            $due = $start->subHours(self::HOURS_BEFORE);
            if ($now->gte($start)) {
                // Started already: too late for a reminder.
                $rsvps->update(['reminded_at' => $now]);

                continue;
            }
            if ($now->lt($due) || $event->status() !== 'published') {
                continue;
            }

            $answers = $rsvps->get(['id', 'user_id', 'created_at']);
            // Recorded before sending: a phone getting the same reminder twice is worse than a missed one.
            EventRsvp::whereKey($answers->modelKeys())->update(['reminded_at' => $now]);

            $userIds = $answers->filter(fn (EventRsvp $rsvp) => $rsvp->created_at?->lte($due))->pluck('user_id');
            if ($userIds->isNotEmpty()) {
                $sent += self::remind($event, $start, $userIds);
            }
        }

        return $sent;
    }

    /** Notifies the members (those with notifications turned on) in their language: that page's title, time and place. */
    private static function remind(EntryContract $event, CarbonImmutable $start, Collection $userIds): int
    {
        $default = Site::default()->handle();
        $ttl = (int) max(300, CarbonImmutable::now()->diffInSeconds($start));
        $sent = 0;

        User::query()->whereIn('id', $userIds)->whereHas('pushSubscriptions')->get()
            // Members who haven't chosen a language get the Hmong page, as with new posts.
            ->groupBy(fn (User $user) => $user->preferred_lang && Site::get($user->preferred_lang) ? $user->preferred_lang : $default)
            ->each(function (Collection $users, string $site) use ($event, $start, $ttl, &$sent) {
                $copy = $event->in($site);
                $page = $copy && $copy->status() === 'published' ? $copy : $event;
                $lang = Site::get($site)->lang();
                $time = $start->setTimezone(Background::TIMEZONE)->locale($lang)->translatedFormat('D j M, H:i');
                $venue = trim(strip_tags((string) $page->value('venue')));

                try {
                    Notification::sendNow($users, new EventReminderPushed(
                        $event->id(),
                        __('site.events.reminder_title', ['title' => (string) $page->value('title')], $lang),
                        __('site.time.laos_at', ['time' => $time], $lang).($venue !== '' ? ' · '.$venue : ''),
                        $page->absoluteUrl(),
                        $ttl,
                    ));
                    $sent += $users->count();
                } catch (Throwable $e) {
                    Log::error('Sending event reminders for entry '.$event->id().' failed: '.$e->getMessage());
                }
            });

        return $sent;
    }
}
