<?php

namespace App\Appearance;

use Carbon\CarbonInterface;
use Statamic\Contracts\Globals\Variables;
use Statamic\Facades\GlobalSet;

/**
 * The site's colours: the usual navy and red, or a set for a season or an occasion, which the team picks in Globals →
 * Appearance, for now or for a planned season. A set replaces some of the colours public/css/site.css gives :root, in
 * light and in dark mode, and everything drawn in them follows: the logo, the paj ntaub band, buttons, links, headings.
 *
 * Every set is checked for readable text, in light and dark mode, in tests/Feature/SeasonColoursTest.php. To add one,
 * add it here and to both colour lists in resources/blueprints/globals/appearance.yaml, then run the tests.
 */
class Colours
{
    const USUAL = 'usual';

    const USUAL_LABEL = 'Usual';

    const USUAL_ABOUT = 'Daim Av Hlub navy and red';

    /** The usual colours the dashboard shows as swatches, as in site.css (light mode). */
    const USUAL_SWATCHES = ['indigo' => '#1E2656', 'red' => '#B8263F', 'green' => '#2E7A58', 'gold' => '#D9A441', 'bg' => '#F5F6FA'];

    /** The colour of the browser's bar on phones (theme-color) with the usual colours. */
    const USUAL_BAR = self::USUAL_SWATCHES['indigo'];

    /**
     * Each set: its name for the team, what it looks like, and the colours it changes (the names of site.css's
     * variables, without "--") in light mode and in dark mode. Colours a set leaves out stay the usual ones.
     */
    const SETS = [
        'hmong_new_year' => [
            'label' => 'Hmong New Year',
            'about' => 'plum and pink',
            'light' => ['indigo' => '#5A2277', 'indigo-2' => '#6E2E8F', 'red' => '#B0215F', 'pink' => '#D6478A', 'gold' => '#C9A13A', 'bg' => '#F8F4F9', 'surface-2' => '#F0E8F2', 'ink' => '#1E1426', 'ink-2' => '#574A62', 'line' => '#E4D8E8', 'chip' => '#EEE3F1', 'hero' => '#5A2277', 'hero-eyebrow' => '#F6BCD6'],
            'dark' => ['indigo' => '#CDA9EE', 'indigo-2' => '#E0C6FA', 'red' => '#F27BAA', 'pink' => '#F59CC4', 'bg' => '#170F1E', 'surface' => '#21162B', 'surface-2' => '#2B1D38', 'ink' => '#F3ECF7', 'ink-2' => '#B9A9C6', 'line' => '#3F2D50', 'chip' => '#35243F', 'on-accent' => '#170F1E', 'hero' => '#3D2154', 'hero-eyebrow' => '#F6BCD6'],
        ],
        'lao_new_year' => [
            'label' => 'Lao New Year (Pi Mai)',
            'about' => 'water blue and gold',
            'light' => ['indigo' => '#0A6690', 'indigo-2' => '#0C78A8', 'red' => '#B23A1C', 'pink' => '#D2577A', 'gold' => '#E0A526', 'bg' => '#F3F8FA', 'surface-2' => '#E5EFF4', 'ink' => '#10222C', 'ink-2' => '#3B525E', 'line' => '#D2E1E8', 'chip' => '#E1EDF3', 'hero' => '#0A6690', 'hero-eyebrow' => '#FFD98A'],
            'dark' => ['indigo' => '#7FC8E8', 'indigo-2' => '#A6DCF3', 'red' => '#F28A6C', 'gold' => '#F0C14B', 'bg' => '#0A1920', 'surface' => '#10232D', 'surface-2' => '#172F3B', 'ink' => '#E8F2F6', 'ink-2' => '#A0B8C3', 'line' => '#25434F', 'chip' => '#1C3845', 'on-accent' => '#0A1920', 'hero' => '#134A63', 'hero-eyebrow' => '#FFD98A'],
        ],
        'chinese_new_year' => [
            'label' => 'Chinese New Year',
            'about' => 'lucky red and gold',
            'light' => ['indigo' => '#A0172B', 'indigo-2' => '#B51D33', 'red' => '#B8231A', 'pink' => '#D2497C', 'gold' => '#C9961A', 'bg' => '#FBF6EE', 'surface-2' => '#F5EADB', 'ink' => '#2A1410', 'ink-2' => '#664D45', 'line' => '#EBDBC6', 'chip' => '#F4E5D3', 'hero' => '#A0172B', 'hero-eyebrow' => '#FFD27A'],
            'dark' => ['indigo' => '#F4A48C', 'indigo-2' => '#FFC2AE', 'red' => '#FF8070', 'gold' => '#F2C14E', 'bg' => '#1C0E0C', 'surface' => '#271512', 'surface-2' => '#331C18', 'ink' => '#F8ECE7', 'ink-2' => '#C9ACA4', 'line' => '#4B2B25', 'chip' => '#40221D', 'on-accent' => '#1C0E0C', 'hero' => '#5A1A1A', 'hero-eyebrow' => '#FFD27A'],
        ],
        'christmas' => [
            'label' => 'Christmas',
            'about' => 'pine green and berry red',
            'light' => ['indigo' => '#1B6B45', 'indigo-2' => '#207D51', 'red' => '#B3202E', 'pink' => '#CF4565', 'green' => '#2F7D4A', 'gold' => '#C99A2E', 'bg' => '#F5F7F4', 'surface-2' => '#EAEFEA', 'ink' => '#13201A', 'ink-2' => '#435249', 'line' => '#D8E0D9', 'chip' => '#E5EDE6', 'hero' => '#1B6B45', 'hero-eyebrow' => '#FCE3E5'],
            'dark' => ['indigo' => '#8FD3A9', 'indigo-2' => '#B3E5C5', 'red' => '#F2747F', 'green' => '#6FCB8F', 'bg' => '#0C1612', 'surface' => '#13211A', 'surface-2' => '#1A2C23', 'ink' => '#ECF4EF', 'ink-2' => '#A6BBAE', 'line' => '#2A4236', 'chip' => '#21392E', 'on-accent' => '#0C1612', 'hero' => '#1D4A37', 'hero-eyebrow' => '#F7C1C6'],
        ],
        'ok_phansa' => [
            'label' => 'Boun Ok Phansa',
            'about' => 'lantern gold and saffron',
            'light' => ['indigo' => '#8A4A0B', 'indigo-2' => '#A0570E', 'red' => '#B3341A', 'pink' => '#CF5A6E', 'gold' => '#E09A1F', 'bg' => '#FBF7F0', 'surface-2' => '#F3EADC', 'ink' => '#24170C', 'ink-2' => '#63503F', 'line' => '#E9DBC7', 'chip' => '#F2E5D2', 'hero' => '#2A2350', 'hero-eyebrow' => '#FFCF7A'],
            'dark' => ['indigo' => '#F5B871', 'indigo-2' => '#FFD29C', 'red' => '#FF8A6A', 'gold' => '#F5C55A', 'bg' => '#14110F', 'surface' => '#1F1915', 'surface-2' => '#2A221C', 'ink' => '#F7EFE6', 'ink-2' => '#C3B19F', 'line' => '#41352B', 'chip' => '#352B23', 'on-accent' => '#14110F', 'hero' => '#2E2858', 'hero-eyebrow' => '#FFCF7A'],
        ],
    ];

    /**
     * The colours to use now: those of the first running season (Laos dates, both days included) that has a set,
     * otherwise the set chosen for when no season is running.
     *
     * @return array{set: string, season: ?string, until: ?string}
     */
    public static function current(?CarbonInterface $now = null): array
    {
        $settings = GlobalSet::findByHandle('appearance')?->in('hm');
        $today = self::today($now);

        foreach (self::seasons($settings) as $season) {
            // Y-m-d strings compare correctly as text.
            if ($season['from'] <= $today && $today <= $season['until']) {
                return ['set' => $season['set'], 'season' => $season['name'], 'until' => $season['until']];
            }
        }

        $chosen = (string) $settings?->get('colours');

        return ['set' => self::exists($chosen) ? $chosen : self::USUAL, 'season' => null, 'until' => null];
    }

    /**
     * The next planned season with a set that hasn't started yet, or null.
     *
     * @return array{name: ?string, set: string, from: string, until: string}|null
     */
    public static function next(?CarbonInterface $now = null): ?array
    {
        $today = self::today($now);
        $coming = array_filter(self::seasons(GlobalSet::findByHandle('appearance')?->in('hm')), fn (array $season) => $season['from'] > $today);
        usort($coming, fn (array $a, array $b) => strcmp($a['from'], $b['from']));

        return $coming[0] ?? null;
    }

    public static function exists(string $set): bool
    {
        return $set === self::USUAL || isset(self::SETS[$set]);
    }

    public static function label(string $set): string
    {
        return self::SETS[$set]['label'] ?? self::USUAL_LABEL;
    }

    public static function about(string $set): string
    {
        return self::SETS[$set]['about'] ?? self::USUAL_ABOUT;
    }

    /**
     * Every set, the usual one first, for the dashboard: name, what it looks like and its main colours (light mode).
     *
     * @return array<string, array{label: string, about: string, swatches: array<string, string>}>
     */
    public static function all(): array
    {
        $all = [];
        foreach ([self::USUAL, ...array_keys(self::SETS)] as $set) {
            $all[$set] = [
                'label' => self::label($set),
                'about' => self::about($set),
                'swatches' => array_merge(self::USUAL_SWATCHES, array_intersect_key(self::SETS[$set]['light'] ?? [], self::USUAL_SWATCHES)),
            ];
        }

        return $all;
    }

    /**
     * The style that puts a set's colours over the usual ones, in light mode and in dark mode (from the phone's
     * setting or the moon button), with the same selectors as site.css. Empty for the usual colours.
     */
    public static function css(string $set): string
    {
        if (! isset(self::SETS[$set])) {
            return '';
        }

        $light = self::variables(self::SETS[$set]['light']);
        $dark = self::variables(self::SETS[$set]['dark']);

        return ':root{'.$light.'}'
            .'@media (prefers-color-scheme: dark){:root:not([data-theme="light"]){'.$dark.'}}'
            .':root[data-theme="dark"]{'.$dark.'}';
    }

    /** The colour of the browser's bar on phones: the set's main colour. */
    public static function bar(string $set): string
    {
        return self::SETS[$set]['light']['indigo'] ?? self::USUAL_BAR;
    }

    /**
     * The planned seasons that have a set, in the team's order, with whole dates.
     *
     * @return list<array{name: ?string, set: string, from: string, until: string}>
     */
    private static function seasons(?Variables $settings): array
    {
        $seasons = [];
        foreach ((array) $settings?->get('seasonal_backgrounds') as $season) {
            $set = (string) ($season['colours'] ?? '');
            $from = substr((string) ($season['from'] ?? ''), 0, 10);
            $until = substr((string) ($season['until'] ?? ''), 0, 10);

            if (isset(self::SETS[$set]) && $from && $until) {
                $seasons[] = ['name' => $season['name'] ?? null, 'set' => $set, 'from' => $from, 'until' => $until];
            }
        }

        return $seasons;
    }

    private static function today(?CarbonInterface $now): string
    {
        return ($now ?? now())->copy()->setTimezone(Background::TIMEZONE)->toDateString();
    }

    /** @param  array<string, string>  $colours */
    private static function variables(array $colours): string
    {
        return implode(';', array_map(fn (string $name, string $value) => "--{$name}:{$value}", array_keys($colours), $colours));
    }
}
