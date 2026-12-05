<?php

namespace App\Livewire;

use App\Models\PollVote;
use App\Shop\Shop;
use App\Support\OriginalEntry;
use App\Support\Polls;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Statamic\Facades\Entry;

/**
 * The poll on a news post's page (App\Support\Polls). Signed-in members tap an answer to vote and then see the
 * results, which change live as others vote (App\Events\PollUpdated, public/js/live.js); they can change their vote
 * while it is open. Visitors see the results and are asked to join to vote; once it closes, everyone sees them.
 */
class Poll extends Component
{
    /** Votes (or changes) one member can make in an hour, across polls. */
    const PER_HOUR = 30;

    /** The page's entry: the poll's words in its language. */
    #[Locked]
    public string $entryId;

    /** The original post, which the votes are kept for. */
    #[Locked]
    public string $originalId;

    /** Showing the answers again to change their vote. */
    public bool $changing = false;

    public function mount(string $entryId): void
    {
        $this->entryId = $entryId;
        $this->originalId = OriginalEntry::id($entryId);
    }

    public function vote(int $choice): void
    {
        $entry = Entry::find($this->entryId);
        if (! Auth::check()) {
            $this->redirect(Shop::url($entry?->locale() ?? 'hm', 'join'));

            return;
        }
        $poll = $entry && $entry->status() === 'published' ? Polls::of($entry) : null;
        abort_unless($poll && isset($poll['answers'][$choice]), 404);

        if (! Polls::open($poll)) {
            $this->addError('poll', __('site.poll.closed_now'));

            return;
        }
        $key = 'poll:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            $this->addError('poll', __('site.poll.too_many'));

            return;
        }
        RateLimiter::hit($key, 3600);

        PollVote::updateOrCreate(['entry_id' => $this->originalId, 'user_id' => Auth::id()], ['choice' => $choice]);
        $this->changing = false;
        Polls::announce($this->originalId);
    }

    public function change(): void
    {
        $this->changing = true;
    }

    /** Someone voted (public/js/live.js): redraw if it was this poll. */
    #[On('poll-updated')]
    public function refresh(string $entry = ''): void
    {
        if ($entry !== $this->originalId) {
            $this->skipRender();
        }
    }

    public function render()
    {
        $entry = Entry::find($this->entryId);
        $poll = Polls::of($entry);
        if (! $poll) {
            return '<div></div>';
        }

        $counts = Polls::counts($this->originalId);
        $total = array_sum(array_intersect_key($counts, $poll['answers']));
        $mine = Auth::check() ? PollVote::where('entry_id', $this->originalId)->where('user_id', Auth::id())->value('choice') : null;
        $open = Polls::open($poll);

        return view('livewire.poll', [
            'question' => $poll['question'],
            'answers' => collect($poll['answers'])->map(fn ($text, $choice) => [
                'choice' => $choice,
                'text' => $text,
                'votes' => $counts[$choice] ?? 0,
                'percent' => $total ? (int) round(($counts[$choice] ?? 0) / $total * 100) : 0,
                'mine' => $mine === $choice,
            ])->values()->all(),
            'total' => $total,
            'open' => $open,
            'closes' => $poll['closes'] ? Polls::closesText($poll['closes']) : null,
            'closesIso' => $poll['closes']?->toIso8601String(),
            'voted' => $mine !== null,
            // Answers to tap: members who haven't voted (or are changing it) while it is open.
            'choosing' => $open && Auth::check() && ($mine === null || $this->changing),
            'joinUrl' => Shop::url($entry->locale(), 'join'),
        ]);
    }
}
