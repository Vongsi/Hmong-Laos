<?php

namespace App\Tags;

use App\Support\FuelPrices;
use App\Support\MarketPrices as Prices;
use Carbon\CarbonImmutable;
use Statamic\Tags\Tags;

/**
 * {{ market_prices }}…{{ fuel:items }} {{ metals:gold:baht }} {{ oil:brent:barrel_usd }} {{ metals:date }}…{{ /market_prices }}:
 * fuel prices in Vientiane Capital (App\Support\FuelPrices), and the world prices of gold, silver and crude oil
 * (App\Support\MarketPrices). Each kind is there only while it's up to date, and the tag renders nothing when none is.
 * The fuel prices and the world prices show side by side, so each has its own sources: fuel_sources, world_sources.
 */
class MarketPrices extends Tags
{
    protected static $handle = 'market_prices';

    public function index()
    {
        $prices = Prices::current() ?? [];
        $fuel = FuelPrices::forPanel();
        if (! $prices && ! $fuel) {
            return '';
        }

        $dated = fn (?array $part) => $part ? [...$part, 'date' => CarbonImmutable::parse($part['date'])->format('j M')] : null;
        $metals = $dated($prices['metals'] ?? null);
        $oil = $dated($prices['oil'] ?? null);

        return [
            'fuel' => $fuel,
            'metals' => $metals,
            'oil' => $oil,
            'world' => $metals || $oil,
            'baht_grams' => Prices::BAHT_GRAMS,
            'fuel_sources' => $fuel && $fuel['source'] ? [['name' => FuelPrices::sourceName($fuel['source']), 'url' => $fuel['source']]] : [],
            'world_sources' => array_values(array_filter([
                $metals ? ['name' => 'Exchange API', 'url' => Prices::SOURCE_PAGES['metals']] : null,
                $oil ? ['name' => 'U.S. EIA', 'url' => Prices::SOURCE_PAGES['oil']] : null,
            ])),
        ];
    }
}
