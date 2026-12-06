<?php

namespace App\Support;

use App\Mail\TeamNotice;
use App\Shop\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Throwable;

/**
 * Fuel prices for Vientiane Capital from Lao State Fuel (ລັດວິສາຫະກິດນ້ຳມັນເຊື້ອໄຟລາວ), the state fuel company,
 * which publishes the government's prices for each province on laostatefuel.com. Every hour (routes/console.php)
 * the prices behind the price box on its home page are read (DATA: plain data, with the day they started). When
 * they're newer than the latest prices in Fuel prices (App\Support\FuelPrices), they're added there: live, unless a
 * price looks wrong (not kip a litre, or more than MAX_JUMP away from the last one); then as a draft, and the team
 * is emailed (Shop settings' "Send new orders to") to check it. Entries are never changed or replaced, and the team
 * can still add prices by hand, for a government price change the company's page skips.
 */
final class LaoStateFuel
{
    /** The prices for Vientiane Capital (province 1), as the company's home page loads them. */
    const DATA = 'https://laostatefuel.com/en/oil_price/1';

    /** Their page for people, shown on the home page as the source. */
    const PAGE = 'https://laostatefuel.com/en/gas-price.html?province=1';

    /** A price this much higher or lower than the last one waits for the team (the 2026 jumps were up to 26%). */
    const MAX_JUMP = 0.4;

    /** Adds the company's latest prices when they're new. What happened, for the command's output. */
    public static function check(): string
    {
        $prices = self::fetch();
        $day = $prices['date']->format('j M Y');

        $entries = Entry::query()->where('collection', FuelPrices::COLLECTION)->get();
        $latest = $entries->filter(fn ($entry) => $entry->date())->sortByDesc(fn ($entry) => $entry->date()->timestamp)->first();
        if ($latest && $latest->date()->toDateString() >= $prices['date']->toDateString()) {
            return $latest->date()->isSameDay($prices['date'])
                ? "No new fuel prices: those of {$day} are already in."
                : "No new fuel prices: Lao State Fuel's of {$day} are older than the latest in Fuel prices ({$latest->date()->format('j M Y')}).";
        }

        $before = $entries->filter(fn ($entry) => $entry->published() && $entry->date())
            ->sortByDesc(fn ($entry) => $entry->date()->timestamp)->first();
        $problems = self::problems($prices, $before);

        $entry = Entry::make()->collection(FuelPrices::COLLECTION)->locale(Site::default()->handle())
            ->date($prices['date']->toDateString())
            ->published(! $problems)
            ->data([
                'regular' => $prices['regular'],
                'super' => $prices['super'],
                'diesel' => $prices['diesel'],
                'announcement' => self::PAGE,
                'import_note' => "Added by itself from Lao State Fuel's prices for Vientiane Capital of {$day} (".self::PAGE.').'
                    .($problems ? "\nNot published, because ".implode('; ', $problems).'. Check them, then publish.' : ''),
            ]);
        $entry->save();

        $shown = 'super '.number_format($prices['super']).', regular '.number_format($prices['regular']).', diesel '.number_format($prices['diesel']).' kip';
        if ($problems) {
            self::tellTeam($entry, $problems);

            return "Fuel prices of {$day} ({$shown}) saved as a draft for the team to check: ".implode('; ', $problems).'.';
        }

        return "Fuel prices of {$day} are live: {$shown}.";
    }

    /**
     * The company's prices for Vientiane Capital, in kip a litre, and the day they started.
     *
     * @return array{date: CarbonImmutable, regular: int, super: int, diesel: int}
     */
    public static function fetch(): array
    {
        $response = Http::timeout(20)->retry(2, 3000, throw: false)->acceptJson()->get(self::DATA);
        if (! $response->successful()) {
            throw new RuntimeException("Lao State Fuel answered {$response->status()}");
        }

        // {"g_price":"29,560","gspe_price":"34,340","d_price":"29,520","province":"Vientiane Capital","date":"26/11/2026"}
        $data = $response->json();
        if (! is_array($data) || strcasecmp(trim((string) ($data['province'] ?? '')), 'Vientiane Capital') !== 0) {
            throw new RuntimeException('unexpected answer from Lao State Fuel');
        }
        if (! preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim((string) ($data['date'] ?? '')), $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            throw new RuntimeException('no date in Lao State Fuel\'s answer');
        }

        return [
            'date' => CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1]),
            'regular' => self::kip($data['g_price'] ?? null),
            'super' => self::kip($data['gspe_price'] ?? null),
            'diesel' => self::kip($data['d_price'] ?? null),
        ];
    }

    /**
     * Why the prices can't go live by themselves (none when they can).
     *
     * @return list<string>
     */
    public static function problems(array $prices, ?EntryContract $before): array
    {
        $problems = [];
        if ($prices['date']->gt(now()->addDays(7))) {
            $problems[] = 'their date ('.$prices['date']->format('j M Y').') is far ahead';
        }

        foreach (FuelPrices::KINDS as $kind) {
            $price = $prices[$kind];
            $last = $before ? (int) $before->get($kind) : 0;
            if ($price < 1000 || $price > 500000) {
                $problems[] = "the {$kind} price (".number_format($price).') doesn\'t look like kip a litre';
            } elseif ($last > 0 && abs($price - $last) / $last > self::MAX_JUMP) {
                $problems[] = "the {$kind} price went from ".number_format($last).' to '.number_format($price).', more than '.(self::MAX_JUMP * 100).'% in one go';
            }
        }

        return $problems;
    }

    /** "29,560" → 29560. */
    private static function kip(mixed $value): int
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{1,3}(,\d{3})*$|^\d+$/', $value)) {
            throw new RuntimeException('a price in Lao State Fuel\'s answer isn\'t a number');
        }

        return (int) str_replace(',', '', $value);
    }

    private static function tellTeam(EntryContract $entry, array $problems): void
    {
        $to = Shop::setting(Site::default()->handle(), 'notify_email');
        if (! $to) {
            Log::warning("Fuel prices: no 'Send new orders to' address in Shop settings; nobody was told about draft {$entry->id()}.");

            return;
        }

        try {
            Mail::to($to)->send(new TeamNotice(
                'Fuel prices to check: '.$entry->get('title'),
                [
                    'New fuel prices from Lao State Fuel were saved as a draft, because '.implode('; ', $problems).'.',
                    'Check them on '.self::PAGE.' or in the government\'s announcement, then publish them. They are not on the website until then.',
                ],
                $entry->editUrl(),
                'Check them in the control panel',
            ));
        } catch (Throwable $e) {
            Log::error("Fuel prices: could not email the team about draft {$entry->id()}: {$e->getMessage()}");
        }
    }
}
