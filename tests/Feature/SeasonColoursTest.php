<?php

namespace Tests\Feature;

use App\Appearance\Colours;
use App\Models\User;
use App\Widgets\SiteColours;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\YAML;
use Tests\TestCase;

/** The site's colours for seasons and occasions (App\Appearance\Colours), chosen in Globals → Appearance. */
class SeasonColoursTest extends TestCase
{
    use RefreshDatabase;

    /** WCAG AA for normal text. */
    const READABLE = 4.5;

    /** The home page in each language, as in HomePageTest; its weather and prices are answered here, not fetched. */
    private function homePages(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $home = Entry::make()->collection('pages')->locale('hm')->slug('home')->data(['title' => 'Daim Av Hlub', 'template' => 'home']);
        $home->save();
        foreach (['hm', 'lo', 'en'] as $site) {
            Collection::findByHandle('pages')->structure()->in($site)->tree([['entry' => ($site === 'hm' ? $home : $home->in($site))->id()]])->save();
        }
    }

    private function appearance(array $values): void
    {
        $settings = GlobalSet::findByHandle('appearance')->in('hm');
        foreach ($values as $key => $value) {
            $settings->set($key, $value);
        }
        $settings->save();
    }

    /** The usual colours as site.css gives them, in light or dark mode, with var() references worked out. */
    private static function usual(string $mode): array
    {
        $css = file_get_contents(public_path('css/site.css'));
        $selector = $mode === 'light' ? ':root' : ':root[data-theme="dark"]';
        preg_match('/^'.preg_quote($selector, '/').'\{(.*?)^\}/ms', $css, $block);
        preg_match_all('/--([a-z0-9-]+):\s*([^;]+);/', $block[1], $found, PREG_SET_ORDER);

        $colours = array_column($found, 2, 1);
        // In dark mode only the colours that change are listed; the rest are the light ones.
        if ($mode === 'dark') {
            $colours += self::usual('light');
        }

        return array_map(fn (string $value) => preg_match('/^var\(--([a-z0-9-]+)\)$/', trim($value), $ref) ? $colours[$ref[1]] : trim($value), $colours);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $hex = strlen($hex) === 3 ? preg_replace('/(.)/', '$1$1', $hex) : $hex;
        $channel = function (string $pair) {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = array_map($channel, str_split($hex, 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private static function contrast(string $a, string $b): float
    {
        [$light, $dark] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    /** $percent of colour $a over $b, as color-mix(in srgb) does. */
    private static function mix(string $a, string $b, int $percent): string
    {
        $channels = fn (string $hex) => array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return '#'.implode('', array_map(fn ($x, $y) => sprintf('%02x', round($x * $percent / 100 + $y * (100 - $percent) / 100)), $channels($a), $channels($b)));
    }

    public function test_every_set_keeps_text_readable_in_light_and_dark_mode(): void
    {
        foreach ([Colours::USUAL, ...array_keys(Colours::SETS)] as $set) {
            foreach (['light', 'dark'] as $mode) {
                $c = array_merge(self::usual($mode), Colours::SETS[$set][$mode] ?? []);

                // Links, small red headings, prices and "in stock" on the page and on cards.
                $pairs = [];
                foreach (['indigo', 'red', 'green'] as $text) {
                    foreach (['bg', 'surface'] as $under) {
                        $pairs["$text on $under"] = [$c[$text], $c[$under]];
                    }
                }
                $pairs += [
                    'indigo on surface-2' => [$c['indigo'], $c['surface-2']],
                    'indigo on chip' => [$c['indigo'], $c['chip']],
                    'ink on bg' => [$c['ink'], $c['bg']],
                    'ink on surface' => [$c['ink'], $c['surface']],
                    'ink-2 on bg' => [$c['ink-2'], $c['bg']],
                    'ink-2 on surface' => [$c['ink-2'], $c['surface']],
                    'ink-2 on surface-2' => [$c['ink-2'], $c['surface-2']],
                    // Button text.
                    'on-accent on indigo' => [$c['on-accent'], $c['indigo']],
                    'on-accent on red' => [$c['on-accent'], $c['red']],
                    'on-accent on green' => [$c['on-accent'], $c['green']],
                    'white on hero' => ['#FFFFFF', $c['hero']],
                    'hero-eyebrow on hero' => [$c['hero-eyebrow'], $c['hero']],
                    // Grey text over the strongest page background photo, black or white (App\Appearance\Background::VEIL).
                    'ink-2 over a black photo' => [$c['ink-2'], self::mix($c['bg'], '#000000', 82)],
                    'ink-2 over a white photo' => [$c['ink-2'], self::mix($c['bg'], '#FFFFFF', 82)],
                ];
                if ($mode === 'dark') {
                    $pairs['gold on surface'] = [$c['gold'], $c['surface']];
                }

                foreach ($pairs as $pair => [$text, $under]) {
                    $this->assertGreaterThanOrEqual(self::READABLE, round(self::contrast($text, $under), 2), "$set, $mode mode: $pair ($text on $under)");
                }
            }
        }
    }

    public function test_the_dashboard_swatches_are_the_usual_colours_of_site_css(): void
    {
        foreach (Colours::USUAL_SWATCHES as $name => $colour) {
            $this->assertSame(strtoupper(self::usual('light')[$name]), $colour, $name);
        }
    }

    public function test_the_choices_in_appearance_are_the_sets(): void
    {
        $fields = collect(YAML::parse(file_get_contents(resource_path('blueprints/globals/appearance.yaml')))['fields'])->keyBy('handle');
        $expected = [];
        foreach ([Colours::USUAL, ...array_keys(Colours::SETS)] as $set) {
            $expected[$set] = Colours::label($set).': '.Colours::about($set);
        }

        $this->assertSame($expected, $fields['colours']['field']['options']);
        $seasons = collect($fields['seasonal_backgrounds']['field']['fields'])->keyBy('handle');
        $this->assertSame(array_diff_key($expected, [Colours::USUAL => true]), $seasons['colours']['field']['options']);
    }

    public function test_the_chosen_colours_show_on_every_page_and_the_usual_ones_add_nothing(): void
    {
        $this->homePages();
        $this->get('/')->assertOk()
            ->assertSee('<meta name="theme-color" content="#1E2656">', false)
            ->assertDontSee('<style>:root{--indigo', false);

        $this->appearance(['colours' => 'christmas']);

        foreach (['/', '/lo', '/en'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<meta name="theme-color" content="#1B6B45">', false)
                ->assertSee('<style>:root{--indigo:#1B6B45;', false)
                ->assertSee(':root[data-theme="dark"]{--indigo:#8FD3A9;', false);
        }
    }

    public function test_a_season_brings_its_colours_from_its_first_to_its_last_day_in_laos(): void
    {
        $this->appearance([
            'colours' => 'hmong_new_year',
            'seasonal_backgrounds' => [
                ['name' => 'Christmas 2026', 'colours' => 'christmas', 'from' => '2026-12-20', 'until' => '2026-12-26'],
            ],
        ]);

        // Laos is UTC+7.
        $this->assertSame('hmong_new_year', Colours::current(Carbon::parse('2026-12-19 16:59', 'UTC'))['set']);
        $this->assertSame(
            ['set' => 'christmas', 'season' => 'Christmas 2026', 'until' => '2026-12-26'],
            Colours::current(Carbon::parse('2026-12-19 17:00', 'UTC')),
        );
        $this->assertSame('christmas', Colours::current(Carbon::parse('2026-12-26 16:59', 'UTC'))['set']);
        $this->assertSame('hmong_new_year', Colours::current(Carbon::parse('2026-12-26 17:00', 'UTC'))['set']);
    }

    public function test_the_higher_season_wins_and_one_without_colours_keeps_the_chosen_ones(): void
    {
        $this->appearance([
            'seasonal_backgrounds' => [
                ['name' => 'Rainy season', 'from' => '2027-01-01', 'until' => '2027-12-31'],
                ['name' => 'Chinese New Year 2027', 'colours' => 'chinese_new_year', 'from' => '2027-02-04', 'until' => '2027-02-10'],
                ['name' => 'Lunar week', 'colours' => 'christmas', 'from' => '2027-02-01', 'until' => '2027-02-20'],
                ['name' => 'Pi Mai 2027', 'colours' => 'lao_new_year', 'from' => '2027-04-13', 'until' => '2027-04-16'],
            ],
        ]);

        $this->assertSame('usual', Colours::current(Carbon::parse('2027-01-15 05:00'))['set']);
        $this->assertSame('christmas', Colours::current(Carbon::parse('2027-02-02 05:00'))['set']);
        $this->assertSame('chinese_new_year', Colours::current(Carbon::parse('2027-02-05 05:00'))['set']);

        $this->assertSame('Lunar week', Colours::next(Carbon::parse('2027-01-15 05:00'))['name']);
        $this->assertSame('Pi Mai 2027', Colours::next(Carbon::parse('2027-02-05 05:00'))['name']);
        $this->assertNull(Colours::next(Carbon::parse('2027-04-14 05:00')));
    }

    public function test_the_team_can_preview_a_set_and_nobody_else(): void
    {
        $this->homePages();
        $preview = '<style>:root{--indigo:#0A6690;';

        $this->get('/?colours=lao_new_year')->assertOk()->assertDontSee($preview, false);

        $member = User::create(['name' => 'Member', 'email' => 'member@example.com', 'password' => 'secret-pass']);
        $this->actingAs($member)->get('/?colours=lao_new_year')->assertOk()->assertDontSee($preview, false);

        $team = User::create(['name' => 'Team', 'email' => 'team@example.com', 'password' => 'secret-pass']);
        $team->forceFill(['super' => true])->save();
        $this->actingAs($team)->get('/?colours=lao_new_year')->assertOk()
            ->assertSee($preview, false)
            ->assertSee('<meta name="theme-color" content="#0A6690">', false);
        $this->actingAs($team)->get('/?colours=nothing-like-this')->assertOk()
            ->assertSee('<meta name="theme-color" content="#1E2656">', false);
    }

    public function test_the_dashboard_shows_the_colours_now_and_next_with_previews(): void
    {
        $this->appearance([
            'seasonal_backgrounds' => [
                ['name' => 'Christmas 2026', 'colours' => 'christmas', 'from' => '2026-12-20', 'until' => '2026-12-26'],
                ['name' => 'Pi Mai 2027', 'colours' => 'lao_new_year', 'from' => '2027-04-13', 'until' => '2027-04-16'],
            ],
        ]);

        $this->travelTo(Carbon::parse('2026-12-07 05:00'));
        $html = (new SiteColours)->html()->render();
        $this->assertStringContainsString('<b>Usual</b> <span class="muted">· Chosen in Appearance', $html);
        $this->assertStringContainsString('<b>Christmas</b> <span class="muted">· Season “Christmas 2026”, Sun 20 Dec 2026 to Sat 26 Dec 2026', $html);

        $this->travelTo(Carbon::parse('2026-12-24 05:00'));
        $html = (new SiteColours)->html()->render();
        $this->assertStringContainsString('<b>Christmas</b> <span class="muted">· Season “Christmas 2026”, until Sat 26 Dec 2026', $html);
        $this->assertStringContainsString('<b>Lao New Year (Pi Mai)</b> <span class="muted">· Season “Pi Mai 2027”', $html);
        foreach ([Colours::USUAL, ...array_keys(Colours::SETS)] as $set) {
            $this->assertStringContainsString('?colours='.$set.'" target="_blank"', $html);
        }
        $this->assertStringContainsString('<span class="badge">Now</span>', $html);
    }
}
