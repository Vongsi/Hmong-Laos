<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Support\Bell;
use App\Support\Messaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Statamic\Facades\Site;

/** A tap on one of the bell's notifications (App\Livewire\MyNotifications): marks it read and opens what it's about. */
class NoticeController extends Controller
{
    public function __invoke(Request $request, Notice $notice): RedirectResponse
    {
        abort_unless((int) $notice->user_id === (int) $request->user()->id, 404);
        $site = Site::get((string) $request->query('site')) ? (string) $request->query('site') : Messaging::siteOf($request->user())->handle();

        return redirect(Bell::open($notice, $site));
    }
}
