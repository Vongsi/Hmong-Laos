<?php

use App\Http\Controllers\CallsController;
use App\Http\Controllers\EventCalendarController;
use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\MessagesController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\OldFeedAddressController;
use App\Http\Controllers\OrderReceiptController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;
use Statamic\Facades\Site;

Route::get('manifest/{site}.webmanifest', [PwaController::class, 'manifest'])->where('site', '[a-z]+');

// "Add to calendar" on an event's page: its calendar file, for phones and Outlook (App\Support\EventCalendar).
Route::get('calendar/{event}.ics', EventCalendarController::class)->where('event', '[A-Za-z0-9-]+')
    ->middleware('throttle:60,1')->name('events.calendar');

// A customer's own payment receipt, for the history on their order page (secret link, like the page).
Route::get('order/receipt', OrderReceiptController::class)->middleware('throttle:60,1')->name('order.receipt');

// My account's full lists, one page each and in every language: /account/posts, /lo/account/products,
// /en/account/orders… (resources/views/account-list.antlers.html). My account shows the latest 5 of each.
// /account/notifications is the bell's list (App\Livewire\MyNotifications).
Route::middleware('statamic.web')->group(function () {
    $titles = ['posts' => 'site.contribute.mine', 'products' => 'site.sell.mine', 'orders' => 'site.shop.my_orders', 'payouts' => 'site.payouts.mine', 'saved' => 'site.saved.title', 'notifications' => 'site.bell.title'];
    foreach (Site::all() as $site) {
        $prefix = trim((string) parse_url($site->url(), PHP_URL_PATH), '/');
        foreach ($titles as $list => $title) {
            Route::statamic(ltrim($prefix.'/account/'.$list, '/'), 'account-list', ['list' => $list, 'title' => trans($title, [], $site->lang()), 'locale_path' => 'account/'.$list])
                ->name('account.'.$list.'.'.$site->handle());
        }
        // Members' private messages (/messages, /lo/messages…; App\Livewire\Messages, ?c= opens a conversation).
        Route::statamic(ltrim($prefix.'/messages', '/'), 'messages', ['title' => trans('site.messages.title', [], $site->lang()), 'locale_path' => 'messages'])
            ->name('messages.'.$site->handle());
        // A member's profile, from their card on the Members page (/members/12, /lo/members/12…; App\Livewire\MemberProfile).
        Route::get(ltrim($prefix.'/members/{member}', '/'), MemberProfileController::class)
            ->whereNumber('member')
            ->defaults('site', $site->handle())
            ->name('members.show.'.$site->handle());
        // The news feed's old Hmong address (/xov-xwm, /lo/xov-xwm/{post}…): links shared before it moved to /feed.
        Route::get(ltrim($prefix.'/xov-xwm/{post?}', '/'), OldFeedAddressController::class)
            ->name('feed.old.'.$site->handle());
        // Privacy policy and how to have your data deleted (/privacy, /lo/delete-my-data…): their text is in
        // resources/views/partials/legal/, one file per language, so it is deployed and reviewed like code. Facebook
        // and Google ask for both addresses when the site uses their sign-in.
        foreach (['privacy' => 'privacy', 'delete-my-data' => 'data_deletion'] as $slug => $page) {
            Route::statamic(ltrim($prefix.'/'.$slug, '/'), 'legal', ['title' => trans("site.legal.{$page}", [], $site->lang()), 'body' => "legal/{$page}_".$site->lang(), 'locale_path' => $slug])
                ->name("legal.{$page}.{$site->handle()}");
        }
    }
});

Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::post('push/subscriptions', [PwaController::class, 'subscribe']);
    Route::delete('push/subscriptions', [PwaController::class, 'unsubscribe']);
});

// A notification under the bell, tapped: read, and on to what it's about (App\Support\Bell).
Route::get('notifications/{notice}', NoticeController::class)->whereNumber('notice')
    ->middleware(['auth', 'throttle:120,1'])->name('notifications.open');

// Private messages: a photo or voice message (the conversation's members only) and the unread count for the badge.
Route::middleware(['auth', 'throttle:240,1'])->group(function () {
    Route::get('messages/photo/{message}', [MessagesController::class, 'photo'])->whereNumber('message')->name('messages.photo');
    Route::get('messages/voice/{message}', [MessagesController::class, 'voice'])->whereNumber('message')->name('messages.voice');
    Route::get('messages/unread', [MessagesController::class, 'unread'])->name('messages.unread');
});

// Calls between two members (App\Support\Calls, public/js/calls.js).
Route::middleware(['auth', 'throttle:120,1'])->prefix('messages/calls')->group(function () {
    Route::post('/', [CallsController::class, 'start'])->name('calls.start');
    Route::get('{call}', [CallsController::class, 'show'])->whereNumber('call')->name('calls.show');
    Route::post('{call}/answer', [CallsController::class, 'answer'])->whereNumber('call')->name('calls.answer');
    Route::post('{call}/decline', [CallsController::class, 'decline'])->whereNumber('call')->name('calls.decline');
    Route::post('{call}/end', [CallsController::class, 'end'])->whereNumber('call')->name('calls.end');
});
