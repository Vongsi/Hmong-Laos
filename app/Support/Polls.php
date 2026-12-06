<?php

namespace App\Support;

use App\Appearance\Background;
use App\Events\PollUpdated;
use App\Models\PollVote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Throwable;

/**
 * Polls on news posts: a question with 2 to 6 answers (the post's "Poll" fields, added by the team in the control
 * panel or by the member who shares the post), optionally closing at a set time. Members vote once (and can change
 * it while it is open), on any of the post's language pages: votes are kept for the original post, by the answer's
 * place in the list, so each translation must keep the answers in the same order. Shown by App\Livewire\Poll.
 */
final class Polls
{
    const MAX_ANSWERS = 6;

    /**
     * The poll on this post, in its language: the question, the answers by place (empty ones left out, keeping the
     * others' places) and when voting closes (UTC). Null when it has no question or fewer than 2 answers.
     *
     * @return array{question: string, answers: array<int, string>, closes: ?Carbon}|null
     */
    public static function of(?EntryContract $entry): ?array
    {
        if (! $entry || $entry->collectionHandle() !== 'posts') {
            return null;
        }
        $question = trim((string) $entry->value('poll_question'));
        $answers = array_filter(
            array_map(fn ($answer) => trim((string) $answer), array_slice(array_values((array) $entry->value('poll_options')), 0, self::MAX_ANSWERS)),
            fn ($answer) => $answer !== ''
        );
        if ($question === '' || count($answers) < 2) {
            return null;
        }
        $closes = $entry->root()->get('poll_closes');

        return ['question' => $question, 'answers' => $answers, 'closes' => $closes ? Carbon::parse($closes, 'UTC') : null];
    }

    public static function open(array $poll): bool
    {
        return ! $poll['closes'] || $poll['closes']->isFuture();
    }

    /** @return array<int, int> votes for each answer's place */
    public static function counts(string $originalId): array
    {
        return PollVote::where('entry_id', $originalId)->selectRaw('choice, count(*) as votes')->groupBy('choice')
            ->pluck('votes', 'choice')->map(fn ($votes) => (int) $votes)->all();
    }

    /** Tells open pages showing this poll to redraw it. Votes count without it, so a failure only logs. */
    public static function announce(string $originalId): void
    {
        try {
            broadcast(new PollUpdated($originalId));
        } catch (Throwable $e) {
            Log::warning("Polls: live update for entry {$originalId} not sent: {$e->getMessage()}");
        }
    }

    /** When voting closes, in Laos time. */
    public static function closesText(Carbon $closes): string
    {
        return $closes->copy()->setTimezone(config('statamic.system.display_timezone') ?: Background::TIMEZONE)->translatedFormat('j M Y, H:i');
    }
}
