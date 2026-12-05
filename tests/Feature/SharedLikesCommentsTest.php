<?php

namespace Tests\Feature;

use App\Livewire\Comments;
use App\Livewire\LikeButton;
use App\Models\Comment;
use App\Models\Like;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Tests\TestCase;

/** A post's Hmong, Lao and English pages share one count of likes and one conversation. */
class SharedLikesCommentsTest extends TestCase
{
    use RefreshDatabase;

    private EntryContract $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->post = Entry::make()->collection('posts')->locale('hm')->slug('shared-'.uniqid())->published(true)
            ->data(['title' => 'Noj Peb Caug']);
        $this->post->save();
    }

    /** The post's page in a language, as a new request loads it. */
    private function page(string $site): EntryContract
    {
        Blink::flush();

        return Entry::find($this->post->id())->in($site);
    }

    private function member(): User
    {
        return User::create(['name' => 'Member '.uniqid(), 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
    }

    public function test_a_like_on_any_language_page_counts_for_the_post(): void
    {
        [$first, $second] = [$this->member(), $this->member()];

        Livewire::actingAs($first)->test(LikeButton::class, ['entryId' => $this->page('lo')->id()])->call('toggle');
        Livewire::actingAs($second)->test(LikeButton::class, ['entryId' => $this->page('en')->id()])
            ->assertViewHas('count', 1)
            ->assertViewHas('liked', false)
            ->call('toggle')
            ->assertViewHas('count', 2);
        Livewire::actingAs($first)->test(LikeButton::class, ['entryId' => $this->post->id()])
            ->assertViewHas('liked', true)
            ->call('toggle')
            ->assertViewHas('count', 1);

        $this->assertSame([$this->post->id()], Like::distinct()->pluck('entry_id')->all());
    }

    public function test_comments_from_every_language_page_show_on_each(): void
    {
        [$lao, $hmong] = [$this->member(), $this->member()];

        Livewire::actingAs($lao)->test(Comments::class, ['entryId' => $this->page('lo')->id()])
            ->assertSeeHtml('data-live-comments="'.$this->post->id().'"')
            ->set('body', 'ງານບຸນນີ້ມ່ວນຫຼາຍ')
            ->call('post')
            ->assertDispatched('comment-posted', entryId: $this->post->id());
        $comment = Comment::sole();

        Livewire::actingAs($hmong)->test(Comments::class, ['entryId' => $this->post->id()])
            ->assertSee('ງານບຸນນີ້ມ່ວນຫຼາຍ')
            ->call('startReply', $comment->id)
            ->set('body', 'Zoo siab kawg')
            ->call('post');

        Livewire::actingAs($lao)->test(Comments::class, ['entryId' => $this->page('en')->id()])
            ->assertViewHas('count', 2)
            ->assertSee('Zoo siab kawg')
            ->call('delete', $comment->id)
            ->assertViewHas('count', 0);
    }

    public function test_migration_moves_likes_and_comments_to_the_original(): void
    {
        $lao = $this->page('lo')->id();
        $english = $this->page('en')->id();
        [$both, $englishOnly, $hmongOnly] = [$this->member(), $this->member(), $this->member()];
        $at = ['created_at' => now(), 'updated_at' => now()];
        DB::table('likes')->insert([
            ['entry_id' => $lao, 'user_id' => $both->id] + $at,
            ['entry_id' => $this->post->id(), 'user_id' => $both->id] + $at,
            ['entry_id' => $english, 'user_id' => $englishOnly->id] + $at,
            ['entry_id' => $this->post->id(), 'user_id' => $hmongOnly->id] + $at,
        ]);
        $question = Comment::create(['entry_id' => $lao, 'user_id' => $both->id, 'body' => 'Pib thaum twg?']);
        $answer = Comment::create(['entry_id' => $lao, 'user_id' => $hmongOnly->id, 'parent_id' => $question->id, 'body' => 'Yim teev.']);
        $other = Comment::create(['entry_id' => $this->post->id(), 'user_id' => $englishOnly->id, 'body' => 'See you there']);

        (require database_path('migrations/2026_12_05_140000_combine_likes_and_comments_across_languages.php'))->up();

        $this->assertSame(3, Like::where('entry_id', $this->post->id())->count());
        $this->assertSame(3, Like::count());
        $this->assertSame([$this->post->id()], Comment::distinct()->pluck('entry_id')->all());
        $this->assertSame($question->id, $answer->fresh()->parent_id);
        $this->assertSame('See you there', $other->fresh()->body);
    }
}
