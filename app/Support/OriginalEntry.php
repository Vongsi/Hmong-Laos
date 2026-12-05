<?php

namespace App\Support;

use Statamic\Facades\Entry;

/**
 * Posts, events, stories and products have a page in each language (a copy of the original entry), but one set of
 * likes, comments and event answers: kept for the original, whichever language's page they were given on
 * (App\Livewire\LikeButton, Comments, EventRsvpBox).
 */
final class OriginalEntry
{
    /** The original entry's id for any of its language copies; the id itself for an original, or one not found. */
    public static function id(string $entryId): string
    {
        return Entry::find($entryId)?->root()->id() ?? $entryId;
    }
}
