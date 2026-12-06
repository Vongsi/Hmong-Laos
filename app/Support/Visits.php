<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Locale;
use Statamic\Facades\Data;
use Statamic\Facades\Site;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Visit counts for the team (the "Visits" widget on the control panel's dashboard, App\Widgets\Visits), counted on our
 * own server instead of Google Analytics (App\Http\Middleware\CountVisit):
 *
 * - every page someone opens adds a view to that page's count for the day (visit_pages);
 * - each visitor is counted once a day (visit_visitors), with the language of their first page, where they came from,
 *   and their country (App\Support\IpCountry, looked up on our own server). They are known only by a code made from
 *   their network address and browser with a secret that changes every day and is forgotten after two, so the code
 *   can't be traced back to them, or matched across days. No cookies, and no address is kept. A visit is therefore one
 *   person on one day.
 *
 * Search engines, link previews (Facebook, WhatsApp…), the service worker keeping saved pages, and prefetches aren't
 * counted. Counts are kept for KEEP_DAYS days.
 */
final class Visits
{
    const KEEP_DAYS = 400;

    /** Programs, not people: search engines, link previews, monitors and scripts (they mostly say so). */
    const NOT_PEOPLE = '~bot(?:/|;|\)|$)|spider|crawl|slurp|facebookexternalhit|facebookcatalog|whatsapp|telegram|discord|preview|headless|lighthouse|pingdom|uptime|monitor|curl/|wget|python|java/|okhttp|go-http|libwww|httpclient|axios|node-fetch|\+https?://~i';

    /** Not pages of the site: the control panel, Statamic's and Livewire's own addresses, sign-in callbacks. */
    const NOT_PAGES = '~^/(?:cp|!|livewire|oauth|push|broadcasting|up)(?:[/.-]|$)~';

    /** Today, in Laos. */
    public static function today(): string
    {
        return now()->setTimezone(config('statamic.system.display_timezone') ?: 'UTC')->toDateString();
    }

    /** A page a person opened, that the site showed. */
    public static function shouldCount(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || preg_match(self::NOT_PAGES, $request->getPathInfo())) {
            return false;
        }

        // Opened in the browser window, straight or passed on by the service worker (public/sw.js), which sends pages
        // on as "navigate" (with an "empty" destination): not the worker's own fetches of saved pages ("cors"), nor a
        // page in a frame. Older browsers send neither header.
        $mode = $request->headers->get('Sec-Fetch-Mode');
        $dest = $request->headers->get('Sec-Fetch-Dest');
        if (($mode !== null && $mode !== 'navigate') || ($dest !== null && ! in_array($dest, ['document', 'empty'], true))) {
            return false;
        }
        if (preg_match('/prefetch|prerender/i', $request->headers->get('Sec-Purpose', '').' '.$request->headers->get('Purpose', ''))) {
            return false;
        }

        $agent = (string) $request->userAgent();

        return $agent !== '' && ! preg_match(self::NOT_PEOPLE, $agent);
    }

    public static function record(Request $request): void
    {
        $day = self::today();

        DB::table('visit_pages')->upsert(
            [['day' => $day, 'path' => self::path($request), 'views' => 1]],
            ['day', 'path'],
            ['views' => DB::raw('views + 1')],
        );

        // Their first page today says where they came from; their country is looked up then only.
        $visitor = self::visitor($request, $day);
        $first = DB::table('visit_visitors')->insertOrIgnore([
            'day' => $day,
            'visitor' => $visitor,
            'site' => (Site::findByUrl($request->url()) ?? Site::default())->handle(),
            'source' => self::source($request),
        ]);
        if ($first && ($country = IpCountry::of($request->ip()))) {
            DB::table('visit_visitors')->where('day', $day)->where('visitor', $visitor)->update(['country' => $country]);
        }
    }

    /**
     * Where the visitor came from: another website or app (its address, without www.), "invite" for a member's invite
     * link (?ref=), a campaign's utm_source, or null when typed in, from a bookmark, or from an app that doesn't say.
     */
    public static function source(Request $request): ?string
    {
        $campaign = $request->query('utm_source');
        if (is_string($campaign) && trim($campaign) !== '') {
            return mb_substr(Str::lower(trim($campaign)), 0, 100);
        }
        if ($request->query('ref')) {
            return 'invite';
        }

        $host = Str::lower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        if ($host === '' || $host === Str::lower($request->getHost())) {
            return null;
        }

        return mb_substr(preg_replace('/^(?:www|m|l|lm|mobile|mbasic)\./', '', $host), 0, 100);
    }

    /** Facebook, Google… for a source, as the team knows them. */
    public static function sourceName(?string $source): string
    {
        $names = [
            'Facebook' => ['facebook', 'fb.', 'messenger'], 'Google' => ['google'], 'YouTube' => ['youtube', 'youtu.be'],
            'TikTok' => ['tiktok'], 'Instagram' => ['instagram'], 'X (Twitter)' => ['t.co', 'x.com', 'twitter'],
            'WhatsApp' => ['whatsapp'], 'Bing' => ['bing'],
        ];
        if ($source === null) {
            return 'Typed in, bookmarks and apps';
        }
        if ($source === 'invite') {
            return 'Members’ invite links';
        }
        foreach ($names as $name => $parts) {
            foreach ($parts as $part) {
                if (str_contains($source, $part)) {
                    return $name;
                }
            }
        }

        return $source;
    }

    /**
     * For the widget: the last 60 days, day by day (['day', 'visits', 'views']); today, the last 7 and 30 days with the
     * periods before; and for the last 7 days the most viewed pages, where visitors came from, their languages and
     * their countries.
     */
    public static function summary(): array
    {
        $today = CarbonImmutable::parse(self::today());
        $from = $today->subDays(59)->toDateString();
        $visits = DB::table('visit_visitors')->where('day', '>=', $from)->selectRaw('day, count(*) as n')->groupBy('day')->pluck('n', 'day');
        $views = DB::table('visit_pages')->where('day', '>=', $from)->selectRaw('day, sum(views) as n')->groupBy('day')->pluck('n', 'day');

        $days = [];
        for ($i = 59; $i >= 0; $i--) {
            $day = $today->subDays($i);
            $key = $day->toDateString();
            $days[] = ['day' => $day, 'visits' => (int) ($visits[$key] ?? 0), 'views' => (int) ($views[$key] ?? 0)];
        }
        $sum = fn (array $part) => ['visits' => array_sum(array_column($part, 'visits')), 'views' => array_sum(array_column($part, 'views'))];
        $weekFrom = $today->subDays(6)->toDateString();

        return [
            'days' => array_slice($days, -30),
            'today' => end($days),
            'week' => $sum(array_slice($days, -7)),
            'week_before' => $sum(array_slice($days, -14, 7)),
            'month' => $sum(array_slice($days, -30)),
            'month_before' => $sum(array_slice($days, 0, 30)),
            'pages' => DB::table('visit_pages')->where('day', '>=', $weekFrom)
                ->selectRaw('path, sum(views) as views')->groupBy('path')->orderByDesc('views')->orderBy('path')->limit(8)->get()
                ->map(fn ($row) => ['path' => $row->path, 'title' => self::title($row->path), 'views' => (int) $row->views])->all(),
            'sources' => self::shares(DB::table('visit_visitors')->where('day', '>=', $weekFrom)
                ->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source')
                ->mapToGroups(fn ($n, $source) => [self::sourceName($source === '' ? null : $source) => (int) $n])->map->sum()->all(), 6),
            'languages' => self::shares(DB::table('visit_visitors')->where('day', '>=', $weekFrom)
                ->selectRaw('site, count(*) as n')->groupBy('site')->pluck('n', 'site')
                ->mapWithKeys(fn ($n, $site) => [Site::get($site)?->name() ?? $site => (int) $n])->all()),
            'countries' => self::shares(DB::table('visit_visitors')->where('day', '>=', $weekFrom)
                ->selectRaw('country, count(*) as n')->groupBy('country')->pluck('n', 'country')
                ->mapToGroups(fn ($n, $country) => [self::countryName($country === '' ? null : $country) => (int) $n])->map->sum()->all(), 8),
        ];
    }

    /**
     * For everyone, on the home page (App\Tags\VisitStats): visitors today, visits in the last 30 days, and those
     * visits by country where it is known (two-letter code => visits, most first). Worked out at most every 10 minutes.
     */
    public static function publicFigures(): array
    {
        return Cache::remember('visits:public', 600, function () {
            $today = self::today();
            $from = CarbonImmutable::parse($today)->subDays(29)->toDateString();

            return [
                'today' => DB::table('visit_visitors')->where('day', $today)->count(),
                'month' => DB::table('visit_visitors')->where('day', '>=', $from)->count(),
                'countries' => DB::table('visit_visitors')->where('day', '>=', $from)->whereNotNull('country')->where('country', '!=', '')
                    ->selectRaw('country, count(*) as n')->groupBy('country')->orderByDesc('n')->orderBy('country')
                    ->pluck('n', 'country')->map(fn ($n) => (int) $n)->all(),
            ];
        });
    }

    /** A country's name in English (Laos, Thailand…), from its two-letter code. */
    public static function countryName(?string $code): string
    {
        if ($code === null) {
            return 'Not known';
        }
        $name = class_exists(Locale::class) ? Locale::getDisplayRegion('-'.$code, 'en') : '';

        return $name !== '' && $name !== $code ? $name : $code;
    }

    /** Forgets counts older than KEEP_DAYS days. Returns how many rows went. */
    public static function prune(): int
    {
        $before = CarbonImmutable::parse(self::today())->subDays(self::KEEP_DAYS)->toDateString();

        return DB::table('visit_pages')->where('day', '<', $before)->delete()
            + DB::table('visit_visitors')->where('day', '<', $before)->delete();
    }

    /** The address, readable (Lao letters rather than %E0…), without its ?… part or a final /. */
    private static function path(Request $request): string
    {
        return mb_substr(mb_scrub('/'.trim(rawurldecode($request->getPathInfo()), '/'), 'UTF-8'), 0, 255);
    }

    /** A code for this visitor today (see the class comment). */
    private static function visitor(Request $request, string $day): string
    {
        $key = 'visits:secret:'.$day;
        Cache::add($key, Str::random(40), now()->addDays(2));

        return hash('sha256', Cache::get($key).'|'.$request->ip().'|'.$request->userAgent());
    }

    /** The page's title (a post, event, product…), or its address. */
    private static function title(string $path): string
    {
        try {
            $item = Data::findByRequestUrl(url($path));
            $title = $item ? $item->value('title') : null;
        } catch (Throwable) {
            $title = null;
        }

        return is_string($title) && $title !== '' ? $title : $path;
    }

    /** Largest first, each with its share; past $max, the smallest are added up as "Others". */
    private static function shares(array $counts, ?int $max = null): array
    {
        arsort($counts);
        if ($max && count($counts) > $max) {
            $counts = array_slice($counts, 0, $max - 1, true) + ['Others' => array_sum(array_slice($counts, $max - 1))];
        }
        $total = array_sum($counts) ?: 1;

        return array_map(fn ($name, $n) => ['name' => (string) $name, 'count' => $n, 'share' => (int) round($n * 100 / $total)], array_keys($counts), $counts);
    }
}
