<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Statamic\Facades\Entry;

/**
 * A member's answer to an event: going or interested, and whether they volunteer. Kept for the event's original
 * entry, so its Hmong, Lao and English pages share one list and one count. reminded_at: when the reminder the day
 * before was sent, or skipped (App\Support\EventReminders).
 */
class EventRsvp extends Model
{
    protected $fillable = ['entry_id', 'user_id', 'status', 'volunteer', 'reminded_at'];

    protected $casts = ['volunteer' => 'boolean', 'reminded_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The entry RSVPs are kept for: the event's original, whichever language's page it was answered on. */
    public static function eventId(string $entryId): string
    {
        return Entry::find($entryId)?->root()->id() ?? $entryId;
    }
}
