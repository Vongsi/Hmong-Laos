<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use App\Notifications\NewMessagePushed;
use App\Support\Messaging;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Phone notifications for new messages sound every time (public/sw.js passes renotify and vibrate on), at most one
 * per conversation every Messaging::PUSH_EVERY seconds. The sound while the site is open is public/js/live.js.
 */
class MessageSoundTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $name): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
        $user->forceFill(['show_in_directory' => true, 'accepts_messages' => true])->save();

        return $user;
    }

    public function test_each_message_notification_sounds_and_buzzes_again(): void
    {
        $to = $this->member('Nkauj Ntxhi');

        $push = (new NewMessagePushed(7, 'New message from Ntxawg', 'Open to read it', 'https://example.com/messages'))
            ->toWebPush($to, new NewMessagePushed(7, '', '', ''))->toArray();

        $this->assertSame('messages-7', $push['tag']);
        $this->assertTrue($push['renotify']);
        $this->assertSame([200, 100, 200], $push['vibrate']);
    }

    public function test_at_most_one_notification_per_conversation_every_30_seconds(): void
    {
        Notification::fake();
        $from = $this->member('Ntxawg Vaj');
        $to = $this->member('Nkauj Ntxhi');
        $this->travelTo('2026-12-05 12:00:00');

        $this->assertInstanceOf(Message::class, Messaging::send($from, $to, 'Nyob zoo'));
        $this->travel(10)->seconds();
        $this->assertInstanceOf(Message::class, Messaging::send($from, $to, 'Koj nyob li cas?'));
        Notification::assertSentToTimes($to, NewMessagePushed::class, 1);

        $this->travel(Messaging::PUSH_EVERY)->seconds();
        $this->assertInstanceOf(Message::class, Messaging::send($from, $to, 'Tham tau tsis tau?'));
        Notification::assertSentToTimes($to, NewMessagePushed::class, 2);
        Notification::assertNotSentTo($from, NewMessagePushed::class);
    }
}
