<?php

namespace App\Livewire;

use App\Models\Notice;
use App\Support\Bell;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Statamic\Facades\Site;

/**
 * The bell's list (/account/notifications, App\Support\Bell): newest first, the unread ones marked, a page at a time.
 * A tap opens the post or conversation and marks it read (routes/web.php, notifications.open); "Mark all as read"
 * reads the rest. public/js/live.js redraws it when something new comes.
 */
class MyNotifications extends Component
{
    use WithPagination;

    const PER_PAGE = 20;

    #[Locked]
    public string $site = '';

    public function mount(): void
    {
        $this->site = Site::current()->handle();
    }

    public function readAll(): void
    {
        abort_unless(Auth::check(), 403);
        Bell::readAll((int) Auth::id());
    }

    /** Something new or read elsewhere (live.js): just draw the list again. */
    #[On('bell-rang')]
    public function rang(): void {}

    public function render()
    {
        $userId = (int) Auth::id();
        $page = $userId ? Notice::with('actor')->where('user_id', $userId)->orderByDesc('updated_at')->orderByDesc('id')->paginate(self::PER_PAGE) : null;
        $unread = $userId ? Bell::unread($userId) : 0;
        if ($userId) {
            $this->dispatch('bell-count', count: $unread);
        }

        return view('livewire.my-notifications', [
            'signedIn' => $userId > 0,
            'page' => $page,
            'rows' => $page ? Bell::rows($page->getCollection(), $this->site) : [],
            'unread' => $unread,
        ]);
    }
}
