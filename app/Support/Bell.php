<?php

namespace App\Support;

use App\Events\BellRang;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Notice;
use App\Shop\Shop;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Throwable;

/**
 * The bell in the header: a member's notifications (App\Models\Notice), listed on /account/notifications
 * (App\Livewire\MyNotifications).
 * - reply: someone replied to their comment. comment: someone commented on what they shared.
 * - like: people liked what they shared. Only how many: who likes what isn't shown anywhere else on the site.
 * - approved / changes: the team published what they sent, or asked for changes (App\Listeners\TrackMemberSubmission).
 * - message: new messages in a conversation, a message request or a group invitation (App\Support\Messaging). It is
 *   read once they open the conversation.
 * What happens to the same post or conversation while they haven't looked is one notice ("Mai and 2 others
 * replied…"). Only ids are kept: the words are made in the reader's language when shown, with the titles and names
 * of then. Phone notifications and emails are sent as before.
 */
final class Bell
{
    /** Kinds about a post, event, story or product (by its original entry's id). */
    const ENTRY_KINDS = ['reply', 'comment', 'like', 'approved', 'changes'];

    /** Kinds that keep who did it, so the same person twice counts once. */
    const PEOPLE_KINDS = ['reply', 'comment', 'like'];

    /** Read notices are forgotten this many days after they were read, unread ones after KEEP_DAYS. */
    const KEEP_READ_DAYS = 60;

    const KEEP_DAYS = 180;

    public static function unread(int $userId): int
    {
        return Notice::where('user_id', $userId)->whereNull('read_at')->count();
    }

    /** Adds to the member's unread notice about this post or conversation, or starts one, and updates their bell. */
    public static function ring(int $userId, string $kind, string $subject, ?int $actorId = null, array $data = []): void
    {
        $people = in_array($kind, self::PEOPLE_KINDS, true);
        $notice = self::unreadOne($userId, $kind, $subject);
        if ($notice) {
            $data = array_merge((array) $notice->data, $data);
            if ($people) {
                $data['people'] = array_values(array_unique(array_merge((array) ($notice->data['people'] ?? []), [$actorId])));
            }
            $notice->fill(['actor_id' => $actorId, 'count' => $notice->count + 1, 'data' => $data])->save();
        } else {
            Notice::create([
                'user_id' => $userId,
                'kind' => $kind,
                'subject' => $subject,
                'actor_id' => $actorId,
                'data' => $people ? array_merge($data, ['people' => [$actorId]]) : ($data ?: null),
            ]);
        }
        self::tell($userId);
    }

    /** A new comment: its author's comment it replies to, and whoever shared the post (once, not to themselves). */
    public static function commented(Comment $comment): void
    {
        $by = (int) $comment->user_id;
        $repliedTo = $comment->parent_id ? (int) Comment::whereKey($comment->parent_id)->value('user_id') : 0;
        if ($repliedTo && $repliedTo !== $by && ! Messaging::hasBlocked($repliedTo, $by)) {
            self::ring($repliedTo, 'reply', (string) $comment->entry_id, $by);
        }
        $owner = self::ownerOf((string) $comment->entry_id);
        if ($owner && $owner !== $by && $owner !== $repliedTo && ! Messaging::hasBlocked($owner, $by)) {
            self::ring($owner, 'comment', (string) $comment->entry_id, $by);
        }
    }

    public static function liked(string $entryId, int $userId): void
    {
        $owner = self::ownerOf($entryId);
        if ($owner && $owner !== $userId) {
            self::ring($owner, 'like', $entryId, $userId);
        }
    }

    /** A like taken back before the member saw it leaves their notice, without moving it up the list. */
    public static function unliked(string $entryId, int $userId): void
    {
        $owner = self::ownerOf($entryId);
        $notice = $owner ? self::unreadOne($owner, 'like', $entryId) : null;
        $people = (array) ($notice?->data['people'] ?? []);
        if (! $notice || ! in_array($userId, $people, true)) {
            return;
        }
        $people = array_values(array_diff($people, [$userId]));
        if ($people) {
            $notice->timestamps = false;
            $notice->fill(['actor_id' => end($people), 'count' => count($people), 'data' => array_merge($notice->data, ['people' => $people])])->save();
        } else {
            $notice->delete();
        }
        self::tell($owner);
    }

    /** The team published what the member sent ('live'), or asked for changes ('changes', with their note). */
    public static function reviewed(int $memberId, EntryContract $entry, string $what): void
    {
        if ($what === 'live') {
            // Whatever the team asked for before is done.
            Notice::where('user_id', $memberId)->where('kind', 'changes')->where('subject', $entry->id())->whereNull('read_at')
                ->toBase()->update(['read_at' => now()]);
            self::ring($memberId, 'approved', $entry->id());

            return;
        }
        self::ring($memberId, 'changes', $entry->id(), null, ['note' => trim((string) $entry->get('review_note'))]);
    }

    /** New messages for the member: 'message', 'request' (from someone they haven't accepted), 'group' or 'invite'. */
    public static function message(int $userId, Conversation $conversation, int $fromId, string $how): void
    {
        self::ring($userId, 'message', (string) $conversation->id, $fromId, ['how' => $how]);
    }

    /** They opened the conversation. */
    public static function seenConversation(int $userId, int $conversationId): void
    {
        $read = Notice::where('user_id', $userId)->where('kind', 'message')->where('subject', (string) $conversationId)
            ->whereNull('read_at')->toBase()->update(['read_at' => now()]);
        if ($read) {
            self::tell($userId);
        }
    }

    /** They deleted, declined or left the conversation. */
    public static function forgetConversation(int $userId, int $conversationId): void
    {
        if (Notice::where('user_id', $userId)->where('kind', 'message')->where('subject', (string) $conversationId)->delete()) {
            self::tell($userId);
        }
    }

    /** A post, event, story or product taken off the site for good. */
    public static function forgetEntry(string $entryId): void
    {
        $notices = Notice::whereIn('kind', self::ENTRY_KINDS)->where('subject', $entryId);
        $tell = (clone $notices)->whereNull('read_at')->distinct()->pluck('user_id');
        $notices->delete();
        $tell->each(fn ($userId) => self::tell((int) $userId));
    }

    public static function readAll(int $userId): void
    {
        // toBase(): read, without moving them up the list.
        if (Notice::where('user_id', $userId)->whereNull('read_at')->toBase()->update(['read_at' => now()])) {
            self::tell($userId);
        }
    }

    /** Marks the notice read and gives where it leads, in this site's language (the list if it's gone). */
    public static function open(Notice $notice, string $site): string
    {
        if (! $notice->read_at) {
            $notice->timestamps = false;
            $notice->forceFill(['read_at' => now()])->save();
            self::tell((int) $notice->user_id);
        }

        return self::link($notice, $site) ?? Shop::url($site, 'account/notifications');
    }

    /**
     * The notices as the list shows them, in the current language: an icon, the sentence (HTML: names and titles in
     * bold, escaped), the team's note, when, and whether it's new. Ones about something deleted are left out.
     *
     * @param  Collection<int, Notice>  $notices
     */
    public static function rows(Collection $notices, string $site): array
    {
        $entryIds = $notices->whereIn('kind', self::ENTRY_KINDS)->pluck('subject')->unique()->values()->all();
        $entries = $entryIds ? Entry::query()->whereIn('id', $entryIds)->get()->keyBy(fn ($entry) => $entry->id()) : collect();
        $chatIds = $notices->where('kind', 'message')->pluck('subject')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $chats = $chatIds ? Conversation::whereIn('id', $chatIds)->get()->keyBy('id') : collect();

        return $notices->map(fn (Notice $notice) => self::row($notice, $site, $entries, $chats))->filter()->values()->all();
    }

    /** Forgets old notices (scheduled daily in routes/console.php). */
    public static function prune(): int
    {
        return Notice::where('read_at', '<', now()->subDays(self::KEEP_READ_DAYS))
            ->orWhere('updated_at', '<', now()->subDays(self::KEEP_DAYS))
            ->delete();
    }

    /** The member who shared a post, event, story or product themselves (Share, Sell with us), if one did. */
    public static function ownerOf(string $entryId): ?int
    {
        $entry = Entry::find($entryId);
        $owner = $entry ? (((array) $entry->get('submitted_by'))[0] ?? null) : null;

        return $owner ? (int) $owner : null;
    }

    private static function unreadOne(int $userId, string $kind, string $subject): ?Notice
    {
        return Notice::where('user_id', $userId)->where('kind', $kind)->where('subject', $subject)->whereNull('read_at')
            ->latest('id')->first();
    }

    private static function row(Notice $notice, string $site, Collection $entries, Collection $chats): ?array
    {
        $name = '<b>'.e($notice->actor?->name ?: __('site.bell.someone')).'</b>';

        if ($notice->kind === 'message') {
            $chat = $chats->get((int) $notice->subject);
            if (! $chat) {
                return null;
            }
            $group = '<b>'.e((string) $chat->name).'</b>';
            $text = match ($notice->data['how'] ?? 'message') {
                'request' => __('site.bell.request', ['name' => $name]),
                'invite' => __('site.bell.invite', ['name' => $name, 'group' => $group]),
                'group' => trans_choice('site.bell.group', $notice->count, ['name' => $name, 'group' => $group]),
                default => trans_choice('site.bell.message', $notice->count, ['name' => $name]),
            };
            $icon = '✉️';
        } else {
            $entry = $entries->get($notice->subject);
            if (! $entry) {
                return null;
            }
            $title = '<b>'.e((string) ($entry->in($site) ?? $entry)->value('title')).'</b>';
            $people = max(1, count((array) ($notice->data['people'] ?? [])));
            [$text, $icon] = match ($notice->kind) {
                'reply' => [trans_choice('site.bell.reply', $people, ['name' => $name, 'title' => $title, 'others' => $people - 1]), '↩️'],
                'comment' => [trans_choice('site.bell.comment', $people, ['name' => $name, 'title' => $title, 'others' => $people - 1]), '💬'],
                'like' => [trans_choice('site.bell.like', $people, ['title' => $title]), '❤️'],
                'approved' => [__($entry->collectionHandle() === 'products' ? 'site.bell.approved_product' : 'site.bell.approved', ['title' => $title]), '✅'],
                default => [__('site.bell.changes', ['title' => $title]), '✏️'],
            };
        }

        return [
            'id' => $notice->id,
            'kind' => $notice->kind,
            'icon' => $icon,
            'text' => $text,
            'note' => $notice->kind === 'changes' ? (string) ($notice->data['note'] ?? '') : '',
            'time' => self::when($notice->updated_at),
            'unread' => ! $notice->read_at,
            'url' => route('notifications.open', ['notice' => $notice->id, 'site' => $site]),
        ];
    }

    private static function link(Notice $notice, string $site): ?string
    {
        if ($notice->kind === 'message') {
            return Conversation::whereKey((int) $notice->subject)->exists()
                ? route('messages.'.$site, ['c' => (int) $notice->subject])
                : null;
        }
        $entry = Entry::find($notice->subject);
        if (! $entry) {
            return null;
        }
        if ($notice->kind === 'changes') {
            return Shop::url($site, $entry->collectionHandle() === 'products' ? 'sell' : 'share');
        }
        $url = ($entry->in($site) ?? $entry)->url();

        return $url ? $url.(in_array($notice->kind, ['reply', 'comment'], true) ? '#comments' : '') : null;
    }

    /** When, in the reader's time: 14:05 today, Yesterday 09:12, then the day. */
    private static function when(CarbonInterface $at): string
    {
        $at = ViewerTime::in($at);
        $now = now(ViewerTime::zone());

        return match (true) {
            $at->isSameDay($now) => $at->format('H:i'),
            $at->isSameDay($now->copy()->subDay()) => __('site.messages.yesterday').' '.$at->format('H:i'),
            $at->isSameYear($now) => $at->format('j/n'),
            default => $at->format('j/n/Y'),
        };
    }

    private static function tell(int $userId): void
    {
        try {
            broadcast(new BellRang($userId, self::unread($userId)));
        } catch (Throwable $e) {
            Log::warning("Bell: live update for member {$userId} not sent: {$e->getMessage()}");
        }
    }
}
