<?php

namespace Tests\Feature;

use App\Support\IpCountry;
use App\Support\Visits;
use App\Widgets\Visits as VisitsWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Visit counts on our own server (App\Support\Visits, App\Http\Middleware\CountVisit), visitors' countries
 * (App\Support\IpCountry) and the dashboard's Visits widget.
 */
class VisitsTest extends TestCase
{
    use RefreshDatabase;

    const PHONE = 'Mozilla/5.0 (Linux; Android 14; SM-A155F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    /** Facebook's own browser, opening a link from the app: a person. */
    const FACEBOOK_APP = 'Mozilla/5.0 (Linux; Android 13; Redmi Note 12) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0.0.40.108;]';

    /** DB-IP's free country lists, by month (…2026-12.mmdb.gz). */
    const LIST_URL = 'https://download.db-ip.com/free/dbip-country-lite-';

    protected function setUp(): void
    {
        parent::setUp();

        // 23:30 in Laos on 5 December: still the 5th there.
        $this->travelTo('2026-12-05 16:30:00');
        // The country list goes in a disk of its own for each test, and is never fetched from DB-IP for real.
        IpCountry::forget();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        IpCountry::forget();
        parent::tearDown();
    }

    /**
     * A tiny country list in DB-IP's format (a MaxMind DB): addresses 0.0.0.0 to 127.255.255.255 are in $low, the rest
     * in $high. One node in the tree, where the address's first bit picks a side and each side points to its country.
     */
    private static function countryList(string $low, string $high, ?int $built = null): string
    {
        $str = fn (string $s) => chr(0x40 | strlen($s)).$s;
        $map = fn (array $pairs) => chr(0xE0 | count($pairs)).implode('', array_map(fn ($key, $value) => $str($key).$value, array_keys($pairs), $pairs));
        $uint16 = fn (int $n) => chr(0xA0 | 2).pack('n', $n);
        $uint32 = fn (int $n) => chr(0xC0 | 4).pack('N', $n);
        $uint64 = fn (int $n) => chr(4).chr(9 - 7).pack('N', $n);
        $array = fn (array $items) => chr(count($items)).chr(11 - 7).implode('', $items);
        $country = fn (string $code) => $map(['country' => $map(['iso_code' => $str($code)])]);

        [$low, $high] = [$country($low), $country($high)];
        $record = fn (int $offset) => substr(pack('N', 1 + 16 + $offset), 1);
        $metadata = $map([
            'binary_format_major_version' => $uint16(2), 'binary_format_minor_version' => $uint16(0),
            'build_epoch' => $uint64($built ?? now()->getTimestamp()), 'database_type' => $str('DBIP-Country-Lite'),
            'description' => $map(['en' => $str('Test list')]), 'ip_version' => $uint16(4),
            'languages' => $array([$str('en')]), 'node_count' => $uint32(1), 'record_size' => $uint16(24),
        ]);

        return $record(0).$record(strlen($low)).str_repeat("\0", 16).$low.$high."\xAB\xCD\xEFMaxMind.com".$metadata;
    }

    private function open(string $path, array $headers = [], string $agent = self::PHONE, string $ip = '203.0.113.7')
    {
        // Each request with only its own headers (they would carry over to the next one).
        return $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeaders(['User-Agent' => $agent, 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'document', ...$headers])
            ->get($path);
    }

    private function views(): array
    {
        return DB::table('visit_pages')->orderBy('path')->get()->map(fn ($row) => [$row->day, $row->path, (int) $row->views])->all();
    }

    public function test_pages_people_open_are_counted_and_each_visitor_once_a_day(): void
    {
        $this->open('/lo/privacy', ['Referer' => 'https://l.facebook.com/l.php?u=x'])->assertOk();
        $this->open('/lo/privacy')->assertOk();
        // Passed on by the service worker (public/sw.js), as Chrome does.
        $this->open('/en/privacy/', ['Sec-Fetch-Dest' => 'empty'])->assertOk();
        // Someone else on the same network (another phone).
        $this->open('/privacy', agent: self::FACEBOOK_APP)->assertOk();

        $this->assertSame([['2026-12-05', '/en/privacy', 1], ['2026-12-05', '/lo/privacy', 2], ['2026-12-05', '/privacy', 1]], $this->views());
        $visitors = DB::table('visit_visitors')->orderBy('site')->get();
        $this->assertCount(2, $visitors);
        // The first page of the day says the language and where they came from.
        $this->assertSame([['hm', null], ['lo', 'facebook.com']], $visitors->map(fn ($v) => [$v->site, $v->source])->all());
        // Only a code: no network address or browser kept.
        $this->assertSame(64, strlen($visitors[0]->visitor));
        $this->assertStringNotContainsString('203.0.113.7', json_encode(DB::table('visit_visitors')->get()));
    }

    public function test_programs_previews_prefetches_and_the_service_worker_are_not_counted(): void
    {
        $this->open('/lo/privacy', agent: 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $this->open('/lo/privacy', agent: 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)');
        $this->open('/lo/privacy', agent: 'WhatsApp/2.24.1.6 A');
        $this->open('/lo/privacy', agent: '');
        // The service worker keeping a saved page (public/sw.js), a page in a frame, and one the browser fetched ahead.
        $this->open('/lo/privacy', ['Sec-Fetch-Mode' => 'cors', 'Sec-Fetch-Dest' => 'empty']);
        $this->open('/lo/privacy', ['Sec-Fetch-Dest' => 'iframe']);
        $this->open('/lo/privacy', ['Sec-Purpose' => 'prefetch;prerender']);
        // Not a page of the site, or not one that was shown.
        $this->open('/lo/no-such-page')->assertNotFound();
        $this->open('/cp/auth/login');

        $this->assertSame([], $this->views());
        $this->assertSame(0, DB::table('visit_visitors')->count());
    }

    public function test_a_visitors_code_changes_every_day(): void
    {
        $this->open('/lo/privacy');
        // 00:30 in Laos the next day.
        $this->travelTo('2026-12-05 17:30:00');
        $this->open('/lo/privacy');

        $codes = DB::table('visit_visitors')->orderBy('day')->get();
        $this->assertSame(['2026-12-05', '2026-12-06'], $codes->pluck('day')->all());
        $this->assertNotSame($codes[0]->visitor, $codes[1]->visitor);
    }

    public function test_each_visitor_gets_the_country_of_their_network_address_but_not_the_address(): void
    {
        Storage::disk('local')->put(IpCountry::FILE, self::countryList('LA', 'TH'));

        $this->open('/lo/privacy', ip: '1.2.3.4')->assertOk();
        $this->open('/lo/privacy', ip: '203.0.113.7')->assertOk();
        // A local or private address (as on the local test site) has none.
        $this->open('/lo/privacy', ip: '192.168.1.3')->assertOk();

        $this->assertEqualsCanonicalizing(['LA', 'TH', null], DB::table('visit_visitors')->pluck('country')->all());
        $this->assertStringNotContainsString('1.2.3.4', json_encode(DB::table('visit_visitors')->get()));
        $this->assertSame('Laos', Visits::countryName('LA'));
    }

    public function test_without_the_country_list_visits_are_still_counted(): void
    {
        $this->open('/lo/privacy')->assertOk();

        $this->assertSame([null], DB::table('visit_visitors')->pluck('country')->all());
        $html = (new VisitsWidget)->html()->render();
        $this->assertStringContainsString('Countries, last 7 days', $html);
        $this->assertStringContainsString('Not known', $html);
        $this->assertStringContainsString('php artisan visits:countries', $html);
    }

    public function test_the_country_list_is_downloaded_once_a_month(): void
    {
        Http::fake([self::LIST_URL.'2026-12.mmdb.gz' => Http::response(gzencode(self::countryList('LA', 'TH')))]);

        $this->artisan('visits:countries')->expectsOutput('Downloaded the country list of 2026-12.')->assertSuccessful();
        $this->assertSame('LA', IpCountry::of('1.2.3.4'));
        $this->assertSame('TH', IpCountry::of('203.0.113.7'));
        $this->assertFalse(Storage::disk('local')->exists(IpCountry::FILE.'.new'));

        // This month's is here: no second download.
        $this->artisan('visits:countries')->expectsOutput('The country list of 2026-12 is up to date.')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_until_this_months_list_is_out_last_months_will_do(): void
    {
        Http::fake([
            self::LIST_URL.'2026-12.mmdb.gz' => Http::response('Not found', 404),
            self::LIST_URL.'2026-11.mmdb.gz' => Http::response(gzencode(self::countryList('LA', 'TH', strtotime('2026-11-01 07:00 UTC')))),
        ]);

        $this->artisan('visits:countries')->expectsOutput('Downloaded the country list of 2026-11.')->assertSuccessful();
        // The next day: still no list for December, and November's stays.
        $this->artisan('visits:countries')->expectsOutput('DB-IP has no list for 2026-12 yet; the one of 2026-11 stays.')->assertSuccessful();
        $this->assertSame('TH', IpCountry::of('203.0.113.7'));
    }

    public function test_a_download_that_is_not_a_country_list_is_not_used(): void
    {
        Http::fake([self::LIST_URL.'2026-12.mmdb.gz' => Http::response(gzencode('<html>Please sign in</html>'))]);

        $this->artisan('visits:countries')->assertFailed();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull(IpCountry::of('203.0.113.7'));
    }

    public function test_invite_links_and_campaigns_name_their_source(): void
    {
        $this->open('/lo/privacy?ref=ABC123');
        $this->open('/en/privacy?utm_source=Newsletter', agent: self::FACEBOOK_APP);

        $this->assertEqualsCanonicalizing(['invite', 'newsletter'], DB::table('visit_visitors')->pluck('source')->all());
    }

    public function test_the_summary_adds_up_days_periods_sources_and_languages(): void
    {
        $rows = [];
        // 3 visits a day for the last 7 days, 1 a day in the 7 before; Facebook (its site and its app) and others.
        foreach (range(0, 13) as $ago) {
            $day = now()->setTimezone('Asia/Vientiane')->subDays($ago)->toDateString();
            foreach (range(1, $ago < 7 ? 3 : 1) as $n) {
                $rows[] = ['day' => $day, 'visitor' => hash('sha256', "$day-$n"), 'site' => $n === 3 ? 'en' : 'lo',
                    'source' => [1 => 'facebook.com', 2 => 'com.facebook.katana', 3 => null][$n], 'country' => $n === 3 ? 'TH' : 'LA'];
            }
            DB::table('visit_pages')->insert(['day' => $day, 'path' => '/lo/privacy', 'views' => 5]);
        }
        DB::table('visit_visitors')->insert($rows);

        $summary = Visits::summary();

        $this->assertSame(['visits' => 3, 'views' => 5], array_intersect_key($summary['today'], ['visits' => 1, 'views' => 1]));
        $this->assertSame(['visits' => 21, 'views' => 35], $summary['week']);
        $this->assertSame(['visits' => 7, 'views' => 35], $summary['week_before']);
        $this->assertCount(30, $summary['days']);
        $this->assertSame([['name' => 'Facebook', 'count' => 14, 'share' => 67], ['name' => 'Typed in, bookmarks and apps', 'count' => 7, 'share' => 33]], $summary['sources']);
        $this->assertSame([['name' => 'ລາວ', 'count' => 14, 'share' => 67], ['name' => 'English', 'count' => 7, 'share' => 33]], $summary['languages']);
        $this->assertSame([['path' => '/lo/privacy', 'title' => '/lo/privacy', 'views' => 35]], $summary['pages']);
        $this->assertSame([['name' => 'Laos', 'count' => 14, 'share' => 67], ['name' => 'Thailand', 'count' => 7, 'share' => 33]], $summary['countries']);

        $html = (new VisitsWidget)->html()->render();
        $this->assertStringContainsString('▲ 200% more than the 7 days before', $html);
        $this->assertStringContainsString('Show as a table', $html);
        $this->assertStringContainsString('aria-label="Today: 3 visits, 5 page views"', $html);

        // With the country list here, the widget credits it.
        Storage::disk('local')->put(IpCountry::FILE, self::countryList('LA', 'TH'));
        $this->assertStringContainsString('IP Geolocation by DB-IP</a>, 2026-12.', (new VisitsWidget)->html()->render());
    }

    public function test_the_widget_waits_for_the_first_visit(): void
    {
        $html = (new VisitsWidget)->html()->render();

        $this->assertStringContainsString('Nothing counted yet', $html);
        $this->assertStringContainsString('No page views yet.', $html);
    }

    public function test_counts_older_than_about_13_months_are_forgotten(): void
    {
        DB::table('visit_pages')->insert([['day' => '2025-10-01', 'path' => '/', 'views' => 3], ['day' => '2026-12-01', 'path' => '/', 'views' => 2]]);
        DB::table('visit_visitors')->insert(['day' => '2025-10-01', 'visitor' => str_repeat('a', 64), 'site' => 'hm', 'source' => null]);

        $this->artisan('visits:prune')->assertSuccessful();

        $this->assertSame([['2026-12-01', '/', 2]], $this->views());
        $this->assertSame(0, DB::table('visit_visitors')->count());
    }
}
