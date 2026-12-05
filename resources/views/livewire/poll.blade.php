{{-- The poll on a news post (App\Livewire\Poll). data-poll: public/js/live.js redraws it when someone votes. --}}
<section class="panel poll" id="poll" data-poll="{{ $originalId }}" aria-labelledby="poll-question">
    <span class="eyebrow">{{ __('site.poll.label') }}</span>
    <h2 class="h-sm" id="poll-question">{{ $question }}</h2>

    @if ($choosing)
        <div class="poll-answers" role="group" aria-labelledby="poll-question">
            @foreach ($answers as $answer)
                <button type="button" class="btn ghost poll-answer" wire:click="vote({{ $answer['choice'] }})" wire:loading.attr="disabled" wire:target="vote"
                        aria-pressed="{{ $answer['mine'] ? 'true' : 'false' }}">{{ $answer['text'] }}</button>
            @endforeach
        </div>
        <p class="muted small">{{ trans_choice('site.poll.votes', $total, ['count' => $total]) }}@if ($closes) · {{ __('site.poll.closes', ['time' => $closes]) }}@endif</p>
    @else
        {{-- Each answer: its words, its share as a bar, and the number of votes in words (so not by the bar alone). --}}
        <ul class="poll-results">
            @foreach ($answers as $answer)
                <li class="{{ $answer['mine'] ? 'mine' : '' }}">
                    <div class="poll-row">
                        <span>@if ($answer['mine'])<span aria-hidden="true">✓ </span>@endif{{ $answer['text'] }}@if ($answer['mine'])<span class="sr"> ({{ __('site.poll.your_vote') }})</span>@endif</span>
                        <b>{{ $answer['percent'] }}%</b>
                    </div>
                    <div class="poll-bar" aria-hidden="true"><span style="width:{{ $answer['percent'] }}%"></span></div>
                    <span class="muted small">{{ trans_choice('site.poll.answer_votes', $answer['votes'], ['count' => $answer['votes']]) }}</span>
                </li>
            @endforeach
        </ul>
        <p class="muted small">
            {{ trans_choice('site.poll.votes', $total, ['count' => $total]) }}
            @if ($closes) · {{ __($open ? 'site.poll.closes' : 'site.poll.closed', ['time' => $closes]) }}@endif
            @if ($open && $voted) · <button type="button" class="link small" wire:click="change">{{ __('site.poll.change') }}</button>@endif
        </p>
        @guest
            @if ($open)<p class="small"><a href="{{ $joinUrl }}">{{ __('site.poll.join') }}</a></p>@endif
        @endguest
    @endif
    @error('poll') <p class="error small" role="alert">{{ $message }}</p> @enderror
</section>
