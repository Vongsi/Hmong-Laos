<?php

namespace App\Tags;

use App\Support\Bell;
use Illuminate\Support\Facades\Auth;
use Statamic\Facades\Blink;
use Statamic\Tags\Tags;

/**
 * {{ bell_badge }}: the signed-in member's unread notifications (App\Support\Bell) as a small red number (hidden at 0),
 * on the bell in the header and in the My account menu. public/js/site.js keeps every [data-bell-count] up to date.
 */
class BellBadge extends Tags
{
    protected static $handle = 'bell_badge';

    public function index(): string
    {
        $userId = Auth::id();
        if (! $userId) {
            return '';
        }
        $count = Blink::once('bell-unread-'.$userId, fn () => Bell::unread((int) $userId));

        return '<b class="msg-badge" data-bell-count aria-hidden="true"'.($count ? '' : ' hidden').'>'.($count > 99 ? '99+' : $count).'</b>';
    }
}
