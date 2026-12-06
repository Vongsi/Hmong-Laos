<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use MaxMind\Db\Reader;
use RuntimeException;
use Throwable;

/**
 * The country of a network address, for the visit counts (App\Support\Visits), looked up on our own server: nothing
 * is sent anywhere. The list is DB-IP's free "IP to Country Lite" (https://db-ip.com, CC BY 4.0, so the Visits widget
 * credits it), a new one on the 1st of each month, which `php artisan visits:countries` downloads into the local disk
 * (storage/app/private/geoip). Unknown (null) without the list, and for local and private addresses.
 */
final class IpCountry
{
    const FILE = 'geoip/dbip-country-lite.mmdb';

    const URL = 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz';

    private static ?Reader $reader = null;

    private static ?string $opened = null;

    /** The two-letter country code (LA, TH, US…) of an address, or null. */
    public static function of(?string $ip): ?string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        try {
            $code = self::reader()?->get($ip)['country']['iso_code'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    /** Whether the list is there. */
    public static function ready(): bool
    {
        return self::reader() !== null;
    }

    /** The month the list was made (2026-12), or null without one. */
    public static function month(): ?string
    {
        $built = self::reader()?->metadata()->buildEpoch;

        return $built ? date('Y-m', $built) : null;
    }

    /**
     * Gets this month's list, unless the one here is this month's already; until DB-IP has published it (early on the
     * 1st), last month's will do when there is none. A download that isn't a country list never replaces the one here.
     * Returns what happened, for the command's output.
     */
    public static function update(bool $force = false): string
    {
        $now = now('UTC');
        if (! $force && self::month() === $now->format('Y-m')) {
            return 'The country list of '.self::month().' is up to date.';
        }

        $months = self::ready() ? [$now->format('Y-m')] : [$now->format('Y-m'), $now->copy()->subMonthNoOverflow()->format('Y-m')];
        foreach ($months as $month) {
            $response = Http::timeout(120)->get(sprintf(self::URL, $month));
            if ($response->status() === 404) {
                continue;
            }
            $response->throw();

            self::install((string) $response->body());

            return 'Downloaded the country list of '.self::month().'.';
        }

        return self::ready()
            ? 'DB-IP has no list for '.$now->format('Y-m').' yet; the one of '.self::month().' stays.'
            : throw new RuntimeException('DB-IP has no country list for '.implode(' or ', $months).'.');
    }

    /** Puts a downloaded list (gzipped) in place, once it opens as a country list. */
    private static function install(string $gzipped): void
    {
        $data = @gzdecode($gzipped);
        if (! is_string($data) || $data === '') {
            throw new RuntimeException('The download is not a gzipped file.');
        }

        $disk = Storage::disk('local');
        $new = self::FILE.'.new';
        $disk->put($new, $data);

        try {
            $check = new Reader($disk->path($new));
            $type = $check->metadata()->databaseType;
            $check->close();
        } catch (Throwable $e) {
            $disk->delete($new);
            throw new RuntimeException('The download is not a country list: '.$e->getMessage());
        }
        if (! str_contains(strtolower($type), 'country')) {
            $disk->delete($new);
            throw new RuntimeException("The download is a \"{$type}\" list, not a country list.");
        }

        self::forget();
        if (! rename($disk->path($new), $disk->path(self::FILE))) {
            throw new RuntimeException('Could not put the new country list in place.');
        }
    }

    /** Closes the list, so the next lookup opens it afresh (and the file can be replaced or deleted, also on Windows). */
    public static function forget(): void
    {
        self::$reader?->close();
        self::$reader = self::$opened = null;
    }

    /** The list, opened once per file (a new list is opened afresh). */
    private static function reader(): ?Reader
    {
        $path = Storage::disk('local')->path(self::FILE);
        clearstatcache(true, $path);
        $stamp = is_file($path) ? $path.'@'.filemtime($path).'#'.filesize($path) : null;

        if ($stamp !== self::$opened) {
            self::$reader?->close();
            self::$reader = null;
            self::$opened = $stamp;
            if ($stamp !== null) {
                try {
                    self::$reader = new Reader($path);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return self::$reader;
    }
}
