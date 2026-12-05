<?php

namespace Tests\Feature;

use App\Livewire\Comments;
use App\Livewire\LikeButton;
use App\Livewire\MyNotifications;
use App\Models\Comment;
use App\Models\Notice;
use App\Models\User;
use App\Support\Bell;
use App\Support\Messaging;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Tests\TestCase;

/**
 * The bell (App\Support\Bell): replies, comments and likes on what members shared, the team's answers and new
 * messages, one notice per post or conversation while unread, listed in the reader's language.
 */
class BellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function member(string $name): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
        $user->forceFill(['show_in_directory' => true, 'accepts_messages' => true])->save();

        return $user;
    }

    /** A post a member shared themselves (Share), in Hmong with an English title. */
    private function shared(User $by, bool $published = true): EntryContract
    {
        $post = Entry::make()->collection('posts')->locale('hm')->slug('bell-'.uniqid())->published($published)
            ->data(['title' => 'Noj Peb Caug', 'submitted_by' => [$by->id]]);
        $post->save();
        $english = $post->in('en');
        $english->data($english->data()->merge(['title' => 'New Year']))->save();
        Blink::flush();

        return Entry::find($post->id());
    }

    private function comment(User $by, string $entryId, string $body, ?int $replyTo = null): Comment
    {
        $test = Livewire::actingAs($by)->test(Comments::class, ['entryId' => $entryId]);
        if ($replyTo) {
            $test->call('startReply', $replyTo);
        }
        $test->set('body', $body)->call('post')->assertHasNoErrors();

        return Comment::latest('id')->first();
    }

    /** The list as the member sees it in English. */
    private function rows(User $user): array
    {
        Site::setCurrent('en');
        app()->setLocale('en');

        return Livewire::actingAs($user)->test(MyNotifications::class)->viewData('rows');
    }

    private function texts(User $user): array
    {
        return array_map(fn ($row) => strip_tags($row['text']), $this->rows($user));
    }

    public function test_replies_and_comments_ring_the_right_people_once(): void
    {
        [$mai, $tou, $nou, $kou] = [$this->member('Mai'), $this->member('Tou'), $this->member('Nou'), $this->member('Kou')];
        $post = $this->shared($mai);
        Messaging::block($mai, $kou->id);

        $first = $this->comment($tou, $post->in('lo')->id(), 'Zoo heev');
        $this->comment($mai, $post->id(), 'Ua tsaug', $first->id);
        $this->comment($nou, $post->id(), 'Kuv pom zoo', $first->id);
        $this->comment($tou, $post->id(), 'Ua tsaug os', $first->id);
        $this->comment($kou, $post->id(), 'Blocked');

        // Tou: the replies to their comment, Nou's the latest; nothing for replying to themselves.
        $this->assertSame(['Nou and 1 other person replied to your comment on New Year'], $this->texts($tou));
        // Mai, who shared it: the comments by others (not her own reply, not the member she blocked).
        $this->assertSame(['Tou and 1 other person commented on New Year'], $this->texts($mai));
        $this->assertSame([], $this->texts($nou));
        $this->assertSame([], $this->texts($kou));

        // Names and titles are shown as text, in bold.
        $this->assertSame('<b>Nou</b> and 1 other person replied to your comment on <b>New Year</b>', $this->rows($tou)[0]['text']);
        // (Names are saved as plain text; one from before that still shows as typed.)
        User::whereKey($tou->id)->update(['name' => '<i>Tou</i>']);
        $this->assertStringContainsString('<b>&lt;i&gt;Tou&lt;/i&gt;</b>', $this->rows($mai)[0]['text']);
    }

    public function test_likes_show_how_many_not_who(): void
    {
        [$mai, $tou, $nou] = [$this->member('Mai'), $this->member('Tou'), $this->member('Nou')];
        $post = $this->shared($mai);
        $like = fn (User $who) => Livewire::actingAs($who)->test(LikeButton::class, ['entryId' => $post->in('en')->id()])->call('toggle');

        $like($tou);
        $like($nou);
        $like($mai);
        $this->assertSame(['2 people liked New Year'], $this->texts($mai));

        $like($nou);
        $this->assertSame(['Someone liked New Year'], $this->texts($mai));
        $like($tou);
        $this->assertSame([], $this->texts($mai));
        $this->assertSame(0, Notice::count());
    }

    public function test_the_teams_answers_go_under_the_bell(): void
    {
        $mai = $this->member('Mai');
        $post = $this->shared($mai, published: false);

        $post->set('review_note', 'Please add a photo.')->save();
        Blink::flush();
        $rows = $this->rows($mai);
        $this->assertSame('The team asked for changes to New Year.', strip_tags($rows[0]['text']));
        $this->assertSame('Please add a photo.', $rows[0]['note']);

        Entry::find($post->id())->published(true)->save();
        Blink::flush();
        $this->assertSame(['New Year is now on the website. Thank you for sharing!', 'The team asked for changes to New Year.'], $this->texts($mai));
        // What the team asked for is done: only the good news is new.
        $this->assertSame([true, false], array_column($this->rows($mai), 'unread'));
        $this->assertSame(1, Bell::unread($mai->id));
    }

    public function test_new_messages_ring_until_the_conversation_is_opened(): void
    {
        [$mai, $tou] = [$this->member('Mai'), $this->member('Tou')];

        Messaging::send($tou, $mai, 'Nyob zoo');
        Messaging::send($tou, $mai, 'Koj nyob li cas?');
        $conversation = Messaging::between($mai->id, $tou->id);
        $this->assertSame(['Tou would like to chat with you'], $this->texts($mai));
        $this->assertSame(1, Bell::unread($mai->id));
        $this->assertSame(0, Bell::unread($tou->id));

        Messaging::accept($conversation, $mai);
        Messaging::markRead($conversation->fresh(), $mai);
        $this->assertSame(0, Bell::unread($mai->id));

        Messaging::send($tou, $mai, 'Tham tau tsis tau?');
        Messaging::send($tou, $mai, 'Hu rau kuv');
        $this->assertSame(['Tou sent you 2 messages', 'Tou would like to chat with you'], $this->texts($mai));

        Messaging::clear($conversation->fresh(), $mai);
        $this->assertSame([], $this->texts($mai));
    }

    public function test_group_invitations_and_messages(): void
    {
        [$mai, $tou, $nou] = [$this->member('Mai'), $this->member('Tou'), $this->member('Nou')];
        Messaging::accept(Messaging::send($mai, $tou, 'Nyob zoo')->conversation, $tou);
        Messaging::accept(Messaging::send($mai, $nou, 'Nyob zoo')->conversation, $nou);
        Notice::query()->delete();

        $group = Messaging::createGroup($mai, 'Tsev neeg', [$tou->id, $nou->id]);
        $this->assertSame(['Mai added you to Tsev neeg'], $this->texts($tou));

        Messaging::accept($group, $tou);
        Messaging::markRead($group->fresh(), $tou);
        Messaging::post($group->fresh(), $mai, 'Peb mus noj mov');
        Messaging::post($group->fresh(), $mai, 'Hnub Xya');
        $this->assertSame(['2 new messages in Tsev neeg', 'Mai added you to Tsev neeg'], $this->texts($tou));
        // Nou hasn't joined: only the invitation.
        $this->assertSame(['Mai added you to Tsev neeg'], $this->texts($nou));

        Messaging::leave($group->fresh(), $tou);
        $this->assertSame([], $this->texts($tou));
    }

    public function test_the_list_marks_read_and_opens_in_the_pages_language(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        [$mai, $tou] = [$this->member('Mai'), $this->member('Tou')];
        $post = $this->shared($mai);
        $this->comment($tou, $post->id(), 'Zoo heev');
        Messaging::send($tou, $mai, 'Nyob zoo');
        $notice = Notice::where('kind', 'comment')->sole();

        // The bell in the header, with how many are new, and the list on My account.
        $this->actingAs($mai)->get('/en/account/notifications')->assertOk()
            ->assertSee('class="bell-btn"', false)
            ->assertSee('data-bell-count aria-hidden="true">2</b>', false)
            ->assertSee('<b>Tou</b> commented on <b>New Year</b>', false)
            ->assertSee('2 new notifications');
        $this->actingAs($tou)->get('/en/account/notifications')->assertOk()
            ->assertSee('data-bell-count aria-hidden="true" hidden>0</b>', false)
            ->assertSee(__('site.bell.empty', [], 'en'));

        // Only theirs; a tap reads it and opens the post's page in that language, at the comments.
        $this->actingAs($tou)->get(route('notifications.open', ['notice' => $notice->id, 'site' => 'lo']))->assertNotFound();
        $this->actingAs($mai)->get(route('notifications.open', ['notice' => $notice->id, 'site' => 'lo']))
            ->assertRedirect($post->in('lo')->url().'#comments');
        $this->assertNotNull($notice->fresh()->read_at);
        $this->assertSame(1, Bell::unread($mai->id));

        Site::setCurrent('en');
        Livewire::actingAs($mai)->test(MyNotifications::class)
            ->assertDispatched('bell-count', count: 1)
            ->assertSee('Mark all as read')
            ->call('readAll')
            ->assertDispatched('bell-count', count: 0)
            ->assertDontSee('Mark all as read')
            ->assertSee('You have read them all.');
        $this->assertSame(0, Bell::unread($mai->id));
    }

    public function test_deleted_posts_and_old_notices_are_forgotten(): void
    {
        [$mai, $tou] = [$this->member('Mai'), $this->member('Tou')];
        $gone = $this->shared($mai);
        $kept = $this->shared($mai);
        $this->comment($tou, $gone->id(), 'Zoo heev');
        $this->comment($tou, $kept->id(), 'Zoo kawg');

        $gone->deleteDescendants();
        $gone->delete();
        $this->assertSame([$kept->id()], Notice::pluck('subject')->all());

        Bell::readAll($mai->id);
        $this->travel(Bell::KEEP_READ_DAYS + 1)->days();
        Bell::prune();
        $this->assertSame(0, Notice::count());
    }
}
