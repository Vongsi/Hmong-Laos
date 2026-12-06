<?php

use App\Jobs\PostEntryToFacebook;
use App\Jobs\SendEntryPushNotification;
use App\Shop\OnePay;
use App\Shop\Shop;
use App\Support\Bell;
use App\Support\Calls;
use App\Support\EventReminders;
use App\Support\IpCountry;
use App\Support\LaoStateFuel;
use App\Support\MarketPrices;
use App\Support\Visits;
use App\Support\Weather;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Statamic\Facades\Entry;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Posts entries ticked for Facebook that weren't live when saved (scheduled dates) or whose post failed.
Artisan::command('facebook:post-pending', function () {
    Entry::query()
        ->whereIn('collection', PostEntryToFacebook::COLLECTIONS)
        ->where('facebook_share', true)
        ->get()
        ->filter(fn ($entry) => PostEntryToFacebook::shouldPost($entry))
        ->each(fn ($entry) => PostEntryToFacebook::dispatch($entry->id()));
})->purpose('Post entries marked "Also post to our Facebook Page" that are now live');

Schedule::command('facebook:post-pending')->everyTenMinutes()->withoutOverlapping();

// Sends phone notifications for ticked entries that weren't live when saved (scheduled dates).
Artisan::command('push:send-pending', function () {
    Entry::query()
        ->whereIn('collection', SendEntryPushNotification::COLLECTIONS)
        ->where('push_notify', true)
        ->get()
        ->filter(fn ($entry) => SendEntryPushNotification::shouldSend($entry))
        ->each(fn ($entry) => SendEntryPushNotification::dispatch($entry->id()));
})->purpose('Send phone notifications for entries marked "Send a phone notification" that are now live');

Schedule::command('push:send-pending')->everyTenMinutes()->withoutOverlapping();

// About a day before an event, a phone notification to members who said they're going (App\Support\EventReminders).
Artisan::command('events:remind', function () {
    $sent = EventReminders::send();

    $sent === null
        ? $this->warn('Web push keys are not set; no event reminders sent.')
        : $this->info("Reminded {$sent} member(s) of an event.");
})->purpose('Send phone reminders about a day before events to members going to them');

Schedule::command('events:remind')->everyTenMinutes()->withoutOverlapping();

// World prices of gold, silver and crude oil for the home page (App\Support\MarketPrices). Their sources update daily
// (gold, silver) and weekly (oil).
Artisan::command('market-prices:update', function () {
    ['metals' => $metals, 'oil' => $oil] = MarketPrices::refresh();

    $metals
        ? $this->info("Gold and silver of {$metals['date']}: ".Shop::kip($metals['gold']['baht']).' and '.Shop::kip($metals['silver']['baht']).' per baht ('.MarketPrices::BAHT_GRAMS.' g).')
        : $this->error('Could not get gold and silver; the last prices stay up.');
    $oil
        ? $this->info("Crude oil of {$oil['date']}: Brent {$oil['brent']['barrel_usd']}, WTI {$oil['wti']['barrel_usd']} per barrel.")
        : $this->error('Could not get crude oil; the last prices stay up.');

    return $metals && $oil ? 0 : 1;
})->purpose('Fetch the world prices of gold, silver and crude oil for the home page');

Schedule::command('market-prices:update')->everySixHours()->withoutOverlapping();

// Fuel prices for Vientiane Capital from Lao State Fuel (App\Support\LaoStateFuel): new ones are added to Fuel prices,
// live unless a price looks wrong (then a draft for the team to check).
Artisan::command('fuel-prices:check', function () {
    try {
        $this->info(LaoStateFuel::check());
    } catch (Throwable $e) {
        $this->error("Could not get the fuel prices from Lao State Fuel: {$e->getMessage()}");

        return 1;
    }

    return 0;
})->purpose("Add Lao State Fuel's new prices for Vientiane Capital to Fuel prices");

Schedule::command('fuel-prices:check')->hourlyAt(17)->withoutOverlapping();

// The weather and air quality across Laos for the home page (App\Support\Weather): Open-Meteo updates them every
// quarter of an hour; two requests every half hour stay far within its free use.
Artisan::command('weather:update', function () {
    ['weather' => $weather, 'air' => $air] = Weather::refresh();
    $kept = 'the last readings stay up for up to '.Weather::MAX_AGE_HOURS.' hours.';

    $weather
        ? $this->info('Weather of '.count($weather['places'])." towns at {$weather['time']} Lao time (Vientiane {$weather['places']['vientiane-capital']['temp']}°C).")
        : $this->error("Could not get the weather; {$kept}");
    $air
        ? $this->info('Air quality of '.count($air['places'])." towns at {$air['time']} Lao time (Vientiane AQI ".($air['places']['vientiane-capital']['aqi'] ?? '–').').')
        : $this->error("Could not get the air quality; {$kept}");

    return $weather && $air ? 0 : 1;
})->purpose('Fetch the weather and air quality across Laos for the home page');

Schedule::command('weather:update')->everyThirtyMinutes()->withoutOverlapping();

// The bell's notifications (App\Support\Bell): read ones are forgotten after 60 days, any after 180.
Schedule::call(fn () => Bell::prune())->dailyAt('03:20')->name('bell:prune')->withoutOverlapping();

// Calls nobody answered, or left open when a browser closed (App\Support\Calls).
Schedule::call(fn () => Calls::expireStale())->everyMinute()->name('calls:expire')->withoutOverlapping();

// BCEL One: picks up payments within a minute even when `onepay:listen` isn't running (or missed one).
Schedule::command('onepay:listen --once')->everyMinute()->withoutOverlapping()->when(fn () => OnePay::configured());

// Visit counts (App\Support\Visits): forget those older than Visits::KEEP_DAYS days.
Artisan::command('visits:prune', function () {
    $this->info('Visit count rows removed: '.Visits::prune());
})->purpose('Forget visit counts older than about 13 months');

Schedule::command('visits:prune')->dailyAt('03:10')->withoutOverlapping();

// The country list for the visit counts (App\Support\IpCountry): DB-IP's free list, new on the 1st of each month. Daily,
// so a new month's list (or a new server's first) comes within a day; otherwise it checks the date and stops.
Artisan::command('visits:countries {--force : Download the list again even when it is up to date}', function () {
    try {
        $this->info(IpCountry::update((bool) $this->option('force')));
    } catch (Throwable $e) {
        $this->error("Could not get DB-IP's country list: {$e->getMessage()}");

        return 1;
    }

    return 0;
})->purpose("Download DB-IP's free country list for the visit counts, once a month");

Schedule::command('visits:countries')->dailyAt('09:40')->withoutOverlapping();
