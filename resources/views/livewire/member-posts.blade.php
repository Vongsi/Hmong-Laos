<div class="stack" style="gap:16px">
    @if (! $user)
        <p class="panel">{{ __('site.contribute.join') }} <a href="{{ $joinUrl }}">{{ __('site.nav.join') }}</a></p>
    @elseif ($mode === 'translate' && $original)
        @include('livewire.partials.share-translate')
    @elseif ($mode === 'form')
        <form class="join-card" wire:submit="save">
            <h2 class="h-sm">{{ __('site.contribute.'.($editing ? 'edit_' : 'new_').$type) }}</h2>
            <p class="muted small">{{ __('site.contribute.review_help') }} {{ __('site.contribute.language_note', ['language' => $languageName]) }}</p>

            <div class="field">
                <span>{{ __($type === 'story' ? 'site.contribute.portrait' : 'site.contribute.photo') }}</span>
                <div class="share-photo">
                    @if ($photoThumb)
                        <div class="share-photo-preview">
                            <img src="{{ $photoThumb }}" alt="">
                            <button type="button" class="sell-photo-x" wire:click="removePhoto" aria-label="{{ __('site.sell.photo_remove') }}">×</button>
                        </div>
                    @endif
                    <label class="share-photo-pick">
                        <span aria-hidden="true">+</span>
                        <span class="small">{{ __($photoThumb ? 'site.contribute.photo_change' : 'site.contribute.photo_add') }}</span>
                        <input class="sr" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp">
                    </label>
                </div>
                <p class="muted small" wire:loading wire:target="photo">{{ __('site.sell.uploading') }}</p>
                @error('photo') <p class="error small">{{ $message }}</p> @enderror
            </div>

            @if ($type === 'story')
                <label class="field">{{ __('site.contribute.person') }}
                    <input wire:model="person" maxlength="120" autocomplete="off" placeholder="{{ __('site.ph.person') }}">
                </label>
                @error('person') <p class="error small">{{ $message }}</p> @enderror
                <label class="field">{{ __('site.contribute.role') }}
                    <input wire:model="role" maxlength="150" placeholder="{{ __('site.contribute.role_placeholder') }}">
                </label>
                @error('role') <p class="error small">{{ $message }}</p> @enderror
            @endif

            <label class="field">{{ __('site.contribute.title_'.$type) }}
                <input wire:model="title" maxlength="150" placeholder="{{ __('site.ph.title_'.$type) }}">
            </label>
            @error('title') <p class="error small">{{ $message }}</p> @enderror

            <label class="field">{{ __('site.contribute.summary_'.$type) }}
                <textarea wire:model="summary" rows="2" maxlength="500" placeholder="{{ __('site.ph.summary_'.$type) }}"></textarea>
            </label>
            @error('summary') <p class="error small">{{ $message }}</p> @enderror

            @if ($type === 'event')
                <div class="sell-row">
                    <label class="field">{{ __('site.contribute.starts') }}
                        <input type="datetime-local" wire:model="starts" data-laos-input>
                        <small class="time-hint" wire:ignore></small>
                    </label>
                    <label class="field">{{ __('site.contribute.ends') }}
                        <input type="datetime-local" wire:model="ends" data-laos-input>
                        <small class="time-hint" wire:ignore></small>
                    </label>
                </div>
                @error('starts') <p class="error small">{{ $message }}</p> @enderror
                @error('ends') <p class="error small">{{ $message }}</p> @enderror
                <label class="field">{{ __('site.contribute.venue') }}
                    <input wire:model="venue" maxlength="200" placeholder="{{ __('site.ph.venue') }}">
                </label>
                @error('venue') <p class="error small">{{ $message }}</p> @enderror
                <label class="field">{{ __('site.contribute.map') }}
                    <input type="url" wire:model="mapUrl" maxlength="500" placeholder="https://maps.app.goo.gl/…" inputmode="url">
                </label>
                <p class="muted small">{{ __('site.contribute.map_help') }}</p>
                @error('mapUrl') <p class="error small">{{ $message }}</p> @enderror
            @endif

            @if ($type !== 'story')
                @include('livewire.partials.rich-text', [
                    'label' => __('site.contribute.body_'.$type),
                    'placeholder' => __('site.ph.body_'.$type),
                    'tall' => $type === 'post',
                    'key' => 'rte-'.$type.'-'.($editing ?? 'new'),
                ])
            @endif

            @if ($type === 'event')
                <div class="sell-row">
                    <label class="field">{{ __('site.contribute.phone') }}
                        <input type="tel" wire:model="phone" maxlength="40" placeholder="{{ __('site.ph.phone') }}">
                    </label>
                    <label class="field">{{ __('site.contribute.fee') }}
                        <input wire:model="fee" maxlength="60" placeholder="{{ __('site.events.free') }}">
                    </label>
                </div>
                <p class="muted small">{{ __('site.contribute.phone_help') }}</p>
                <label class="check"><input type="checkbox" wire:model="rsvp"><span>{{ __('site.contribute.rsvp') }}</span></label>
                <label class="check"><input type="checkbox" wire:model="volunteers"><span>{{ __('site.contribute.volunteers') }}</span></label>
            @endif

            @if ($type === 'story')
                <fieldset class="share-qa">
                    <legend class="small" style="font-weight:600">{{ __('site.contribute.questions') }}</legend>
                    <p class="muted small">{{ __('site.contribute.qa_help') }}</p>
                    @foreach ($qa as $i => $pair)
                        <div class="share-qa-pair" wire:key="qa-{{ $i }}">
                            <label class="field">{{ __('site.contribute.question', ['n' => $i + 1]) }}
                                <input wire:model="qa.{{ $i }}.question" maxlength="300" placeholder="{{ __('site.ph.question') }}">
                            </label>
                            <label class="field">{{ __('site.contribute.answer') }}
                                <textarea wire:model="qa.{{ $i }}.answer" rows="4" maxlength="5000" placeholder="{{ __('site.ph.answer') }}"></textarea>
                            </label>
                            @error('qa.'.$i) <p class="error small">{{ $message }}</p> @enderror
                            @if (count($qa) > 1)
                                <button class="link small" type="button" wire:click="removeQuestion({{ $i }})" style="align-self:flex-end;color:var(--red)">{{ __('site.contribute.remove_question') }}</button>
                            @endif
                        </div>
                    @endforeach
                    @if (count($qa) < $maxQuestions)
                        <button class="btn ghost" type="button" wire:click="addQuestion" style="align-self:flex-start">+ {{ __('site.contribute.add_question') }}</button>
                    @endif
                    @error('qa') <p class="error small">{{ $message }}</p> @enderror
                </fieldset>
            @endif

            {{-- Posts, events and interviews: a YouTube video plays on the page; a Facebook one is a button (partials/video). --}}
            <label class="field">{{ __('site.contribute.video') }}
                <input type="url" wire:model="videoUrl" maxlength="500" placeholder="https://youtu.be/…" inputmode="url">
            </label>
            <p class="muted small">{{ __('site.contribute.video_help') }}</p>
            @error('videoUrl') <p class="error small">{{ $message }}</p> @enderror

            @if ($type === 'post')
                {{-- A poll under the post (App\Support\Polls), reviewed with it. --}}
                @if ($pollAnswers)
                    <fieldset class="share-qa share-poll">
                        <legend class="small" style="font-weight:600">{{ __('site.poll.label') }}</legend>
                        <p class="muted small">{{ __('site.poll.help') }}</p>
                        <label class="field">{{ __('site.poll.question') }}
                            <input wire:model="pollQuestion" maxlength="200" placeholder="{{ __('site.poll.question_placeholder') }}">
                        </label>
                        @error('pollQuestion') <p class="error small">{{ $message }}</p> @enderror
                        <div class="share-qa-pair" role="group" aria-labelledby="poll-answers-label">
                            <span class="small" id="poll-answers-label" style="font-weight:600">{{ __('site.poll.answers') }}</span>
                            @foreach ($pollAnswers as $i => $answer)
                                <div class="field poll-answer-edit" wire:key="poll-answer-{{ $i }}">
                                    <input wire:model="pollAnswers.{{ $i }}" maxlength="100" placeholder="{{ __('site.poll.answer', ['n' => $i + 1]) }}" aria-label="{{ __('site.poll.answer', ['n' => $i + 1]) }}">
                                    @if (count($pollAnswers) > 2)
                                        <button class="link small" type="button" wire:click="removePollAnswer({{ $i }})" style="color:var(--red)"
                                                aria-label="{{ __('site.contribute.remove_question') }}: {{ __('site.poll.answer', ['n' => $i + 1]) }}">{{ __('site.contribute.remove_question') }}</button>
                                    @endif
                                </div>
                                @error('pollAnswers.'.$i) <p class="error small">{{ $message }}</p> @enderror
                            @endforeach
                            @error('pollAnswers') <p class="error small">{{ $message }}</p> @enderror
                            @if (count($pollAnswers) < \App\Support\Polls::MAX_ANSWERS)
                                <button class="btn ghost" type="button" wire:click="addPollAnswer" style="align-self:flex-start">+ {{ __('site.poll.add_answer') }}</button>
                            @endif
                        </div>
                        <label class="field">{{ __('site.poll.closes_input') }}
                            <input type="datetime-local" wire:model="pollCloses" data-laos-input>
                            <small class="time-hint" wire:ignore></small>
                        </label>
                        @error('pollCloses') <p class="error small">{{ $message }}</p> @enderror
                        <button class="link small" type="button" wire:click="removePoll" style="align-self:flex-start;color:var(--red)">{{ __('site.poll.remove') }}</button>
                    </fieldset>
                @else
                    <button class="btn ghost" type="button" wire:click="addPoll" style="align-self:flex-start">📊 {{ __('site.poll.add') }}</button>
                @endif
            @endif

            <div class="sell-row">
                @if ($type === 'post')
                    <label class="field">{{ __('site.contribute.category') }}
                        <select wire:model="category">
                            <option value="">—</option>
                            @foreach ($categoryOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @elseif ($type === 'story')
                    <label class="field">{{ __('site.contribute.topic') }}
                        <select wire:model="topic">
                            <option value="">—</option>
                            @foreach ($topicOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="field">{{ __('site.contribute.province') }}
                    <select wire:model="province">
                        <option value="">—</option>
                        @foreach ($provinceOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <p class="muted small">{{ __('site.contribute.rules') }} <a href="{{ $rulesUrl }}">{{ __('site.nav.rules') }}</a></p>
            @error('form') <p class="error small" role="alert">{{ $message }}</p> @enderror
            <div class="sell-actions">
                <button class="btn green" type="submit" wire:loading.attr="disabled" wire:target="save,photo,textPhoto,storeTextPhoto">{{ __('site.contribute.send') }}</button>
                <button class="btn red" type="button" wire:click="cancel">{{ __('site.contribute.cancel') }}</button>
            </div>
        </form>
    @elseif ($mode === 'album' && $album)
        <p><button type="button" class="link small" wire:click="closeAlbum">‹ {{ __('site.album.back') }}</button></p>
        <livewire:event-album :entry-id="$album" :site="$site" :key="'album-'.$album" />
    @else
        @if ($sent)<p class="flash" role="status">{{ __('site.contribute.sent') }}</p>@endif
        @if ($notice)<p class="flash" role="status">{{ __('site.contribute.'.$notice) }}</p>@endif
        <h2 class="h-sm">{{ __('site.contribute.new_heading') }}</h2>
        <div class="share-types">
            @foreach (['post', 'event', 'story'] as $t)
                <button type="button" class="share-type" wire:click="create('{{ $t }}')">
                    <b>+ {{ __('site.contribute.type_'.$t) }}</b>
                    <span class="muted small">{{ __('site.contribute.type_'.$t.'_help') }}</span>
                </button>
            @endforeach
        </div>

        <h2 class="h-sm">{{ __('site.contribute.mine') }}</h2>
        @if ($mine->isEmpty())
            <p class="panel muted">{{ __('site.contribute.none') }}</p>
        @else
            <ul class="cart-lines">
                @foreach ($mine as $p)
                    <li class="cart-line" wire:key="p-{{ $p->id }}">
                        @if ($p->thumb)<img src="{{ $p->thumb }}" alt="">@else<span class="cart-ph"></span>@endif
                        <div class="cart-info">
                            <span class="small muted">{{ __('site.contribute.type_'.$p->type) }} · {{ $p->language }}@if ($p->when) · {{ $p->when }}@endif</span>
                            <b>@if ($p->url)<a href="{{ $p->url }}">{{ $p->title }}</a>@else{{ $p->title }}@endif</b>
                            <span class="sell-status {{ $p->status }}">{{ __('site.contribute.status_'.$p->status) }}</span>
                            @if ($p->translations)
                                {{-- Before review: the member's own translations (App\Livewire\MemberPosts::translate). --}}
                                <span class="share-translations small"><span class="muted">{{ __('site.contribute.translations') }}</span>
                                    @foreach ($p->translations as $t)
                                        <button class="link small" type="button" wire:click="translate('{{ $p->id }}', '{{ $t['site'] }}')"
                                                aria-label="{{ __($t['done'] ? 'site.contribute.translate_change' : 'site.contribute.translate_into', ['language' => $t['name']]) }}">{{ $t['done'] ? '✓' : '+' }} {{ $t['name'] }}</button>
                                    @endforeach
                                </span>
                            @endif
                            @if ($p->status === 'changes')
                                <p class="sell-note small"><b>{{ __('site.contribute.team_says') }}</b> {{ $p->note }}</p>
                            @elseif ($p->status === 'live')
                                <span class="small muted">{{ __('site.contribute.live_help') }}</span>
                                @if ($p->albumLater)<span class="small muted">{{ __('site.album.later') }}</span>@endif
                            @endif
                        </div>
                        @if ($p->album)
                            <div class="cart-actions sell-line-actions">
                                <button class="link small" type="button" wire:click="openAlbum('{{ $p->id }}')">{{ __('site.album.open') }}@if ($p->photos) ({{ $p->photos }})@endif</button>
                            </div>
                        @endif
                        @if ($p->status !== 'live')
                            <div class="cart-actions sell-line-actions">
                                <button class="link small" type="button" wire:click="edit('{{ $p->id }}')">{{ __('site.contribute.edit') }}</button>
                                <button class="link small" type="button" wire:click="withdraw('{{ $p->id }}')" wire:confirm="{{ __('site.contribute.withdraw_confirm') }}" style="color:var(--red)">{{ __('site.contribute.withdraw') }}</button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</div>
