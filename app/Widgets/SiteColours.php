<?php

namespace App\Widgets;

use App\Appearance\Background;
use App\Appearance\Colours;
use Carbon\Carbon;
use Statamic\Widgets\Widget;

/**
 * Dashboard: the site's colours (App\Appearance\Colours), for the team members who can change them in Globals →
 * Appearance: the set showing now and why, the next planned season with its own set, and every set with its main
 * colours and a link that opens the site in it (only for them, see App\Tags\SeasonColours).
 */
class SiteColours extends Widget
{
    public function html()
    {
        $now = Colours::current();
        $next = Colours::next();
        $day = fn (string $date) => Carbon::parse($date, Background::TIMEZONE)->format('D j M Y');

        return view('widgets.site_colours', [
            'now' => [
                'label' => Colours::label($now['set']),
                'why' => $now['until'] !== null
                    ? 'Season'.($now['season'] ? ' “'.$now['season'].'”' : '').', until '.$day($now['until'])
                    : 'Chosen in Appearance for when no season has its own colours',
            ],
            'next' => $next ? [
                'label' => Colours::label($next['set']),
                'why' => 'Season'.($next['name'] ? ' “'.$next['name'].'”' : '').', '.$day($next['from']).' to '.$day($next['until']),
            ] : null,
            'current' => $now['set'],
            'sets' => Colours::all(),
            'home' => url('/'),
            'edit' => cp_route('globals.variables.edit', 'appearance'),
        ]);
    }
}
