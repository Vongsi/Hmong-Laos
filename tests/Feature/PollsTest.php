<?php

namespace Tests\Feature;

use App\Events\PollUpdated;
use App\Livewire\MemberPosts;
use App\Livewire\Poll;
use App\Mail\TeamNotice;
use App\Models\PollVote;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Tests\TestCase;

/**
 * Polls on news posts (App\Support\Polls, App\Livewire\Poll): one vote per member for the original post, on any of
 * its language pages, with results that redraw live; the team adds them in the control panel, members on Share.
 */
class PollsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-06 12:00:00');
        Event::fake([PollUpdated::class]);
    }

    private function member(string $name): User
    {
        return User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
    }

    /** A published news post in Hmong with a poll, its Lao copy translated. */
    private function pollPost(array $poll = [], bool $published = true)
    {
        $post = Entry::make()->collection('posts')->locale('hm')->slug('poll-'.uniqid())->published($published)->date(now()->subHour())
            ->data($poll + [
                'title' => 'Khw noj peb caug',
                'content' => RichText::toBard('<p>Peb npaj lub khw.</p>'),
                'poll_question' => 'Hnub twg zoo tshaj?',
                'poll_options' => ['Hnub Xya', 'Hnub Ib', 'Hnub Ob'],
            ]);
        $post->save();
        $post->in('lo')->set('poll_question', 'ມື້ໃດດີທີ່ສຸດ?')->set('poll_options', ['ວັນເສົາ', 'ວັນອາທິດ', 'ວັນຈັນ'])->save();
        Blink::flush();

        return Entry::find($post->id());
    }

    public function test_members_vote_once_on_any_language_page_and_can_change_it(): void
    {
        $post = $this->pollPost();
        $lao = $post->in('lo');
        $mai = $this->member('Mai');

        // Before voting: the answers to tap.
        $poll = Livewire::actingAs($mai)->test(Poll::class, ['entryId' => $post->id()])
            ->assertSee('Hnub twg zoo tshaj?')->assertSeeHtml('wire:click="vote(1)"')->assertDontSee('%');
        $poll->call('vote', 1)->assertDontSeeHtml('wire:click="vote(')->assertSee('100%')->assertSee(__('site.poll.your_vote'));
        Event::assertDispatched(PollUpdated::class, fn ($event) => $event->entryId === $post->id());

        // Another member, on the Lao page: the Lao words, the same votes.
        Livewire::actingAs($this->member('Nou'))->test(Poll::class, ['entryId' => $lao->id()])
            ->call('vote', 0)->assertSee('ວັນເສົາ')->assertSee('50%')->assertSee(trans_choice('site.poll.votes', 2, ['count' => 2]));
        $this->assertSame(2, PollVote::where('entry_id', $post->id())->count());

        // Changing it: the answers again, theirs marked; one vote each still.
        $this->actingAs($mai);
        $poll->call('change')->assertSeeHtml('aria-pressed="true"')->call('vote', 0)->assertSee('100%');
        $this->assertSame([0 => 2], PollVote::where('entry_id', $post->id())->pluck('choice')->countBy()->all());
    }

    public function test_visitors_see_the_results_and_are_asked_to_join(): void
    {
        $post = $this->pollPost();
        PollVote::create(['entry_id' => $post->id(), 'user_id' => $this->member('Mai')->id, 'choice' => 2]);

        $poll = Livewire::test(Poll::class, ['entryId' => $post->in('lo')->id()])
            ->assertSee('ວັນຈັນ')->assertSee('100%')->assertSee(__('site.poll.join'))->assertDontSeeHtml('wire:click="vote(');
        $poll->call('vote', 0)->assertRedirect('/lo/join');
        $this->assertSame(1, PollVote::count());
    }

    public function test_after_it_closes_everyone_sees_the_results(): void
    {
        $post = $this->pollPost(['poll_closes' => '2026-12-06 11:00']);

        Livewire::actingAs($this->member('Mai'))->test(Poll::class, ['entryId' => $post->id()])
            ->assertDontSeeHtml('wire:click="vote(')->assertSee(__('site.poll.closed', ['time' => '6 Dec 2026, 18:00']))
            ->call('vote', 0)->assertHasErrors('poll');
        $this->assertSame(0, PollVote::count());

        // Open until then, with the time in Laos time.
        $open = $this->pollPost(['poll_closes' => '2026-12-08 11:00']);
        Livewire::actingAs($this->member('Nou'))->test(Poll::class, ['entryId' => $open->id()])
            ->assertSee(__('site.poll.closes', ['time' => '8 Dec 2026, 18:00']))->call('vote', 2)->assertHasNoErrors();
    }

    public function test_only_its_answers_on_a_published_post(): void
    {
        $mai = $this->member('Mai');
        Livewire::actingAs($mai)->test(Poll::class, ['entryId' => $this->pollPost()->id()])->call('vote', 3)->assertNotFound();
        Livewire::actingAs($mai)->test(Poll::class, ['entryId' => $this->pollPost([], false)->id()])->call('vote', 0)->assertNotFound();
        // An answer left empty in a translation keeps the others' places.
        $gap = $this->pollPost(['poll_options' => ['Hnub Xya', '', 'Hnub Ob']]);
        Livewire::actingAs($mai)->test(Poll::class, ['entryId' => $gap->id()])->assertDontSeeHtml('wire:click="vote(1)"')->call('vote', 2)->assertHasNoErrors();
        $this->assertSame(1, PollVote::count());
    }

    public function test_the_post_page_and_the_feed_card(): void
    {
        $post = $this->pollPost();
        $this->get($post->in('lo')->url())->assertOk()->assertSee('id="poll"', false)->assertSee('ມື້ໃດດີທີ່ສຸດ?')->assertSee(__('site.poll.join', [], 'lo'));
        // Its card in the feed links to it.
        $card = (string) view('partials.post_card', $post->in('lo')->toAugmentedArray());
        $this->assertStringContainsString($post->in('lo')->url().'#poll', $card);

        $plain = Entry::make()->collection('posts')->locale('hm')->slug('no-poll')->published(true)->date(now()->subHour())
            ->data(['title' => 'Tsis muaj pov npav', 'content' => RichText::toBard('<p>Xov xwm.</p>')]);
        $plain->save();
        $this->get($plain->url())->assertOk()->assertDontSee('id="poll"', false);
        $this->assertStringNotContainsString('#poll', (string) view('partials.post_card', $plain->toAugmentedArray()));
    }

    public function test_results_redraw_when_someone_else_votes(): void
    {
        $post = $this->pollPost();
        $mai = $this->member('Mai');
        PollVote::create(['entry_id' => $post->id(), 'user_id' => $mai->id, 'choice' => 0]);
        $poll = Livewire::actingAs($mai)->test(Poll::class, ['entryId' => $post->id()])->assertSee('100%');

        PollVote::create(['entry_id' => $post->id(), 'user_id' => $this->member('Nou')->id, 'choice' => 1]);
        $poll->dispatch('poll-updated', entry: 'another-post')->assertSee('100%');
        $poll->dispatch('poll-updated', entry: $post->id())->assertSee('50%');
    }

    public function test_a_member_adds_a_poll_to_the_post_they_share(): void
    {
        Mail::fake();
        GlobalSet::findByHandle('shop')->in('hm')->set('notify_email', 'team@example.org')->save();
        $this->actingAs($this->member('Mai'));

        $share = Livewire::test(MemberPosts::class)->call('create', 'post')
            ->set('title', 'Khw noj peb caug')->set('body', '<p>Peb npaj lub khw.</p>')
            ->call('addPoll')->assertSet('pollAnswers', ['', ''])
            ->set('pollQuestion', 'Hnub twg zoo tshaj?')->set('pollAnswers.0', 'Hnub Xya')->set('pollAnswers.1', 'hnub xya ')
            ->call('save')->assertHasErrors('pollAnswers');
        $share->set('pollAnswers.1', 'Hnub Ib')->call('addPollAnswer')->set('pollAnswers.2', 'Hnub Ob')
            ->set('pollCloses', '2026-12-01T10:00')->call('save')->assertHasErrors('pollCloses');
        $share->set('pollCloses', '2026-12-20T18:00')->call('save')->assertHasNoErrors();

        Blink::flush();
        $post = Entry::query()->where('collection', 'posts')->get()->first(fn ($entry) => ! $entry->hasOrigin());
        $this->assertFalse($post->published());
        $this->assertSame('Hnub twg zoo tshaj?', $post->get('poll_question'));
        $this->assertSame(['Hnub Xya', 'Hnub Ib', 'Hnub Ob'], $post->get('poll_options'));
        $this->assertSame('2026-12-20 11:00', $post->get('poll_closes'));
        Mail::assertSent(TeamNotice::class, fn (TeamNotice $mail) => in_array('Poll: Hnub twg zoo tshaj? (Hnub Xya / Hnub Ib / Hnub Ob)', $mail->lines, true));

        // Changing the draft: the poll comes back as it was; removing it takes it off.
        $share->call('edit', $post->id())->assertSet('pollAnswers', ['Hnub Xya', 'Hnub Ib', 'Hnub Ob'])->assertSet('pollCloses', '2026-12-20T18:00')
            ->call('removePoll')->call('save')->assertHasNoErrors();
        Blink::flush();
        $this->assertNull(Entry::find($post->id())->get('poll_question'));
    }

    public function test_deleting_a_post_deletes_its_votes(): void
    {
        $post = $this->pollPost();
        PollVote::create(['entry_id' => $post->id(), 'user_id' => $this->member('Mai')->id, 'choice' => 0]);

        $post->deleteDescendants();
        Entry::find($post->id())->delete();
        $this->assertSame(0, PollVote::count());
    }
}
