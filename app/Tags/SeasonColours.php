<?php

namespace App\Tags;

use App\Appearance\Colours;
use Statamic\Facades\User;
use Statamic\Tags\Tags;

/**
 * {{ season_colours }}…{{ colours_css }} {{ colours_bar }}…{{ /season_colours }} in the layout's head: the style that
 * puts the colours chosen in Globals → Appearance over the usual ones (empty for the usual colours), and the colour of
 * the browser's bar on phones (App\Appearance\Colours).
 *
 * The team can look at a set before choosing it: any page with ?colours=christmas (a set's name) shows it to someone
 * signed in to the control panel. Others get the colours everyone gets.
 */
class SeasonColours extends Tags
{
    protected static $handle = 'season_colours';

    public function index(): array
    {
        $set = Colours::current()['set'];

        $preview = request()->query('colours');
        if (is_string($preview) && Colours::exists($preview) && User::current()?->can('access cp')) {
            $set = $preview;
        }

        return ['colours_css' => Colours::css($set), 'colours_bar' => Colours::bar($set)];
    }
}
