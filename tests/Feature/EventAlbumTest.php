<?php

namespace Tests\Feature;

use App\Livewire\EventAlbum;
use App\Livewire\MemberPosts;
use App\Mail\TeamNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Statamic\Facades\Asset;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Tests\TestCase;

/**
 * Photo albums of events (App\Livewire\EventAlbum): the team's in the control panel, and the member who posted the
 * event adds theirs from the Share page once it is published and has started; the event page shows them all.
 */
class EventAlbumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-06 12:00:00');
        Storage::fake('assets', ['url' => '/assets']);
        Mail::fake();
        GlobalSet::findByHandle('shop')->in('hm')->set('notify_email', 'team@example.org')->save();
    }

    private function member(string $name = 'Ntxawg Vaj'): User
    {
        return User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
    }

    /** An event the member posted, in Hmong with its Lao and English copies. */
    private function event(User $poster, string $start = '2026-12-05 02:00', bool $published = true, array $album = [])
    {
        $entry = Entry::make()->collection('events')->locale('hm')->slug('noj-peb-caug-'.uniqid())->published($published)
            ->data(array_filter(['title' => 'Noj peb caug', 'start_date' => $start, 'submitted_by' => [(string) $poster->id], 'album' => $album ?: null]));
        $entry->save();
        Blink::flush();

        return Entry::find($entry->id());
    }

    private function photos(int $count): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("photo-$i.jpg", 800, 600), range(1, $count));
    }

    public function test_the_poster_adds_photos_that_show_straight_away_and_the_team_hears_of_them(): void
    {
        $poster = $this->member();
        // As the team adds one in the control panel.
        Asset::make()->container('assets')->path('event-albums/team.jpg')->upload(UploadedFile::fake()->image('team.jpg', 800, 600));
        $event = $this->event($poster, album: ['event-albums/team.jpg']);

        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $event->id(), 'site' => 'lo'])
            ->set('uploads', $this->photos(2))
            ->assertHasNoErrors()
            ->assertSet('added', 2)
            ->assertSee(trans_choice('site.album.added', 2, ['count' => 2]));

        $album = Entry::find($event->id())->get('album');
        $this->assertCount(3, $album);
        $this->assertSame('event-albums/team.jpg', $album[0]);
        $this->assertStringStartsWith('event-albums/members/'.$poster->id.'/', $album[1]);
        Storage::disk('assets')->assertExists($album[1]);
        Mail::assertSent(TeamNotice::class, fn (TeamNotice $mail) => $mail->subjectLine === '2 photos added to the event album: Noj peb caug'
            && str_contains(implode("\n", $mail->lines), 'on the website already'));

        // On the event page, in every language: the team's photo and theirs, each opening the viewer.
        $page = $this->get(Entry::find($event->id())->in('lo')->url())->assertOk()->getContent();
        $this->assertStringContainsString('class="panel album"', $page);
        preg_match('/class="album-grid">(.*?)<\/div>/s', $page, $grid);
        $this->assertSame(3, preg_match_all('/<img src="[^"]*\/img\/asset\/[^"]+" data-full="[^"]*\/img\/asset\/[^"]+mark=[^"]+"/', $grid[1]));
        $this->assertStringContainsString(trans_choice('site.album.photos', 3, ['count' => 3], 'lo'), $page);
    }

    public function test_the_poster_removes_only_their_own_photos(): void
    {
        $poster = $this->member();
        $event = $this->event($poster, album: ['event-albums/team.jpg']);
        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $event->id(), 'site' => 'hm'])->set('uploads', $this->photos(1));
        $mine = Entry::find($event->id())->get('album')[1];

        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $event->id(), 'site' => 'hm'])->call('remove', 'event-albums/team.jpg')->assertForbidden();
        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $event->id(), 'site' => 'hm'])->call('remove', $mine)->assertOk();

        $this->assertSame(['event-albums/team.jpg'], Entry::find($event->id())->get('album'));
        Storage::disk('assets')->assertMissing($mine);
    }

    public function test_only_the_poster_of_a_published_event_that_has_started(): void
    {
        $poster = $this->member();

        Livewire::actingAs($this->member('Lwm tus'))->test(EventAlbum::class, ['entryId' => $this->event($poster)->id(), 'site' => 'hm'])->assertForbidden();
        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $this->event($poster, published: false)->id(), 'site' => 'hm'])->assertForbidden();
        $coming = $this->event($poster, start: '2026-12-20 02:00');
        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $coming->id(), 'site' => 'hm'])->assertForbidden();
        // Not the language copies either: the album belongs to the original.
        Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $this->event($poster)->in('lo')->id(), 'site' => 'lo'])->assertForbidden();

        // On their Share page: the album opens for the event that has started, and says when for the other one.
        $started = $this->event($poster);
        Livewire::actingAs($poster)->test(MemberPosts::class)
            ->assertSee(__('site.album.later'))
            ->call('openAlbum', $started->id())
            ->assertSet('mode', 'album')
            ->assertSeeLivewire(EventAlbum::class)
            ->call('closeAlbum')
            ->assertSet('mode', 'list');
        Livewire::actingAs($poster)->test(MemberPosts::class)->call('openAlbum', $coming->id())->assertForbidden();
    }

    public function test_an_album_holds_60_photos_and_20_are_added_at_a_time(): void
    {
        $poster = $this->member();
        $event = $this->event($poster, album: array_map(fn ($i) => "event-albums/team-$i.jpg", range(1, EventAlbum::MAX - 1)));
        $album = Livewire::actingAs($poster)->test(EventAlbum::class, ['entryId' => $event->id(), 'site' => 'hm']);

        $album->set('uploads', $this->photos(EventAlbum::AT_ONCE + 1))->assertHasErrors('uploads');
        $this->assertCount(EventAlbum::MAX - 1, Entry::find($event->id())->get('album'));

        // Room for one more: the first is added, and they're told the album is full.
        $album->set('uploads', $this->photos(2))->assertSet('added', 1)->assertSee(__('site.album.full', ['max' => EventAlbum::MAX]));
        $this->assertCount(EventAlbum::MAX, Entry::find($event->id())->get('album'));
        $album->assertDontSeeHtml('wire:model="uploads"');
    }
}
