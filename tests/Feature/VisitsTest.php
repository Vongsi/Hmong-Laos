<?php

namespace Tests\Feature;

use App\Support\Visits;
use App\Widgets\Visits as VisitsWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Visit counts on our own server (App\Support\Visits, App\Http\Middleware\CountVisit) and the dashboard's Visits widget.
 */
class VisitsTest extends TestCase
{
    use RefreshDatabase;

    const PHONE = 'Mozilla/5.0 (Linux; Android 14; SM-A155F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    /** Facebook's own browser, opening a link from the app: a person. */
    const FACEBOOK_APP = 'Mozilla/5.0 (Linux; Android 13; Redmi Note 12) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0.0.40.108;]';

    protected function setUp(): void
    {
        parent::setUp();

        // 23:30 in Laos on 5 December: still the 5th there.
        $this->travelTo('2026-12-05 16:30:00');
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
                    'source' => [1 => 'facebook.com', 2 => 'com.facebook.katana', 3 => null][$n]];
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

        $html = (new VisitsWidget)->html()->render();
        $this->assertStringContainsString('▲ 200% more than the 7 days before', $html);
        $this->assertStringContainsString('Show as a table', $html);
        $this->assertStringContainsString('aria-label="Today: 3 visits, 5 page views"', $html);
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
