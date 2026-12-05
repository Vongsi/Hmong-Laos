<?php

namespace App\Livewire;

use App\Shop\Shop;
use App\Support\Saved;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Site;

/**
 * "Saved": the posts, events, stories and products the member saved (App\Support\Saved), newest first. On My account
 * the latest few ("overview"); all of them on their own page, a page at a time ("all", /account/saved). Both also
 * hand the device the newest saves to keep for reading offline (public/js/app.js), and mark the ones it has.
 */
class MySaved extends Component
{
    use WithPagination;

    const FIRST = 5;

    const PER_PAGE = 10;

    /** overview (My account) or all (/account/saved) */
    #[Locked]
    public string $mode = 'overview';

    #[Locked]
    public string $site = '';

    public function mount(): void
    {
        $this->site = Site::current()->handle();
    }

    public function render()
    {
        $userId = (int) Auth::id();
        $all = $this->mode === 'all';
        $entries = $userId ? Saved::entries($userId, $this->site) : collect();
        $rows = $entries->map(fn (EntryContract $entry, string $id) => Saved::row($id, $entry, $this->site))->values();

        $page = $all ? new LengthAwarePaginator($rows->forPage($this->getPage(), self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $this->getPage()) : null;

        return view('livewire.my-saved', [
            'signedIn' => $userId > 0,
            'all' => $all,
            'page' => $page,
            'count' => $rows->count(),
            'rows' => $page ? $page->items() : $rows->take(self::FIRST)->all(),
            'allUrl' => Shop::url($this->site, 'account/saved'),
            'offline' => $userId ? ['user' => $userId, 'items' => Saved::forOffline($userId, $this->site)] : null,
        ]);
    }
}
