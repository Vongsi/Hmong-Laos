<?php

namespace App\Tags;

use App\Support\Countries;
use App\Support\Visits;
use Statamic\Facades\Site;
use Statamic\Tags\Tags;

/**
 * {{ visit_stats }}…{{ /visit_stats }} on the home page, for everyone: how many visit the site (App\Support\Visits).
 * stats_shown: any visits in the last 30 days; stats_today, stats_month: visitors today and visits in 30 days (with
 * thousands separators); stats_country_count: how many countries; stats_countries: the countries most visit from,
 * each with its name in the page's language and its share of the visits whose country is known (name, share; the
 * rest together as one with "other"). Prefixed so they can't be mistaken for the page's own fields.
 */
class VisitStats extends Tags
{
    /** Countries listed by name; more than one more are added up as "Other countries". */
    const TOP = 4;

    public function index(): array
    {
        $figures = Visits::publicFigures();
        $site = Site::current()->handle();
        $countries = $figures['countries'];
        $known = array_sum($countries);

        $named = count($countries) > self::TOP + 1 ? array_slice($countries, 0, self::TOP, true) : $countries;
        $list = [];
        foreach ($named as $code => $visits) {
            $list[] = ['name' => Countries::nameOfIso2($code, $site) ?? $code, 'share' => self::share($visits, $known), 'other' => false];
        }
        if ($rest = $known - array_sum($named)) {
            $list[] = ['name' => '', 'share' => self::share($rest, $known), 'other' => true];
        }

        return [
            'stats_shown' => $figures['month'] > 0,
            'stats_today' => number_format($figures['today']),
            'stats_month' => number_format($figures['month']),
            'stats_country_count' => count($countries),
            'stats_countries' => $list,
        ];
    }

    /** A whole percentage, at least 1 for any visits. */
    private static function share(int $visits, int $of): int
    {
        return $of > 0 ? max(1, (int) round($visits * 100 / $of)) : 0;
    }
}
