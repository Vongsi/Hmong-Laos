<?php

namespace App\Support;

use App\Appearance\Background;
use App\Models\SavedEntry;
use App\Shop\Shop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Throwable;

/**
 * Save for later: a ☆ on news posts, events, stories and products (App\Livewire\SaveButton), and the member's list
 * on My account → Saved (App\Livewire\MySaved, all of it at /account/saved). One save for all of an entry's language
 * pages (App\Support\OriginalEntry); the list shows each in the page's language. Only the member sees what they saved.
 * The newest ones are also kept on the member's device for reading without internet (public/sw.js).
 */
final class Saved
{
    const COLLECTIONS = ['posts', 'events', 'interviews', 'products'];

    /** Saves kept per member: saving more forgets the oldest. */
    const MAX = 300;

    /** How many of the newest are kept on the member's device to read offline. */
    const OFFLINE = 50;

    /** Saves or unsaves an entry (any of its language pages) for the member; whether it's saved now. */
    public static function toggle(int $userId, string $entryId): bool
    {
        $id = OriginalEntry::id($entryId);
        $existing = SavedEntry::where('user_id', $userId)->where('entry_id', $id)->first();
        if ($existing) {
            $existing->delete();

            return false;
        }
        SavedEntry::create(['user_id' => $userId, 'entry_id' => $id]);
        $old = SavedEntry::where('user_id', $userId)->orderByDesc('created_at')->orderByDesc('id')->skip(self::MAX)->take(PHP_INT_MAX)->pluck('id');
        if ($old->isNotEmpty()) {
            SavedEntry::whereIn('id', $old)->delete();
        }

        return true;
    }

    public static function has(int $userId, string $entryId): bool
    {
        return SavedEntry::where('user_id', $userId)->where('entry_id', OriginalEntry::id($entryId))->exists();
    }

    /**
     * What the member saved, newest first, in this language where there's a page in it: [original id => entry].
     * Leaves out what is no longer on the site (deleted, hidden, a draft).
     *
     * @return Collection<string, EntryContract>
     */
    public static function entries(int $userId, string $site): Collection
    {
        $ids = SavedEntry::where('user_id', $userId)->orderByDesc('created_at')->orderByDesc('id')->pluck('entry_id');
        if ($ids->isEmpty()) {
            return collect();
        }
        $found = Entry::query()->whereIn('id', $ids->all())->get()->keyBy(fn (EntryContract $e) => $e->id());

        return $ids->mapWithKeys(function (string $id) use ($found, $site) {
            $original = $found->get($id);
            if (! $original || ! in_array($original->collectionHandle(), self::COLLECTIONS, true)) {
                return [];
            }
            $entry = $original->in($site) ?? $original;

            return $entry->status() === 'published' && $entry->url() ? [$id => $entry] : [];
        });
    }

    /** One row of the list (livewire.partials.account-row): the type on the right, an event that has ended says so. */
    public static function row(string $id, EntryContract $entry, string $site): array
    {
        $collection = $entry->collectionHandle();
        [$meta, $badge, $tone] = match ($collection) {
            'events' => [
                self::day($entry->value('start_date')).($entry->value('venue') ? ' · '.$entry->value('venue') : ''),
                EventCalendar::upcoming($entry) ? __('site.saved.types.events') : __('site.saved.ended'),
                EventCalendar::upcoming($entry) ? 'green' : 'grey',
            ],
            'products' => [
                Shop::kip((int) $entry->value('price')),
                self::soldOut($entry) ? __('site.shop.sold_out') : __('site.saved.types.products'),
                self::soldOut($entry) ? 'grey' : 'blue',
            ],
            'interviews' => [(string) $entry->value('person_name'), __('site.saved.types.interviews'), 'amber'],
            default => [$entry->date() ? self::day($entry->date()) : '', __('site.saved.types.posts'), 'blue'],
        };

        return [
            'id' => $id,
            'title' => (string) $entry->value('title'),
            'line' => null,
            'meta' => $meta,
            'badge' => $badge,
            'tone' => $tone,
            'action' => null,
            'note' => null,
            'offline' => true,
            'url' => $entry->url(),
        ];
    }

    /**
     * The newest saves, for the device to keep for reading offline (public/js/app.js, public/sw.js).
     *
     * @return list<array{id: string, url: string, title: string}>
     */
    public static function forOffline(int $userId, string $site): array
    {
        return self::entries($userId, $site)->take(self::OFFLINE)
            ->map(fn (EntryContract $entry, string $id) => ['id' => $id, 'url' => $entry->url(), 'title' => (string) $entry->value('title')])
            ->values()->all();
    }

    /** No stock left (an empty stock means it isn't counted). */
    private static function soldOut(EntryContract $product): bool
    {
        $stock = $product->value('stock');

        return $stock !== null && $stock !== '' && (int) $stock === 0;
    }

    private static function day(mixed $date): string
    {
        try {
            return $date ? Carbon::parse($date)->setTimezone(Background::TIMEZONE)->translatedFormat('j M Y') : '';
        } catch (Throwable) {
            return '';
        }
    }
}
