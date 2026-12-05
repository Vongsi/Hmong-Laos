<?php

namespace Tests\Feature;

use App\Livewire\MySaved;
use App\Livewire\SaveButton;
use App\Models\SavedEntry;
use App\Models\User;
use App\Support\Saved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Tests\TestCase;

/**
 * Save for later (App\Support\Saved): the ☆ on posts, events, stories and products, one save for all of an entry's
 * language pages, and the member's Saved list on My account and /account/saved.
 */
class SavedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-05 12:00:00');
    }

    private function member(): User
    {
        return User::create(['name' => 'Ntxawg Vaj', 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
    }

    /** An original in Hmong, with its Lao and English copies (the collections propagate). */
    private function entry(string $collection, array $data, bool $published = true)
    {
        $entry = Entry::make()->collection($collection)->locale('hm')->slug($collection.'-'.uniqid())->published($published)->data($data);
        if ($collection !== 'events') {
            $entry->date(now()->subDay());
        }
        $entry->save();
        Blink::flush();

        return Entry::find($entry->id());
    }

    public function test_saving_on_a_lao_page_saves_the_post_for_every_language_and_tapping_again_unsaves(): void
    {
        $user = $this->member();
        $post = $this->entry('posts', ['title' => 'Noj peb caug']);
        $lao = $post->in('lo');

        Livewire::actingAs($user)->test(SaveButton::class, ['entryId' => $lao->id()])
            ->assertSee(__('site.saved.save'))
            ->call('toggle')
            ->assertDispatched('entry-saved', id: $post->id(), url: $lao->url(), saved: true, user: $user->id)
            ->assertSee(__('site.saved.saved'));

        $this->assertSame([$post->id()], SavedEntry::where('user_id', $user->id)->pluck('entry_id')->all());
        Livewire::actingAs($user)->test(SaveButton::class, ['entryId' => $post->in('en')->id()])
            ->assertSee(__('site.saved.saved'))
            ->call('toggle')
            ->assertDispatched('entry-saved', id: $post->id(), saved: false);
        $this->assertSame(0, SavedEntry::count());
    }

    public function test_visitors_are_asked_to_join_first(): void
    {
        $post = $this->entry('posts', ['title' => 'Noj peb caug']);
        Site::setCurrent('lo');

        Livewire::test(SaveButton::class, ['entryId' => $post->in('lo')->id()])
            ->call('toggle')
            ->assertRedirect(url('/lo/join'));
        $this->assertSame(0, SavedEntry::count());
    }

    public function test_the_saved_list_shows_each_kind_in_the_pages_language_newest_first(): void
    {
        $user = $this->member();
        $post = $this->entry('posts', ['title' => 'Noj peb caug']);
        $ended = $this->entry('events', ['title' => 'Kev ua si', 'start_date' => '2026-11-01 02:00', 'venue' => 'Phonsavan']);
        $coming = $this->entry('events', ['title' => 'Ntawv xov', 'start_date' => '2026-12-20 02:00']);
        $story = $this->entry('interviews', ['title' => 'Kuv zaj dab neeg', 'person_name' => 'Nkauj Ntxhi']);
        $soldOut = $this->entry('products', ['title' => 'Paj ntaub', 'price' => 150000, 'stock' => 0]);
        $draft = $this->entry('posts', ['title' => 'Tseem tsis tau'], published: false);
        foreach ([$post, $ended, $coming, $story, $soldOut, $draft] as $i => $entry) {
            $this->travel(1)->minutes();
            Saved::toggle($user->id, $entry->id());
        }
        $lao = $post->in('lo');
        $lao->data($lao->data()->merge(['title' => 'ກິນເຂົ້າໃໝ່']))->save();
        Blink::flush();
        Site::setCurrent('lo');

        $list = Livewire::actingAs($user)->test(MySaved::class, ['mode' => 'all']);
        $rows = collect($list->viewData('rows'));

        // The draft isn't on the site: not listed.
        $this->assertSame([$soldOut->id(), $story->id(), $coming->id(), $ended->id(), $post->id()], $rows->pluck('id')->all());
        $this->assertSame(5, $list->viewData('count'));
        $byId = $rows->keyBy('id');
        $this->assertSame('ກິນເຂົ້າໃໝ່', $byId[$post->id()]['title']);
        $this->assertSame($post->in('lo')->url(), $byId[$post->id()]['url']);
        $this->assertSame([__('site.saved.ended'), 'grey'], [$byId[$ended->id()]['badge'], $byId[$ended->id()]['tone']]);
        $this->assertStringContainsString('Phonsavan', $byId[$ended->id()]['meta']);
        $this->assertSame([__('site.saved.types.events'), 'green'], [$byId[$coming->id()]['badge'], $byId[$coming->id()]['tone']]);
        $this->assertSame('Nkauj Ntxhi', $byId[$story->id()]['meta']);
        $this->assertSame([__('site.shop.sold_out'), 'grey'], [$byId[$soldOut->id()]['badge'], $byId[$soldOut->id()]['tone']]);

        // The device keeps the newest ones to read offline, at their Lao address.
        $offline = $list->viewData('offline');
        $this->assertSame($user->id, $offline['user']);
        $this->assertSame([$soldOut->id(), $soldOut->in('lo')->url()], [$offline['items'][0]['id'], $offline['items'][0]['url']]);
        $list->assertSee('data-saved-offline', false)->assertSee('data-offline-mark', false);
    }

    public function test_my_account_shows_the_latest_five_and_counts_them_all(): void
    {
        $user = $this->member();
        foreach (range(1, 7) as $i) {
            $this->travel(1)->minutes();
            Saved::toggle($user->id, $this->entry('posts', ['title' => 'Post '.$i])->id());
        }

        $overview = Livewire::actingAs($user)->test(MySaved::class)
            ->assertViewHas('count', 7)
            ->assertSee(__('site.auth.see_all', ['count' => 7]));
        $this->assertSame(['Post 7', 'Post 6', 'Post 5', 'Post 4', 'Post 3'], collect($overview->viewData('rows'))->pluck('title')->all());

        Livewire::actingAs($this->member())->test(MySaved::class)->assertSee(__('site.saved.empty'));
    }

    public function test_deleting_the_entry_or_the_member_removes_their_saves(): void
    {
        $user = $this->member();
        $post = $this->entry('posts', ['title' => 'Noj peb caug']);
        $product = $this->entry('products', ['title' => 'Paj ntaub', 'price' => 150000]);
        Saved::toggle($user->id, $post->id());
        Saved::toggle($user->id, $product->id());

        // As the control panel does: its language copies, then the original.
        $post->deleteDescendants();
        $post->delete();
        $this->assertSame([$product->id()], SavedEntry::pluck('entry_id')->all());

        $user->delete();
        $this->assertSame(0, SavedEntry::count());
    }

    public function test_saving_more_than_the_most_kept_forgets_the_oldest(): void
    {
        $user = $this->member();
        $now = now();
        SavedEntry::insert(collect(range(1, Saved::MAX))->map(fn ($i) => [
            'user_id' => $user->id, 'entry_id' => 'old-'.$i, 'created_at' => $now->copy()->subMinutes(Saved::MAX - $i + 1), 'updated_at' => $now,
        ])->all());

        Saved::toggle($user->id, 'newest');

        $this->assertSame(Saved::MAX, SavedEntry::where('user_id', $user->id)->count());
        $this->assertFalse(SavedEntry::where('entry_id', 'old-1')->exists());
        $this->assertTrue(SavedEntry::where('entry_id', 'newest')->exists());
    }

    public function test_the_saved_page_opens_in_each_language(): void
    {
        $user = $this->member();

        $this->actingAs($user)->get('/lo/account/saved')->assertOk()->assertSee(trans('site.saved.title', [], 'lo'));
        $this->actingAs($user)->get('/en/account/saved')->assertOk()->assertSee(trans('site.saved.empty', [], 'en'));
    }
}
