<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\FuelPrices;
use App\Support\MarketPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Tests\TestCase;

/**
 * The home page (home.antlers.html) opens in every language, with the next event beside the welcome, "Today in Laos"
 * and, for visitors, why join. The test database starts empty, so the home page is made here as on the site: a page
 * with the home template at the top of each language's page tree, Lao and English copies following it.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Weather, prices and the like are fetched from elsewhere: answer them here, never over the internet.
        Http::preventStrayRequests();
        Http::fake();
        Carbon::setTestNow('2026-12-10 00:00:00');

        $home = Entry::make()->collection('pages')->locale('hm')->slug('home')->data(['title' => 'Daim Av Hlub', 'template' => 'home']);
        $home->save();
        $pages = Collection::findByHandle('pages')->structure();
        foreach (['hm', 'lo', 'en'] as $site) {
            $page = $site === 'hm' ? $home : $home->in($site);
            $this->assertNotNull($page, "The home page has no copy in {$site}.");
            $pages->in($site)->tree([['entry' => $page->id()]])->save();
        }
    }

    /**
     * An event in Hmong, with its Lao and English copies. Statamic remembers the last entry saved under an empty id
     * until the request ends, so a second new entry in the same request would look saved already and get no copies:
     * start afresh before each, as every request on the site does.
     */
    private function event(string $title, string $start): EntryContract
    {
        Blink::flush();
        $event = Entry::make()->collection('events')->locale('hm')->slug((string) str($title)->slug())->published(true)
            ->data(['title' => $title, 'venue' => 'Vientiane', 'start_date' => $start]);
        $event->save();

        return $event;
    }

    /** An Inspire story in Hmong, with its Lao and English copies; featured or not. */
    private function story(string $title, string $date, bool $featured = false): EntryContract
    {
        Blink::flush();
        $story = Entry::make()->collection('interviews')->locale('hm')->slug((string) str($title)->slug())->published(true)
            ->date($date)->data(['title' => $title, 'person_name' => 'Nou Yang', 'featured' => $featured]);
        $story->save();

        return $story;
    }

    private function home(string $url = '/en'): string
    {
        Blink::flush();

        return $this->get($url)->assertOk()->getContent();
    }

    public function test_the_home_page_opens_in_every_language(): void
    {
        foreach (['/' => 'hmn', '/lo' => 'lo', '/en' => 'en'] as $url => $lang) {
            Blink::flush();
            $this->get($url)->assertOk()->assertSee('<html lang="'.$lang, false)->assertSee(__('site.brand'))
                // The loading bar (site.js), on from the start.
                ->assertSee('<div class="page-progress" aria-hidden="true"></div>', false)->assertSee("h.classList.add('is-loading')", false);
        }
    }

    public function test_visitors_see_the_next_event_today_in_laos_and_why_join(): void
    {
        $next = $this->event('Noj Peb Caug', '2026-12-20 01:00');
        $this->event('Community meeting', '2026-12-27 07:00');
        $this->event('Paj ntaub workshop', '2027-01-09 02:00');
        $this->event('Last month', '2026-11-20 07:00');
        $this->story('Older featured story', '2026-11-01', true);
        $this->story('Newest story', '2026-12-08');
        $this->story('Second newest story', '2026-12-01');
        $this->story('Oldest story', '2026-10-01');
        Cache::forever(MarketPrices::CACHE_KEY, []);
        Entry::make()->collection(FuelPrices::COLLECTION)->locale('hm')->date('2026-12-05')->published(true)
            ->data(['regular' => 32200, 'super' => 35950, 'diesel' => 29500])->save();

        $html = $this->home();

        // The welcome: Join first for visitors.
        $this->assertStringContainsString(__('site.home.cta_join'), $html);
        $this->assertStringContainsString(__('site.home.free_to_join'), $html);

        // The next event beside it, with its page and its calendar file; the later ones in the list beside the news.
        $this->assertSame(1, substr_count($html, 'Noj Peb Caug'));
        $this->assertStringContainsString('/calendar/'.$next->in('en')->id().'.ics', $html);
        $this->assertMatchesRegularExpression('#'.preg_quote(__('site.home.next_event')).'.*Noj Peb Caug.*'.preg_quote(__('site.home.event_details')).'.*'
            .preg_quote(__('site.home.today')).'.*'.preg_quote(__('site.home.upcoming')).'.*Community meeting.*Paj ntaub workshop#s', $html);
        $this->assertStringNotContainsString('Last month', $html);
        // No cover photo, so no empty picture box above it.
        $this->assertStringNotContainsString('home-next-photo', $html);

        // Today in Laos, with the fuel prices in Vientiane Capital.
        $this->assertStringContainsString(__('site.prices.fuel').' · 5 Dec', $html);
        $this->assertStringContainsString('<b>32,200 ₭</b>', $html);

        // Inspire: three stories in a row, the featured one first (featured on the Hmong story, shown in English too),
        // then the newest.
        $this->assertSame(3, substr_count($html, 'card home-post home-story'));
        $this->assertMatchesRegularExpression('#Older featured story.*Newest story.*Second newest story#s', $html);
        $this->assertStringNotContainsString('Oldest story', $html);

        // Why join, at the end.
        $this->assertStringContainsString(__('site.home.join_title', ['brand' => __('site.brand')]), $html);
        $this->assertStringContainsString(__('site.home.perk_sell'), $html);
    }

    public function test_everyone_sees_how_many_visit_and_from_where_above_the_app(): void
    {
        // Today in Laos (10 December): 3 visitors; earlier this month, 8 more. Countries where known.
        $rows = [];
        foreach ([['2026-12-10', ['LA', 'LA', null]], ['2026-12-01', ['LA', 'LA', 'LA', 'LA', 'TH', 'TH', 'FR', null]]] as [$day, $countries]) {
            foreach ($countries as $i => $country) {
                $rows[] = ['day' => $day, 'visitor' => hash('sha256', "$day-$i"), 'site' => 'lo', 'source' => null, 'country' => $country];
            }
        }
        // Older than 30 days: not counted.
        $rows[] = ['day' => '2026-11-01', 'visitor' => hash('sha256', 'old'), 'site' => 'lo', 'source' => null, 'country' => 'US'];
        DB::table('visit_visitors')->insert($rows);

        $html = $this->home();

        $this->assertMatchesRegularExpression('#<dt>today</dt><dd>3</dd>.*<dt>in 30 days</dt><dd>11</dd>.*<dt>countries</dt><dd>3</dd>#s', $html);
        // Shares of the visits whose country is known, most first.
        $this->assertMatchesRegularExpression('#<span>Laos</span>\s*<b>67%</b>.*<span>Thailand</span>\s*<b>22%</b>.*<span>France</span>\s*<b>11%</b>#s', $html);
        $this->assertStringNotContainsString('United States', $html);
        $this->assertStringContainsString('IP Geolocation by DB-IP', $html);
        // Two parts of one card: the visitors first, then the app.
        $this->assertMatchesRegularExpression('#class="panel home-card">\s*<section class="home-stats".*data-app-panel#s', $html);

        // In Lao, the countries' Lao names.
        $this->assertMatchesRegularExpression('#<span>ລາວ</span>\s*<b>67%</b>.*<span>ໄທ</span>#s', $this->home('/lo'));
    }

    public function test_members_get_the_news_first_and_no_invitation_to_join(): void
    {
        $member = User::create(['name' => 'Member', 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);

        Blink::flush();
        $html = $this->actingAs($member)->get('/en')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#class="hero-ctas">\s*<a class="btn green" href="[^"]*/feed">#', $html);
        $this->assertStringNotContainsString(__('site.home.free_to_join'), $html);
        $this->assertStringNotContainsString(__('site.home.join_title', ['brand' => __('site.brand')]), $html);
        // No events, news or stories yet: the welcome has the row to itself, and nothing stands in for the news or stories.
        $this->assertStringNotContainsString('home-next', $html);
        $this->assertStringNotContainsString('card home-post', $html);
        $this->assertStringNotContainsString('home-story', $html);
        // Nobody has visited yet: the app card has no visitors part.
        $this->assertStringNotContainsString('home-stats', $html);
        $this->assertStringContainsString('data-app-panel', $html);
    }
}
