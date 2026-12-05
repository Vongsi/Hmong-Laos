<?php

namespace App\Livewire;

use App\Shop\Shop;
use App\Support\OriginalEntry;
use App\Support\Saved;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;

/**
 * ☆ Save / ★ Saved on a news post, event, story or product (App\Support\Saved), beside its likes. Saving tells the
 * page (the "entry-saved" event) so the device keeps a copy to read offline (public/js/app.js, public/sw.js).
 */
class SaveButton extends Component
{
    /** The original entry's: one save for all of its language pages. */
    #[Locked]
    public string $entryId;

    /** This language's page, for the copy kept offline. */
    #[Locked]
    public string $url = '';

    #[Locked]
    public string $title = '';

    #[Locked]
    public string $site;

    public function mount(string $entryId): void
    {
        $this->site = Site::current()->handle();
        $this->entryId = OriginalEntry::id($entryId);
        $page = Entry::find($entryId);
        $this->url = (string) $page?->url();
        $this->title = (string) $page?->value('title');
    }

    public function toggle(): void
    {
        if (! Auth::check()) {
            $this->redirect(Shop::url($this->site, 'join'));

            return;
        }

        $saved = Saved::toggle((int) Auth::id(), $this->entryId);
        $this->dispatch('entry-saved', id: $this->entryId, url: $this->url, title: $this->title, saved: $saved, user: (int) Auth::id());
    }

    public function render()
    {
        return view('livewire.save-button', [
            'saved' => Auth::check() && Saved::has((int) Auth::id(), $this->entryId),
        ]);
    }
}
