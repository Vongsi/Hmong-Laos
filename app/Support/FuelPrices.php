<?php

namespace App\Support;

use App\Shop\Shop;
use Carbon\CarbonImmutable;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;

/**
 * Fuel prices in Vientiane Capital for the home page's price panel (resources/views/partials/market_prices.antlers.html),
 * next to the world prices of App\Support\MarketPrices. The government announces them every week or two; the team
 * enters each announcement in the control panel (Fuel prices: content/collections/fuel_prices.yaml), with the day
 * it starts. The panel shows the latest in effect and how much each changed since the ones before.
 */
final class FuelPrices
{
    const COLLECTION = 'fuel_prices';

    /** Regular petrol, super petrol and diesel, in kip a litre. */
    const KINDS = ['regular', 'super', 'diesel'];

    /** Prices older than this aren't shown: the team has stopped entering them, and they're surely out of date. */
    const MAX_AGE_DAYS = 60;

    /**
     * The prices in effect: ['date' => day they started, 'since' => the day of the ones before or null, 'source' => the
     * announcement's link or null, 'items' => [['kind', 'price', 'change' (kip, null without earlier prices)], …]],
     * or null when there are none, or none recent.
     */
    public static function current(): ?array
    {
        [$now, $before] = array_pad(self::latest(2), 2, null);
        if (! $now) {
            return null;
        }

        $date = $now->date();
        if ($date->lt(now()->subDays(self::MAX_AGE_DAYS))) {
            return null;
        }

        $items = [];
        foreach (self::KINDS as $kind) {
            $price = self::price($now, $kind);
            if ($price === null) {
                continue;
            }
            $earlier = $before ? self::price($before, $kind) : null;
            $items[] = ['kind' => $kind, 'price' => $price, 'change' => $earlier === null ? null : $price - $earlier];
        }

        return $items ? [
            'date' => CarbonImmutable::instance($date),
            'since' => $before ? CarbonImmutable::instance($before->date()) : null,
            'source' => self::link($now->get('announcement')),
            'items' => $items,
        ] : null;
    }

    /**
     * For the panel: dates in Laos time, each fuel's name and price, and its change as an arrow and amount, with
     * words for screen readers.
     */
    public static function forPanel(): ?array
    {
        $prices = self::current();
        if (! $prices) {
            return null;
        }

        $day = fn (CarbonImmutable $date) => $date->setTimezone(config('statamic.system.display_timezone') ?: 'UTC')->format('j M');

        return [
            'date' => $day($prices['date']),
            'since' => $prices['since'] ? $day($prices['since']) : null,
            'source' => $prices['source'],
            'items' => array_map(function (array $item) {
                $change = $item['change'];
                $direction = match (true) {
                    $change === null => null,
                    $change > 0 => 'up',
                    $change < 0 => 'down',
                    default => 'same',
                };

                return [
                    'kind' => $item['kind'],
                    'name' => __('site.prices.'.$item['kind']),
                    'price' => $item['price'],
                    'direction' => $direction,
                    'shown' => match ($direction) {
                        'up' => '▲ '.number_format($change),
                        'down' => '▼ '.number_format(abs($change)),
                        'same' => '±0',
                        default => null,
                    },
                    'said' => $direction ? __('site.prices.change_'.$direction, ['amount' => Shop::kip(abs($change))]) : null,
                ];
            }, $prices['items']),
        ];
    }

    /** The newest published prices whose day has come, newest first. */
    private static function latest(int $count): array
    {
        return Entry::query()
            ->where('collection', self::COLLECTION)
            ->where('published', true)
            ->where('date', '<=', now())
            ->orderBy('date', 'desc')
            ->limit($count)
            ->get()
            ->all();
    }

    private static function price(EntryContract $entry, string $kind): ?int
    {
        $value = $entry->get($kind);

        return is_numeric($value) && $value > 0 ? (int) $value : null;
    }

    /** What the panel calls the source link: Lao State Fuel by name (App\Support\LaoStateFuel), else "Announcement". */
    public static function sourceName(string $url): string
    {
        return parse_url($url, PHP_URL_HOST) === parse_url(LaoStateFuel::PAGE, PHP_URL_HOST)
            ? __('site.prices.lao_state_fuel')
            : __('site.prices.announcement');
    }

    /** The announcement's web address, if it is one. */
    private static function link(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('#^https?://\S+$#i', $value) ? $value : null;
    }
}
