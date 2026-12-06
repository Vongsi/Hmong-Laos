<?php

namespace Tests\Feature;

use App\Livewire\MemberPosts;
use App\Mail\TeamNotice;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Tests\TestCase;

/**
 * Members translating what they shared, before the team reviews it (App\Livewire\MemberPosts::translate): into the
 * copy each language has of it, which shows the original's text until it has its own (App\Tags\Translation).
 */
class MemberTranslationsTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('assets', ['url' => '/assets']);
        Mail::fake();
        GlobalSet::findByHandle('shop')->in('hm')->set('notify_email', 'team@example.org')->save();
        $this->member = User::create(['name' => 'Ntxawg Vaj', 'email' => 'ntxawg@example.com', 'password' => 'secret-pass']);
        $this->actingAs($this->member);
    }

    /** The entry as saved, read again (as a new request would). */
    private static function fresh(string $id)
    {
        Blink::flush();

        return Entry::find($id);
    }

    private function original(string $collection)
    {
        Blink::flush();

        return Entry::query()->where('collection', $collection)->get()->first(fn ($entry) => ! $entry->hasOrigin());
    }

    /** A photo added to the text in the open form, and the address the editor puts in it. */
    private static function textPhoto($share): string
    {
        $share->set('textPhoto', UploadedFile::fake()->image('photo.jpg', 800, 600))->call('storeTextPhoto')->assertHasNoErrors();

        return '/assets/'.collect($share->get('textUploads'))->last();
    }

    public function test_a_member_translates_their_post_before_review_and_can_take_it_out_again(): void
    {
        $share = Livewire::test(MemberPosts::class)->call('create', 'post')
            ->set('title', 'Peb lub zos')->set('summary', 'Ib lub zos zoo nkauj')->set('body', '<p>Zoo nkauj heev.</p>')->call('save')->assertHasNoErrors();
        $post = $this->original('posts');

        // My posts: both other languages, not translated yet.
        $share->assertSee(__('site.contribute.translations'))
            ->assertSeeHtml('aria-label="'.__('site.contribute.translate_into', ['language' => 'English']).'"')
            ->assertSeeHtml('aria-label="'.__('site.contribute.translate_into', ['language' => 'Lao']).'"');

        // The form: empty boxes under the original's text, and the text to write over.
        $share->call('translate', $post->id(), 'en')
            ->assertSet('mode', 'translate')->assertSet('title', '')->assertSet('summary', '')
            ->assertSee('Peb lub zos')->assertSee('Ib lub zos zoo nkauj')->assertSee(__('site.contribute.translate_heading', ['language' => 'English']))
            ->assertDontSee(__('site.contribute.translate_remove'));
        $this->assertStringContainsString('Zoo nkauj heev.', $share->get('body'));

        $share->set('title', '')->call('saveTranslation')->assertHasErrors('title');
        $share->set('title', 'Our village')->set('summary', '')->set('body', '<p>Very beautiful.</p>')->call('saveTranslation')
            ->assertHasNoErrors()->assertSet('mode', 'list')->assertSee(__('site.contribute.translation_saved'))
            ->assertSeeHtml('aria-label="'.__('site.contribute.translate_change', ['language' => 'English']).'"');

        $english = self::fresh($post->in('en')->id());
        $this->assertSame('Our village', $english->value('title'));
        $this->assertSame('Ib lub zos zoo nkauj', $english->value('excerpt'), 'an empty box shows the original');
        $this->assertSame('<p>Very beautiful.</p>', RichText::toHtml($english->value('content')));
        $this->assertFalse($english->published());
        $this->assertSame([], self::fresh($post->in('lo')->id())->data()->except('updated_at')->all(), 'Lao untouched');
        Mail::assertSent(TeamNotice::class, fn (TeamNotice $mail) => $mail->subjectLine === 'News post translated into English by the member, ready to review: Our village'
            && in_array('Translation of: Peb lub zos (Hmong)', $mail->lines, true) && $mail->url === $english->editUrl());

        // Published by the team: the English page is theirs, the Lao one still says it isn't translated.
        self::fresh($post->id())->published(true)->save();
        Blink::flush();
        $page = $this->get(self::fresh($english->id())->url())->assertOk();
        $page->assertSee('Our village')->assertSee('Very beautiful.')->assertDontSee('translation-note');
        $this->get(self::fresh($post->in('lo')->id())->url())->assertOk()->assertSee('translation-note');
    }

    public function test_taking_a_translation_out_shows_the_original_again(): void
    {
        $share = Livewire::test(MemberPosts::class)->call('create', 'post')
            ->set('title', 'Peb lub zos')->set('body', '<p>Zoo nkauj heev.</p>')->call('save');
        $post = $this->original('posts');
        $share->call('translate', $post->id(), 'lo')->set('title', 'ບ້ານຂອງພວກເຮົາ')->set('body', '<p>ງາມຫຼາຍ.</p>')->call('saveTranslation');

        // Opened again: what they wrote.
        $share->call('translate', $post->id(), 'lo')->assertSet('title', 'ບ້ານຂອງພວກເຮົາ')->assertSee(__('site.contribute.translate_remove'));
        $this->assertStringContainsString('ງາມຫຼາຍ.', $share->get('body'));

        $share->call('removeTranslation')->assertSet('mode', 'list')->assertSee(__('site.contribute.translation_removed'));
        $lao = self::fresh($post->in('lo')->id());
        $this->assertSame([], $lao->data()->except('updated_at')->all());
        $this->assertSame('Peb lub zos', $lao->value('title'));
    }

    public function test_photos_in_a_translation(): void
    {
        $share = Livewire::test(MemberPosts::class)->call('create', 'post')->set('title', 'Peb lub zos');
        $first = self::textPhoto($share);
        $share->set('body', '<p>Zoo nkauj heev.</p><p><img src="'.$first.'"></p>')->call('save')->assertHasNoErrors();
        $post = $this->original('posts');
        $firstPath = RichText::imagePaths($post->get('content'))[0];

        // The translation keeps the original's photo and adds one of its own.
        $share->call('translate', $post->id(), 'en');
        $this->assertStringContainsString($first, $share->get('body'));
        $second = self::textPhoto($share);
        $share->set('title', 'Our village')->set('body', '<p>Very beautiful.</p><p><img src="'.$first.'"></p><p><img src="'.$second.'"></p>')
            ->call('saveTranslation')->assertHasNoErrors();
        $english = self::fresh($post->in('en')->id());
        $this->assertCount(2, RichText::imagePaths($english->get('content')));
        $secondPath = RichText::imagePaths($english->get('content'))[1];

        // Taken out of the original, the photo stays: the translation shows it.
        $share->call('edit', $post->id())->set('body', '<p>Zoo nkauj heev.</p>')->call('save')->assertHasNoErrors();
        Storage::disk('assets')->assertExists($firstPath);

        // A photo uploaded in the translation form but not used is deleted on cancel.
        $share->call('translate', $post->id(), 'en');
        $unused = self::textPhoto($share);
        $share->call('cancel');
        Storage::disk('assets')->assertMissing(substr($unused, strlen('/assets/')));
        Storage::disk('assets')->assertExists($secondPath);

        // Translation taken out: nothing shows them any more.
        $share->call('translate', $post->id(), 'en')->call('removeTranslation');
        Storage::disk('assets')->assertMissing($firstPath);
        Storage::disk('assets')->assertMissing($secondPath);
    }

    public function test_withdrawing_deletes_the_photos_of_its_translations_too(): void
    {
        $share = Livewire::test(MemberPosts::class)->call('create', 'event')
            ->set('title', 'Noj peb caug')->set('starts', now()->addWeek()->format('Y-m-d\TH:i'))->set('venue', 'Phonsavan')->call('save')->assertHasNoErrors();
        $event = $this->original('events');
        $share->call('translate', $event->id(), 'lo');
        $photo = self::textPhoto($share);
        $share->set('title', 'ບຸນປີໃໝ່')->set('body', '<p><img src="'.$photo.'"></p><p>ມາຮ່ວມ</p>')->call('saveTranslation')->assertHasNoErrors();
        $path = substr($photo, strlen('/assets/'));
        Storage::disk('assets')->assertExists($path);

        $share->call('withdraw', $event->id());
        Storage::disk('assets')->assertMissing($path);
        $this->assertSame(0, Entry::query()->where('collection', 'events')->count());
    }

    public function test_an_event_translates_its_place_and_fee_and_untouched_text_keeps_following_the_original(): void
    {
        $share = Livewire::test(MemberPosts::class)->call('create', 'event')
            ->set('title', 'Noj peb caug')->set('starts', now()->addWeek()->format('Y-m-d\TH:i'))->set('venue', 'Tshav pob Phonsavan')
            ->set('fee', 'Dawb')->set('body', '<p>Tuaj koom.</p>')->call('save')->assertHasNoErrors();
        $event = $this->original('events');

        $share->call('translate', $event->id(), 'en')->assertSee('Tshav pob Phonsavan')->assertSee('Dawb')
            ->set('title', 'New Year')->set('venue', 'Phonsavan stadium')->set('fee', 'Free')->call('saveTranslation')->assertHasNoErrors();

        $english = self::fresh($event->in('en')->id());
        $this->assertSame(['title' => 'New Year', 'venue' => 'Phonsavan stadium', 'entry_fee' => 'Free'], $english->data()->only(['title', 'venue', 'entry_fee', 'content'])->all());

        // The member changes the original's text: the English page follows it until its text is translated.
        $share->call('edit', $event->id())->set('body', '<p>Tuaj koom nrog peb.</p>')->call('save')->assertHasNoErrors();
        $this->assertSame('<p>Tuaj koom nrog peb.</p>', RichText::toHtml(self::fresh($event->in('en')->id())->value('content')));
    }

    public function test_a_story_translates_its_questions_and_answers_one_by_one(): void
    {
        $share = Livewire::test(MemberPosts::class)->call('create', 'story')
            ->set('title', 'Tus kws qhia ntawv')->set('person', 'Paj Ntaub')->set('role', 'Xib fwb, Luang Prabang')
            ->set('qa', [['question' => 'Koj pib li cas?', 'answer' => 'Kuv pib xyoo 2010.'], ['question' => 'Vim li cas?', 'answer' => 'Kuv nyiam menyuam.']])
            ->call('save')->assertHasNoErrors();
        $story = $this->original('interviews');

        $share->call('translate', $story->id(), 'en')->assertSee('Koj pib li cas?')->assertSee('Kuv nyiam menyuam.');
        $rows = $share->get('qa');
        $this->assertCount(2, $rows);
        $this->assertSame(['', ''], [$rows[0]['question'], $rows[1]['answer']]);

        $share->set('title', 'The teacher')->set('qa.0.question', 'How did you start?')->call('saveTranslation')->assertHasErrors('qa.0');
        $share->set('qa.0.answer', 'I started in 2010.')->set('role', 'Teacher, Luang Prabang')->call('saveTranslation')->assertHasNoErrors();

        $english = self::fresh($story->in('en')->id());
        $this->assertSame('Teacher, Luang Prabang', $english->value('person_role'));
        $this->assertSame([['How did you start?', 'I started in 2010.'], ['Vim li cas?', 'Kuv nyiam menyuam.']],
            collect($english->value('qa'))->map(fn ($row) => [$row['question'], $row['answer']])->all());

        // Opened again: the translated row is filled in, the other still empty.
        $rows = $share->call('translate', $story->id(), 'en')->get('qa');
        $this->assertSame(['How did you start?', ''], [$rows[0]['question'], $rows[1]['question']]);
    }

    public function test_without_a_translation_a_post_is_on_every_language_page_in_its_own_language(): void
    {
        // Written on the Lao site, in Lao, and not translated.
        Site::setCurrent('lo');
        Livewire::test(MemberPosts::class)->call('create', 'post')
            ->set('title', 'ບຸນປີໃໝ່ຂອງບ້ານເຮົາ')->set('body', '<p>ທຸກຄົນມາຮ່ວມງານ.</p>')->call('save')->assertHasNoErrors();
        $post = $this->original('posts');
        $this->assertSame('lo', $post->locale());
        // Pages are then in the language of their address again.
        Site::setCurrent(null);

        // The team publishes it: the Hmong and English pages and feeds show it in Lao, saying it isn't translated.
        self::fresh($post->id())->published(true)->save();
        Blink::flush();
        $this->get(self::fresh($post->in('en')->id())->url())->assertOk()
            ->assertSee('ບຸນປີໃໝ່ຂອງບ້ານເຮົາ')->assertSee('ທຸກຄົນມາຮ່ວມງານ.')
            ->assertSee('Not translated into English yet, so it is shown in Lao.');
        $this->get(self::fresh($post->in('hm')->id())->url())->assertOk()
            ->assertSee('ບຸນປີໃໝ່ຂອງບ້ານເຮົາ')->assertSee('ທຸກຄົນມາຮ່ວມງານ.')->assertSee('translation-note');
        $this->makeFeedPage();
        $this->get('/en/feed')->assertOk()->assertSee('ບຸນປີໃໝ່ຂອງບ້ານເຮົາ');
        $this->get('/feed')->assertOk()->assertSee('ບຸນປີໃໝ່ຂອງບ້ານເຮົາ');
        // On the Lao page it is the original, with no note.
        $this->get(self::fresh($post->id())->url())->assertOk()->assertSee('ບຸນປີໃໝ່ຂອງບ້ານເຮົາ')->assertDontSee('translation-note');
    }

    /** The Feed page (a page with the posts/index template, after the home page), in every language. */
    private function makeFeedPage(): void
    {
        $pages = Collection::findByHandle('pages')->structure();
        $trees = [];
        foreach (['home' => 'home', 'feed' => 'posts/index'] as $slug => $template) {
            $page = Entry::make()->collection('pages')->locale('hm')->slug($slug)->data(['title' => ucfirst($slug), 'template' => $template]);
            $page->save();
            Blink::flush();
            foreach (['hm', 'lo', 'en'] as $site) {
                $copy = $site === 'hm' ? $page : ($page->in($site) ?? tap($page->makeLocalization($site))->save());
                $trees[$site][] = ['entry' => $copy->id()];
            }
        }
        foreach ($trees as $site => $tree) {
            $pages->in($site)->tree($tree)->save();
        }
        Blink::flush();
    }

    public function test_only_their_own_drafts_into_another_language(): void
    {
        Livewire::test(MemberPosts::class)->call('create', 'post')->set('title', 'Peb lub zos')->set('body', '<p>Zoo nkauj.</p>')->call('save');
        $post = $this->original('posts');

        Livewire::test(MemberPosts::class)->call('translate', $post->id(), 'hm')->assertNotFound();
        Livewire::test(MemberPosts::class)->call('translate', $post->id(), 'fr')->assertNotFound();
        Livewire::test(MemberPosts::class)->call('translate', $post->in('en')->id(), 'lo')->assertForbidden();
        Livewire::test(MemberPosts::class)->call('saveTranslation')->assertForbidden();

        $this->actingAs(User::create(['name' => 'Lwm tus', 'email' => 'lwm@example.com', 'password' => 'secret-pass']));
        Livewire::test(MemberPosts::class)->call('translate', $post->id(), 'en')->assertForbidden();

        // Once the team has published it, translations are theirs to change (as the rest is).
        $this->actingAs($this->member);
        self::fresh($post->id())->published(true)->save();
        Livewire::test(MemberPosts::class)->assertDontSee(__('site.contribute.translations'))
            ->call('translate', $post->id(), 'en')->assertForbidden();
    }
}
