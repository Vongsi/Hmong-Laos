{{-- A member translating their draft into another language (App\Livewire\MemberPosts::translate), from My posts on
    the Share page. Each box shows the original's text above it; boxes left empty show the original's on that page. --}}
<form class="join-card" wire:submit="saveTranslation">
    <h2 class="h-sm">{{ __('site.contribute.translate_heading', ['language' => $original['into']]) }}</h2>
    <p class="muted small">{{ __('site.contribute.translate_help', ['language' => $original['into'], 'original' => $original['language']]) }}</p>

    <div class="field">
        <label for="tr-title">{{ __('site.contribute.title_'.$type) }}</label>
        <p class="share-original" id="tr-title-from"><span>{{ __('site.contribute.original', ['language' => $original['language']]) }}</span>{{ $original['title'] }}</p>
        <input id="tr-title" wire:model="title" maxlength="150" aria-describedby="tr-title-from">
    </div>
    @error('title') <p class="error small">{{ $message }}</p> @enderror

    @if ($type === 'story' && $original['role'] !== '')
        <div class="field">
            <label for="tr-role">{{ __('site.contribute.role') }}</label>
            <p class="share-original" id="tr-role-from"><span>{{ __('site.contribute.original', ['language' => $original['language']]) }}</span>{{ $original['role'] }}</p>
            <input id="tr-role" wire:model="role" maxlength="150" aria-describedby="tr-role-from">
        </div>
        @error('role') <p class="error small">{{ $message }}</p> @enderror
    @endif

    @if ($original['summary'] !== '')
        <div class="field">
            <label for="tr-summary">{{ __('site.contribute.summary_'.$type) }}</label>
            <p class="share-original" id="tr-summary-from"><span>{{ __('site.contribute.original', ['language' => $original['language']]) }}</span>{{ $original['summary'] }}</p>
            <textarea id="tr-summary" wire:model="summary" rows="2" maxlength="500" aria-describedby="tr-summary-from"></textarea>
        </div>
        @error('summary') <p class="error small">{{ $message }}</p> @enderror
    @endif

    @if ($type === 'event' && $original['venue'] !== '')
        <div class="field">
            <label for="tr-venue">{{ __('site.contribute.venue') }}</label>
            <p class="share-original" id="tr-venue-from"><span>{{ __('site.contribute.original', ['language' => $original['language']]) }}</span>{{ $original['venue'] }}</p>
            <input id="tr-venue" wire:model="venue" maxlength="200" aria-describedby="tr-venue-from">
        </div>
        @error('venue') <p class="error small">{{ $message }}</p> @enderror
    @endif

    @if ($type !== 'story' && $original['body'])
        <details class="share-original-text">
            <summary class="small">{{ __('site.contribute.original_text', ['language' => $original['language']]) }}</summary>
            @foreach ($original['body'] as $paragraph)<p>{{ $paragraph }}</p>@endforeach
        </details>
        <p class="muted small">{{ __('site.contribute.translate_body_help', ['language' => $original['into'], 'original' => $original['language']]) }}</p>
        @include('livewire.partials.rich-text', [
            'label' => __('site.contribute.body_'.$type),
            'placeholder' => __('site.ph.body_'.$type),
            'tall' => $type === 'post',
            'key' => 'rte-translate-'.$translating.'-'.$editing,
        ])
    @endif

    @if ($type === 'event' && $original['fee'] !== '')
        <div class="field">
            <label for="tr-fee">{{ __('site.contribute.fee') }}</label>
            <p class="share-original" id="tr-fee-from"><span>{{ __('site.contribute.original', ['language' => $original['language']]) }}</span>{{ $original['fee'] }}</p>
            <input id="tr-fee" wire:model="fee" maxlength="60" aria-describedby="tr-fee-from">
        </div>
        @error('fee') <p class="error small">{{ $message }}</p> @enderror
    @endif

    @if ($type === 'story' && $qa)
        <fieldset class="share-qa">
            <legend class="small" style="font-weight:600">{{ __('site.contribute.questions') }}</legend>
            @foreach ($qa as $i => $pair)
                @php($from = $original['qa'][$pair['id'] ?? ''] ?? null)
                <div class="share-qa-pair" wire:key="tq-{{ $pair['id'] ?? $i }}">
                    @if ($from)
                        <div class="share-original" id="tr-qa-{{ $i }}-from">
                            <span>{{ __('site.contribute.original', ['language' => $original['language']]) }}</span><b>{{ $from['question'] }}</b>
                            <span class="share-original-answer">{{ $from['answer'] }}</span>
                        </div>
                    @endif
                    <label class="field">{{ __('site.contribute.question', ['n' => $i + 1]) }}
                        <input wire:model="qa.{{ $i }}.question" maxlength="300" @if ($from) aria-describedby="tr-qa-{{ $i }}-from" @endif>
                    </label>
                    <label class="field">{{ __('site.contribute.answer') }}
                        <textarea wire:model="qa.{{ $i }}.answer" rows="4" maxlength="5000"></textarea>
                    </label>
                    @error('qa.'.$i) <p class="error small">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </fieldset>
    @endif

    @error('form') <p class="error small" role="alert">{{ $message }}</p> @enderror
    <div class="sell-actions">
        <button class="btn green" type="submit" wire:loading.attr="disabled" wire:target="saveTranslation,textPhoto,storeTextPhoto">{{ __('site.contribute.translate_save') }}</button>
        <button class="btn red" type="button" wire:click="cancel">{{ __('site.contribute.cancel') }}</button>
    </div>
    @if ($original['translated'])
        <button class="link small" type="button" wire:click="removeTranslation" style="align-self:flex-start;color:var(--red)"
                wire:confirm="{{ __('site.contribute.translate_remove_confirm', ['language' => $original['into'], 'original' => $original['language']]) }}">{{ __('site.contribute.translate_remove') }}</button>
    @endif
</form>
