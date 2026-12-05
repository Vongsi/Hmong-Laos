<?php

namespace App\Livewire;

use App\Livewire\Concerns\ManagesSubmissions;
use App\Shop\Shop;
use App\Support\PlainText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Asset;
use Statamic\Facades\Entry;

/**
 * The photo album of an event a member posted, from their Share page (App\Livewire\MemberPosts): once the event is
 * published and has started, they add photos from the day (they show on the event page straight away, and the team
 * gets an email to check them) and can remove the ones they added. The team adds and removes any in the control
 * panel (the event's "Photo album"). The event page shows them with the full-screen viewer (events/show.antlers.html).
 */
class EventAlbum extends Component
{
    use ManagesSubmissions, WithFileUploads;

    /** Photos in one album, as the blueprint's max_files. */
    const MAX = 60;

    /** Photos added in one go. */
    const AT_ONCE = 20;

    /** Times a member can add photos in an hour. */
    const PER_HOUR = 10;

    /** assets/event-albums/members/<user id>, beside the team's photos in assets/event-albums. */
    const FOLDER = 'event-albums';

    #[Locked]
    public string $entryId;

    /** The Share page's language, for the link to the event. */
    #[Locked]
    public string $site;

    /** Photos just chosen: added as soon as they arrive. */
    public array $uploads = [];

    public ?int $added = null;

    public function mount(string $entryId, string $site): void
    {
        $this->entryId = $entryId;
        $this->site = $site;
        abort_unless($this->event(), 403);
    }

    /**
     * Whether this member may add photos to this event now: they posted it, it is published (the original, not a
     * language copy) and it has started.
     */
    public static function open(EntryContract $entry, $userId): bool
    {
        $start = $entry->get('start_date');

        return $entry->collectionHandle() === 'events' && ! $entry->hasOrigin() && $entry->published()
            && self::submittedBy($entry, $userId) && $start && Carbon::parse($start, 'UTC')->lte(now());
    }

    /** @return list<string> the album's photos (asset paths), in order */
    public static function photos(EntryContract $entry): array
    {
        return array_values(array_filter((array) $entry->get('album'), fn ($path) => is_string($path) && $path !== ''));
    }

    public function updatedUploads(): void
    {
        $this->added = null;
        try {
            $this->validate([
                'uploads' => ['array', 'max:'.self::AT_ONCE],
                'uploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            ], [
                'uploads.max' => __('site.album.at_once', ['max' => self::AT_ONCE]),
                'uploads.*.image' => __('site.sell.photo_type'),
                'uploads.*.mimes' => __('site.sell.photo_type'),
                'uploads.*.max' => __('site.sell.photo_size'),
            ]);
        } finally {
            // Refused or not, the picker starts empty again.
            $chosen = $this->uploads;
            $this->uploads = [];
        }

        $entry = $this->event();
        abort_unless($entry, 403);
        $photos = self::photos($entry);
        $room = self::MAX - count($photos);
        if ($room <= 0) {
            $this->addError('uploads', __('site.album.full', ['max' => self::MAX]));

            return;
        }
        if (! $this->allowSubmission('album', self::PER_HOUR)) {
            $this->addError('uploads', __('site.contribute.too_many'));

            return;
        }

        $new = self::storePhotos(array_slice($chosen, 0, $room), self::photoFolder(self::FOLDER, Auth::id()));
        if (! $new) {
            $this->addError('uploads', __('site.contribute.photo_failed'));

            return;
        }
        $entry->set('album', [...$photos, ...$new])->save();
        $this->added = count($new);
        if (count($chosen) > $room) {
            $this->addError('uploads', __('site.album.full', ['max' => self::MAX]));
        }

        self::tellTeam($entry, count($new) === 1 ? 'A photo added to the event album' : count($new).' photos added to the event album', [
            'Added by: '.PlainText::line((string) Auth::user()->name),
            ...array_map(fn ($path) => 'Photo: '.(Asset::find('assets::'.$path)?->absoluteUrl() ?? $path), $new),
        ], live: true);
    }

    /** Takes out a photo the member added (the team's photos stay). */
    public function remove(string $path): void
    {
        $entry = $this->event();
        $folder = self::photoFolder(self::FOLDER, Auth::id());
        $photos = $entry ? self::photos($entry) : [];
        abort_unless($entry && in_array($path, $photos, true) && str_starts_with($path, $folder.'/'), 403);

        $entry->set('album', array_values(array_diff($photos, [$path])) ?: null)->save();
        self::deleteOwnPhotos([$path], $folder);
        $this->added = null;
    }

    /** The event, while the member may still add photos to it. */
    private function event(): ?EntryContract
    {
        $entry = Entry::find($this->entryId);

        return $entry && self::open($entry, Auth::id()) ? $entry : null;
    }

    public function render()
    {
        $entry = $this->event();
        $folder = self::photoFolder(self::FOLDER, Auth::id());

        return view('livewire.event-album', [
            'closed' => ! $entry,
            'title' => $entry?->in($this->site)?->value('title') ?? $entry?->value('title'),
            'url' => $entry ? ($entry->in($this->site) ?? $entry)->url() : null,
            'photos' => $entry ? array_map(fn ($path) => [
                'path' => $path,
                'thumb' => Shop::photoUrl($path, 240, 240),
                'mine' => str_starts_with($path, $folder.'/'),
            ], self::photos($entry)) : [],
            'max' => self::MAX,
            'atOnce' => self::AT_ONCE,
        ]);
    }
}
