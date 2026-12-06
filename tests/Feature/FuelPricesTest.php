<?php

namespace Tests\Feature;

use App\Support\FuelPrices;
use App\Support\MarketPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Statamic\Facades\Entry;
use Tests\TestCase;

/**
 * Fuel prices in Vientiane Capital (App\Support\FuelPrices): the team enters each government announcement under
 * Fuel prices, and the home page's price panel shows the latest in effect with the change since the ones before.
 */
class FuelPricesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-05 12:00:00');
        Http::preventStrayRequests();
        // No world prices unless a test adds them (and none fetched).
        Cache::forever(MarketPrices::CACHE_KEY, []);
    }

    private function announce(string $day, array $prices, bool $published = true, ?string $link = null)
    {
        $entry = Entry::make()->collection(FuelPrices::COLLECTION)->locale('hm')->date($day)->published($published)
            ->data(array_filter([...$prices, 'announcement' => $link]));
        $entry->save();

        return $entry;
    }

    private function panel(): string
    {
        return view('partials.market_prices')->render();
    }

    public function test_the_latest_prices_in_effect_with_the_change_since_the_ones_before(): void
    {
        $this->announce('2026-11-14', ['regular' => 30950, 'super' => 35800, 'diesel' => 29500]);
        $this->announce('2026-11-28', ['regular' => 31000, 'super' => 36450, 'diesel' => 29500]);
        $now = $this->announce('2026-12-05', ['regular' => 32200, 'super' => 35950, 'diesel' => 29500], link: 'https://www.facebook.com/moic.laos/posts/1');
        // Announced for next week, and a draft: neither counts yet.
        $this->announce('2026-12-12', ['regular' => 40000, 'super' => 40000, 'diesel' => 40000]);
        $this->announce('2026-12-04', ['regular' => 1000, 'super' => 1000, 'diesel' => 1000], published: false);

        $this->assertSame('Vientiane Capital, 5 Dec 2026', $now->fresh()->get('title'));

        $prices = FuelPrices::current();
        $this->assertSame('2026-12-05', $prices['date']->toDateString());
        $this->assertSame('2026-11-28', $prices['since']->toDateString());
        $this->assertSame('https://www.facebook.com/moic.laos/posts/1', $prices['source']);
        $this->assertSame([
            ['kind' => 'regular', 'price' => 32200, 'change' => 1200],
            ['kind' => 'super', 'price' => 35950, 'change' => -500],
            ['kind' => 'diesel', 'price' => 29500, 'change' => 0],
        ], $prices['items']);
    }

    public function test_the_panel_shows_them_without_world_prices(): void
    {
        $this->announce('2026-11-28', ['regular' => 31000, 'super' => 36450, 'diesel' => 29500]);
        $this->announce('2026-12-05', ['regular' => 32200, 'super' => 35950, 'diesel' => 29500], link: 'https://example.org/fuel?a=1&b=2');

        $html = $this->panel();

        $this->assertStringContainsString(__('site.prices.fuel').' · 5 Dec', $html);
        $this->assertStringContainsString('<b>32,200 ₭</b>', $html);
        $this->assertStringContainsString('▲ 1,200', $html);
        $this->assertStringContainsString(__('site.prices.change_up', ['amount' => '1,200 ₭']), $html);
        $this->assertStringContainsString('▼ 500', $html);
        $this->assertStringContainsString('±0', $html);
        $this->assertStringContainsString(__('site.prices.fuel_change', ['date' => '28 Nov']), $html);
        $this->assertStringContainsString('href="https://example.org/fuel?a=1&amp;b=2"', $html);
        // Only Lao prices here: no "world prices" labels.
        $this->assertStringNotContainsString(__('site.prices.world_only'), $html);
        $this->assertStringNotContainsString('market-world', $html);
    }

    public function test_next_to_the_world_prices_they_are_labelled_apart(): void
    {
        $this->announce('2026-12-05', ['regular' => 32200, 'super' => 35950, 'diesel' => 29500]);
        Cache::forever(MarketPrices::CACHE_KEY, ['oil' => [
            'date' => '2026-12-01', 'brent' => ['barrel_usd' => '$92.94', 'litre' => 13200], 'wti' => ['barrel_usd' => '$89.53', 'litre' => 12700],
        ]]);

        $html = $this->panel();

        $this->assertStringContainsString('<b>32,200 ₭</b>', $html);
        $this->assertStringContainsString('$92.94', $html);
        $this->assertStringContainsString('market-world', $html);
        // The first prices ever entered: nothing to compare with yet.
        $this->assertStringNotContainsString('▲', $html);
        $this->assertStringNotContainsString(__('site.prices.fuel_change', ['date' => '']), $html);
    }

    public function test_prices_not_updated_for_two_months_are_no_longer_shown(): void
    {
        $this->announce('2026-09-30', ['regular' => 30000, 'super' => 34000, 'diesel' => 28000]);

        $this->assertNull(FuelPrices::current());
        $this->assertSame('', trim($this->panel()));
    }

    public function test_the_lao_page_names_them_in_lao(): void
    {
        $this->announce('2026-12-05', ['regular' => 32200, 'super' => 35950, 'diesel' => 29500]);
        app()->setLocale('lo');

        $html = $this->panel();

        $this->assertStringContainsString('ແອັດຊັງທຳມະດາ', $html);
        $this->assertStringContainsString('ກາຊວນ', $html);
    }
}
