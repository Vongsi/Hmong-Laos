<?php

namespace Tests\Feature;

use App\Livewire\EventRsvpBox;
use App\Models\EventRsvp;
use App\Models\User;
use App\Notifications\EventReminderPushed;
use App\Support\EventCalendar;
use App\Support\EventReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Tests\TestCase;

class EventCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 00:00:00');
        config([
            'webpush.vapid.public_key' => 'test-public',
            'webpush.vapid.private_key' => 'test-private',
        ]);
    }

    private function makeEvent(array $data = [], bool $published = true): EntryContract
    {
        $event = Entry::make()->collection('events')->locale('hm')->slug('calendar-test-'.uniqid())->published($published)
            ->data(array_merge([
                'title' => 'Noj Peb Caug',
                'summary' => 'Hmong New Year, with ball tossing.',
                'venue' => 'Vientiane',
                'start_date' => '2026-12-20 01:00',
                'end_date' => '2026-12-20 04:00',
            ], $data));
        $event->save();

        return $event;
    }

    /** The entry as a new request loads it. */
    private function fresh(string $id): EntryContract
    {
        Blink::flush();

        return Entry::find($id);
    }

    private function member(?string $lang = 'hm', bool $subscribed = true): User
    {
        $user = User::create(['name' => 'Member', 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
        $user->forceFill(['preferred_lang' => $lang])->save();
        if ($subscribed) {
            $user->updatePushSubscription('https://push.example.com/'.uniqid(), 'key', 'auth', 'aes128gcm');
        }

        return $user;
    }

    private function going(EntryContract $event, User $user, string $answered = '2026-12-01 00:00:00', string $status = 'going'): EventRsvp
    {
        $rsvp = EventRsvp::create(['entry_id' => $event->id(), 'user_id' => $user->id, 'status' => $status]);
        $rsvp->forceFill(['created_at' => $answered])->save();

        return $rsvp;
    }

    public function test_calendar_file_has_the_event(): void
    {
        $event = $this->makeEvent(['title' => 'Noj Peb Caug, 2026; Vientiane']);

        $response = $this->get(route('events.calendar', $event->id()))->assertOk();

        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="'.$event->slug().'.ics"', $response->headers->get('Content-Disposition'));
        $ics = $response->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
        $this->assertStringEndsWith("END:VEVENT\r\nEND:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString("\r\nUID:{$event->id()}@", $ics);
        $this->assertStringContainsString("\r\nDTSTART:20261220T010000Z\r\n", $ics);
        $this->assertStringContainsString("\r\nDTEND:20261220T040000Z\r\n", $ics);
        $this->assertStringContainsString("\r\nSUMMARY:Noj Peb Caug\\, 2026\\; Vientiane\r\n", $ics);
        $this->assertStringContainsString("\r\nLOCATION:Vientiane\r\n", $ics);
        $this->assertStringContainsString("\r\nURL:{$event->absoluteUrl()}\r\n", $ics);
    }

    public function test_long_lines_are_folded_without_splitting_letters(): void
    {
        $summary = str_repeat('ງານບຸນປີໃໝ່ມົ້ງ ມີການຫຼິ້ນຄີ້, ', 6);
        $event = $this->makeEvent(['summary' => $summary]);

        $ics = EventCalendar::ics($event);

        foreach (explode("\r\n", rtrim($ics, "\r\n")) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertStringContainsString('DESCRIPTION:'.str_replace(',', '\,', trim($summary)).'\n\n'.$event->absoluteUrl()."\r\n", $unfolded);
    }

    public function test_each_language_page_gives_its_own_words_for_the_same_calendar_event(): void
    {
        $event = $this->makeEvent();
        $lao = $this->fresh($event->id())->in('lo');
        $lao->set('title', 'ບຸນປີໃໝ່ມົ້ງ')->save();
        $lao = $this->fresh($lao->id());

        $ics = $this->get(route('events.calendar', $lao->id()))->assertOk()->getContent();

        $this->assertStringContainsString("\r\nSUMMARY:ບຸນປີໃໝ່ມົ້ງ\r\n", $ics);
        $this->assertStringContainsString("\r\nUID:{$event->id()}@", $ics);
        $this->assertStringContainsString("\r\nURL:{$lao->absoluteUrl()}\r\n", $ics);
    }

    public function test_google_link_has_the_event(): void
    {
        $event = $this->makeEvent();

        $url = EventCalendar::googleUrl($event);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://calendar.google.com/calendar/render?', $url);
        $this->assertSame('TEMPLATE', $query['action']);
        $this->assertSame('Noj Peb Caug', $query['text']);
        $this->assertSame('20261220T010000Z/20261220T040000Z', $query['dates']);
        $this->assertSame("Hmong New Year, with ball tossing.\n\n".$event->absoluteUrl(), $query['details']);
        $this->assertSame('Vientiane', $query['location']);
    }

    public function test_event_without_a_proper_end_lasts_two_hours(): void
    {
        $noEnd = $this->makeEvent(['end_date' => null]);
        $endsBefore = $this->makeEvent(['end_date' => '2026-12-19 22:00']);

        foreach ([$noEnd, $endsBefore] as $event) {
            [$start, $end] = EventCalendar::times($event);
            $this->assertSame('2026-12-20 01:00', $start->format('Y-m-d H:i'));
            $this->assertSame('2026-12-20 03:00', $end->format('Y-m-d H:i'));
        }
    }

    public function test_calendar_file_only_for_live_events_with_a_date(): void
    {
        $draft = $this->makeEvent([], false);
        $noDate = $this->makeEvent(['start_date' => null, 'end_date' => null]);
        $post = Entry::make()->collection('posts')->locale('hm')->slug('calendar-post-'.uniqid())->published(true)
            ->data(['title' => 'A post', 'start_date' => '2026-12-20 01:00']);
        $post->save();

        foreach ([$draft->id(), $noDate->id(), $post->id(), 'no-such-entry'] as $id) {
            $this->get(route('events.calendar', $id))->assertNotFound();
        }
    }

    public function test_event_page_offers_add_to_calendar_until_it_ends(): void
    {
        $event = $this->makeEvent();

        $this->get($event->url())->assertOk()
            ->assertSee('Ntxiv rau daim ntawv qhia hnub')
            ->assertSee('https://calendar.google.com/calendar/render?action=TEMPLATE', false)
            ->assertSee(route('events.calendar', $event->id()), false);

        Carbon::setTestNow('2026-12-20 05:00:00');
        $this->get($event->url())->assertOk()
            ->assertDontSee('Ntxiv rau daim ntawv qhia hnub')
            ->assertDontSee(route('events.calendar', $event->id()), false);
    }

    public function test_answers_on_any_language_page_count_for_the_event(): void
    {
        $event = $this->makeEvent(['rsvp_enabled' => true]);
        $lao = $this->fresh($event->id())->in('lo');
        $first = $this->member();
        $second = $this->member('lo');

        Livewire::actingAs($first)->test(EventRsvpBox::class, ['entryId' => $event->id()])->call('respond', 'going');
        Livewire::actingAs($second)->test(EventRsvpBox::class, ['entryId' => $lao->id()])->call('respond', 'going')
            ->assertViewHas('going', 2);

        $this->assertSame([$event->id()], EventRsvp::distinct()->pluck('entry_id')->all());
    }

    public function test_migration_combines_each_members_answers_on_the_original(): void
    {
        $event = $this->makeEvent();
        $lao = $this->fresh($event->id())->in('lo');
        $english = $this->fresh($event->id())->in('en');
        [$both, $laoOnly] = [$this->member(), $this->member()];
        $migration = require database_path('migrations/2026_12_05_120000_combine_event_rsvps_and_add_reminders.php');
        $migration->down();

        DB::table('event_rsvps')->insert([
            ['entry_id' => $event->id(), 'user_id' => $both->id, 'status' => 'interested', 'volunteer' => false, 'created_at' => '2026-12-03 00:00:00', 'updated_at' => '2026-12-03 00:00:00'],
            ['entry_id' => $lao->id(), 'user_id' => $both->id, 'status' => 'going', 'volunteer' => true, 'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00'],
            ['entry_id' => $english->id(), 'user_id' => $both->id, 'status' => 'interested', 'volunteer' => false, 'created_at' => '2026-12-04 00:00:00', 'updated_at' => '2026-12-04 00:00:00'],
            ['entry_id' => $lao->id(), 'user_id' => $laoOnly->id, 'status' => 'interested', 'volunteer' => false, 'created_at' => '2026-12-02 00:00:00', 'updated_at' => '2026-12-02 00:00:00'],
        ]);
        $migration->up();

        $this->assertSame(2, EventRsvp::count());
        $kept = EventRsvp::where('user_id', $both->id)->sole();
        $this->assertSame([$event->id(), 'going', true, '2026-12-01 00:00:00'], [$kept->entry_id, $kept->status, $kept->volunteer, $kept->created_at->format('Y-m-d H:i:s')]);
        $this->assertSame([$event->id(), 'interested'], [EventRsvp::where('user_id', $laoOnly->id)->value('entry_id'), EventRsvp::where('user_id', $laoOnly->id)->value('status')]);
    }

    public function test_reminder_goes_a_day_before_in_each_members_language(): void
    {
        Notification::fake();
        $event = $this->makeEvent(['start_date' => '2026-12-10 23:50', 'end_date' => null]);
        $lao = $this->fresh($event->id())->in('lo');
        $lao->set('title', 'ບຸນປີໃໝ່ມົ້ງ')->save();
        $hmong = $this->member(null);
        $laoMember = $this->member('lo');
        $english = $this->member('en');
        $interested = $this->member();
        $noNotifications = $this->member('hm', false);
        $justDecided = $this->member();
        foreach ([$hmong, $laoMember, $english, $noNotifications] as $member) {
            $this->going($event, $member);
        }
        $this->going($event, $interested, status: 'interested');
        $this->going($event, $justDecided, '2026-12-09 23:55:00');

        $this->assertSame(3, EventReminders::send());
        $this->assertSame(0, EventReminders::send());

        Notification::assertSentTimes(EventReminderPushed::class, 3);
        Notification::assertSentTo($hmong, EventReminderPushed::class, fn ($n) => $n->title === 'Nco ntsoov: Noj Peb Caug'
            && $n->url === $event->absoluteUrl());
        Notification::assertSentTo($laoMember, EventReminderPushed::class, fn ($n) => $n->title === 'ແຈ້ງເຕືອນ: ບຸນປີໃໝ່ມົ້ງ'
            && $n->url === $this->fresh($lao->id())->absoluteUrl());
        Notification::assertSentTo($english, EventReminderPushed::class, fn ($n) => $n->title === 'Reminder: Noj Peb Caug'
            && $n->body === 'Laos time: Fri 11 Dec, 06:50 · Vientiane'
            && $n->ttl === 23 * 3600 + 50 * 60);
        Notification::assertNotSentTo([$interested, $noNotifications, $justDecided], EventReminderPushed::class);
    }

    public function test_no_reminder_before_a_day_ahead_or_for_drafts(): void
    {
        Notification::fake();
        $later = $this->makeEvent(['start_date' => '2026-12-11 00:10']);
        $draft = $this->makeEvent(['start_date' => '2026-12-10 12:00'], false);
        $member = $this->member();
        $this->going($later, $member);
        $this->going($draft, $member);

        $this->assertSame(0, EventReminders::send());

        Notification::assertNothingSent();
        $this->assertSame(2, EventRsvp::whereNull('reminded_at')->count());
    }

    public function test_events_already_started_are_not_reminded(): void
    {
        Notification::fake();
        $started = $this->makeEvent(['start_date' => '2026-12-09 23:00']);
        $this->going($started, $this->member());

        $this->assertSame(0, EventReminders::send());

        Notification::assertNothingSent();
        $this->assertSame(0, EventRsvp::whereNull('reminded_at')->count());
    }

    public function test_postponed_event_is_reminded_again(): void
    {
        Notification::fake();
        $event = $this->makeEvent(['start_date' => '2026-12-10 20:00']);
        $member = $this->member();
        $this->going($event, $member);
        $this->assertSame(1, EventReminders::send());

        $event = $this->fresh($event->id());
        $event->set('start_date', '2026-12-17 20:00')->save();
        $this->assertNull(EventRsvp::sole()->reminded_at);

        $this->assertSame(0, EventReminders::send());
        Carbon::setTestNow('2026-12-16 21:00:00');
        $this->assertSame(1, EventReminders::send());
        Notification::assertSentTimes(EventReminderPushed::class, 2);
    }

    public function test_nothing_is_sent_without_web_push_keys(): void
    {
        Notification::fake();
        config(['webpush.vapid.private_key' => null]);
        $event = $this->makeEvent(['start_date' => '2026-12-10 20:00']);
        $this->going($event, $this->member());

        $this->assertNull(EventReminders::send());

        Notification::assertNothingSent();
        $this->assertNull(EventRsvp::sole()->reminded_at);
    }
}
