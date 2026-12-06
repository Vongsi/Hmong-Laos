<?php

namespace App\Widgets;

use App\Support\IpCountry;
use App\Support\Visits as Counts;
use Statamic\Widgets\Widget;

/**
 * Dashboard: visits to the site (App\Support\Visits), for everyone on the team: today, the last 7 and 30 days against
 * the periods before, a column a day for the last 30 days, and for the last 7 days the most viewed pages, where
 * visitors came from, their languages and their countries.
 */
class Visits extends Widget
{
    public function html()
    {
        $summary = Counts::summary();
        $step = self::step(max(array_column($summary['days'], 'visits')));
        $top = 2 * $step;
        $last = count($summary['days']) - 1;

        return view('widgets.visits', [
            'tiles' => [
                ['label' => 'Today', 'now' => $summary['today'], 'change' => null],
                ['label' => 'Last 7 days', 'now' => $summary['week'], 'change' => self::change($summary['week'], $summary['week_before']), 'before' => 'the 7 days before'],
                ['label' => 'Last 30 days', 'now' => $summary['month'], 'change' => self::change($summary['month'], $summary['month_before']), 'before' => 'the 30 days before'],
            ],
            'columns' => array_map(fn (array $day, int $i) => [
                'date' => $i === $last ? 'Today' : $day['day']->format('D j M'),
                'visits' => $day['visits'],
                'views' => $day['views'],
                'height' => round($day['visits'] * 100 / $top, 2),
                // Keep the details of the first and last few columns inside the widget.
                'side' => $i < 5 ? 'start' : ($i > $last - 5 ? 'end' : ''),
            ], $summary['days'], array_keys($summary['days'])),
            'ticks' => [$top, $step, 0],
            'first' => $summary['days'][0]['day']->format('j M'),
            'counted' => array_sum(array_column($summary['days'], 'views')) > 0,
            'pages' => $summary['pages'],
            'sources' => $summary['sources'],
            'languages' => $summary['languages'],
            'countries' => $summary['countries'],
            'country_list' => IpCountry::month(),
        ]);
    }

    /** Percent up or down from the period before, or null when there was nothing to compare with. */
    private static function change(array $now, array $before): ?int
    {
        return $before['visits'] > 0 ? (int) round(($now['visits'] - $before['visits']) * 100 / $before['visits']) : null;
    }

    /** A round step for the scale (1, 2, 5, 10, 15, 20, 25, 30, 40, 50, 60, 80, 100…), half the chart's height. */
    private static function step(int $max): int
    {
        $half = max(1, $max / 2);
        $magnitude = 10 ** (int) floor(log10($half));
        foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $factor) {
            $step = $factor * $magnitude;
            if ($step >= $half && $step == (int) $step) {
                return (int) $step;
            }
        }

        return (int) (10 * $magnitude);
    }
}
