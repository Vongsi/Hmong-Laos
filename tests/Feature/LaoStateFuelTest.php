<?php

namespace Tests\Feature;

use App\Mail\TeamNotice;
use App\Support\FuelPrices;
use App\Support\LaoStateFuel;
use App\Support\MarketPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use RuntimeException;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Tests\TestCase;

/**
 * Fuel prices for Vientiane Capital come in by themselves from Lao State Fuel (App\Support\LaoStateFuel): the
 * plain data behind the price box on its home page, read every hour, added to Fuel prices when new; a price that
 * looks wrong waits as a draft and the team is emailed.
 */
class LaoStateFuelTest extends TestCase
{
    use RefreshDatabase;

    /** What laostatefuel.com/en/oil_price/1 answers (as on 6 Dec 2026), unless a test changes it. */
    private mixed $answer = ['g_price' => '29,560', 'gspe_price' => '34,340', 'd_price' => '29,520', 'province' => 'Vientiane Capital', 'date' => '26/11/2026'];

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-06 10:00:00');
        Http::preventStrayRequests();
        Http::fake([LaoStateFuel::DATA => fn () => Http::response($this->answer, $this->status)]);
        Mail::fake();
        Sleep::fake();
        // No world prices on the panel (and none fetched).
        Cache::forever(MarketPrices::CACHE_KEY, []);
        GlobalSet::findByHandle('shop')->in('hm')->set('notify_email', 'team@example.com')->save();
    }

    private function enter(string $day, int $regular, int $super, int $diesel): void
    {
        Entry::make()->collection(FuelPrices::COLLECTION)->locale('hm')->date($day)
            ->data(['regular' => $regular, 'super' => $super, 'diesel' => $diesel])->save();
    }

    private function fuelEntries()
    {
        return Entry::query()->where('collection', FuelPrices::COLLECTION)->orderBy('date')->get();
    }

    public function test_new_prices_go_live_linked_to_lao_state_fuel(): void
    {
        $this->artisan('fuel-prices:check')
            ->expectsOutput('Fuel prices of 26 Nov 2026 are live: super 34,340, regular 29,560, diesel 29,520 kip.')
            ->assertExitCode(0);

        $entry = $this->fuelEntries()->sole();
        $this->assertSame(['2026-11-26', true, 'Vientiane Capital, 26 Nov 2026'], [$entry->date()->toDateString(), $entry->published(), $entry->get('title')]);
        $this->assertSame([29560, 34340, 29520], [$entry->get('regular'), $entry->get('super'), $entry->get('diesel')]);
        $this->assertSame(LaoStateFuel::PAGE, $entry->get('announcement'));
        $this->assertSame("Added by itself from Lao State Fuel's prices for Vientiane Capital of 26 Nov 2026 (".LaoStateFuel::PAGE.').', $entry->get('import_note'));
        Mail::assertNothingSent();

        // On the home page, with Lao State Fuel named as the source.
        $panel = view('partials.market_prices')->render();
        $this->assertStringContainsString('34,340', $panel);
        $this->assertStringContainsString('<a href="'.LaoStateFuel::PAGE.'" target="_blank" rel="noopener">Lao State Fuel</a>', $panel);
        app()->setLocale('lo');
        $this->assertSame('ລັດວິສາຫະກິດນ້ຳມັນເຊື້ອໄຟລາວ', FuelPrices::sourceName(LaoStateFuel::PAGE));
        $this->assertSame('ແຈ້ງການ', FuelPrices::sourceName('https://www.dit.moic.gov.la/uploads/oil/oil_20261008071348.pdf'));

        // Next hour: the same prices, nothing added.
        $this->artisan('fuel-prices:check')->expectsOutput('No new fuel prices: those of 26 Nov 2026 are already in.')->assertExitCode(0);
        $this->assertCount(1, $this->fuelEntries());
    }

    public function test_the_change_since_the_prices_before(): void
    {
        $this->enter('2026-11-12', 32330, 37360, 32400);

        LaoStateFuel::check();

        $prices = FuelPrices::current();
        $this->assertSame(['2026-11-26', '2026-11-12'], [$prices['date']->toDateString(), $prices['since']->toDateString()]);
        $this->assertSame([-2770, -3020, -2880], array_column($prices['items'], 'change'));
    }

    public function test_a_price_that_looks_wrong_waits_as_a_draft_and_the_team_is_told(): void
    {
        $this->enter('2026-11-12', 32330, 37360, 32400);
        $this->answer['d_price'] = '2,952';

        $this->assertSame(
            'Fuel prices of 26 Nov 2026 (super 34,340, regular 29,560, diesel 2,952 kip) saved as a draft for the team to check: '
                .'the diesel price went from 32,400 to 2,952, more than 40% in one go.',
            LaoStateFuel::check(),
        );

        $draft = $this->fuelEntries()->last();
        $this->assertSame(['2026-11-26', false, 2952], [$draft->date()->toDateString(), $draft->published(), $draft->get('diesel')]);
        $this->assertStringContainsString('Not published, because the diesel price went from 32,400 to 2,952', $draft->get('import_note'));
        // The home page keeps the prices before until the team publishes it.
        $this->assertSame('2026-11-12', FuelPrices::current()['date']->toDateString());
        Mail::assertSent(TeamNotice::class, fn (TeamNotice $mail) => $mail->hasTo('team@example.com')
            && $mail->subjectLine === 'Fuel prices to check: Vientiane Capital, 26 Nov 2026'
            && str_contains($mail->lines[0], 'the diesel price went from 32,400 to 2,952')
            && $mail->url === $draft->editUrl());

        // Next hour: not added (or emailed about) again.
        $this->assertSame('No new fuel prices: those of 26 Nov 2026 are already in.', LaoStateFuel::check());
        Mail::assertSentCount(1);
    }

    public function test_prices_older_than_the_latest_are_left_alone(): void
    {
        // The team added a government announcement their page doesn't have yet.
        $this->enter('2026-12-03', 30000, 35000, 30000);

        $this->assertSame(
            "No new fuel prices: Lao State Fuel's of 26 Nov 2026 are older than the latest in Fuel prices (3 Dec 2026).",
            LaoStateFuel::check(),
        );
        $this->assertCount(1, $this->fuelEntries());
    }

    public function test_what_keeps_prices_from_going_live(): void
    {
        $prices = ['date' => now()->toImmutable()->addDays(10)->startOfDay(), 'regular' => 295, 'super' => 34340, 'diesel' => 29520];

        $this->assertSame([
            'their date (16 Dec 2026) is far ahead',
            'the regular price (295) doesn\'t look like kip a litre',
        ], LaoStateFuel::problems($prices, null));

        $prices = ['date' => now()->toImmutable()->addDay()->startOfDay(), 'regular' => 29560, 'super' => 34340, 'diesel' => 29520];
        $this->assertSame([], LaoStateFuel::problems($prices, null));
    }

    public function test_an_unexpected_answer_saves_nothing(): void
    {
        $messages = [];
        foreach ([
            [500, $this->answer],
            [200, '<!DOCTYPE html><html>Redirecting…</html>'],
            [200, [...$this->answer, 'province' => 'Bolikhamxai']],
            [200, [...$this->answer, 'date' => '31/02/2026']],
            [200, [...$this->answer, 'gspe_price' => 'n/a']],
        ] as [$this->status, $this->answer]) {
            try {
                LaoStateFuel::check();
            } catch (RuntimeException $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertSame([
            'Lao State Fuel answered 500',
            'unexpected answer from Lao State Fuel',
            'unexpected answer from Lao State Fuel',
            'no date in Lao State Fuel\'s answer',
            'a price in Lao State Fuel\'s answer isn\'t a number',
        ], $messages);
        $this->assertCount(0, $this->fuelEntries());

        $this->status = 503;
        $this->artisan('fuel-prices:check')
            ->expectsOutput('Could not get the fuel prices from Lao State Fuel: Lao State Fuel answered 503')
            ->assertExitCode(1);
    }

    public function test_the_check_runs_every_hour(): void
    {
        Artisan::call('schedule:list');

        $this->assertMatchesRegularExpression('#17\s+\*\s+\*\s+\*\s+\*\s+php artisan fuel-prices:check#', Artisan::output());
    }
}
