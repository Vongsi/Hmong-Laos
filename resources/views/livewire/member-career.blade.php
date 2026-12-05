{{-- Work experience and education (App\Livewire\MemberCareer): two cards below the member's details on My account,
     each a list of rows they add, change and remove, then save. Saved rows come back newest first. --}}
<div class="career-cards">
    @if ($user)
        @php($who = $listed ? __('site.career.shown') : __('site.career.not_shown'))

        <form class="join-card career-card" wire:submit="save('{{ \App\Support\Career::WORK }}')">
            <div>
                <h2 class="h-sm" style="margin:0">{{ __('site.career.work') }}</h2>
                <p class="muted small" style="margin:4px 0 0">{{ __('site.career.work_help') }} {{ $who }}@if ($listed) <a href="{{ $profileUrl }}">{{ __('site.career.see_profile') }}</a>@endif</p>
            </div>
            @forelse ($jobs as $i => $job)
                <fieldset class="career-item" wire:key="job-{{ $job['key'] }}">
                    <legend class="sr-only">{{ __('site.career.work') }} {{ $i + 1 }}</legend>
                    <div class="career-grid">
                        <label class="field">{{ __('site.career.job_title') }}
                            <input wire:model="jobs.{{ $i }}.title" maxlength="100" placeholder="{{ __('site.career.ph_job_title') }}">
                            @error("jobs.$i.title") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">{{ __('site.career.organization') }}
                            <input wire:model="jobs.{{ $i }}.organization" maxlength="150" placeholder="{{ __('site.career.ph_organization') }}">
                            @error("jobs.$i.organization") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">{{ __('site.career.place') }}
                            <input wire:model="jobs.{{ $i }}.place" maxlength="100" placeholder="{{ __('site.career.ph_place') }}">
                            @error("jobs.$i.place") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                        @include('livewire.partials.career-years', ['list' => 'jobs', 'i' => $i, 'row' => $job])
                        <label class="check career-now">
                            <input type="checkbox" wire:model.live="jobs.{{ $i }}.current">
                            <span>{{ __('site.career.work_now') }}</span>
                        </label>
                        <label class="field career-wide">{{ __('site.career.description') }}
                            <textarea wire:model="jobs.{{ $i }}.description" rows="2" maxlength="600" placeholder="{{ __('site.career.ph_description') }}"></textarea>
                            @error("jobs.$i.description") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <button type="button" class="link small career-remove" wire:click="remove('{{ \App\Support\Career::WORK }}', {{ $i }})">{{ __('site.career.remove') }}</button>
                </fieldset>
            @empty
                <p class="muted small" style="margin:0">{{ __('site.career.no_work') }}</p>
            @endforelse
            <div class="career-foot">
                @if (count($jobs) < $max[\App\Support\Career::WORK])
                    <button type="button" class="btn ghost" wire:click="add('{{ \App\Support\Career::WORK }}')">+ {{ __('site.career.add_work') }}</button>
                @endif
                <button class="btn green" type="submit" wire:loading.attr="disabled">{{ __('site.auth.save') }}</button>
                @if ($saved === \App\Support\Career::WORK)<span class="flash small" role="status" style="margin:0">{{ __('site.auth.saved') }}</span>@endif
            </div>
        </form>

        <form class="join-card career-card" wire:submit="save('{{ \App\Support\Career::EDUCATION }}')">
            <div>
                <h2 class="h-sm" style="margin:0">{{ __('site.career.education') }}</h2>
                <p class="muted small" style="margin:4px 0 0">{{ __('site.career.education_help') }} {{ $who }}@if ($listed) <a href="{{ $profileUrl }}">{{ __('site.career.see_profile') }}</a>@endif</p>
            </div>
            @forelse ($schools as $i => $school)
                <fieldset class="career-item" wire:key="school-{{ $school['key'] }}">
                    <legend class="sr-only">{{ __('site.career.education') }} {{ $i + 1 }}</legend>
                    <div class="career-grid">
                        <label class="field">{{ __('site.career.level') }}
                            <select wire:model="schools.{{ $i }}.level">
                                <option value="">—</option>
                                @foreach ($levels as $level)
                                    <option value="{{ $level }}">{{ __('site.career.levels.'.$level) }}</option>
                                @endforeach
                            </select>
                            @error("schools.$i.level") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">{{ __('site.career.school') }}
                            <input wire:model="schools.{{ $i }}.school" maxlength="150" placeholder="{{ __('site.career.ph_school') }}">
                            @error("schools.$i.school") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">{{ __('site.career.subject') }}
                            <input wire:model="schools.{{ $i }}.subject" maxlength="100" placeholder="{{ __('site.career.ph_subject') }}">
                            @error("schools.$i.subject") <span class="error small">{{ $message }}</span> @enderror
                        </label>
                        @include('livewire.partials.career-years', ['list' => 'schools', 'i' => $i, 'row' => $school])
                        <label class="check career-now">
                            <input type="checkbox" wire:model.live="schools.{{ $i }}.current">
                            <span>{{ __('site.career.study_now') }}</span>
                        </label>
                    </div>
                    <button type="button" class="link small career-remove" wire:click="remove('{{ \App\Support\Career::EDUCATION }}', {{ $i }})">{{ __('site.career.remove') }}</button>
                </fieldset>
            @empty
                <p class="muted small" style="margin:0">{{ __('site.career.no_education') }}</p>
            @endforelse
            <div class="career-foot">
                @if (count($schools) < $max[\App\Support\Career::EDUCATION])
                    <button type="button" class="btn ghost" wire:click="add('{{ \App\Support\Career::EDUCATION }}')">+ {{ __('site.career.add_education') }}</button>
                @endif
                <button class="btn green" type="submit" wire:loading.attr="disabled">{{ __('site.auth.save') }}</button>
                @if ($saved === \App\Support\Career::EDUCATION)<span class="flash small" role="status" style="margin:0">{{ __('site.auth.saved') }}</span>@endif
            </div>
        </form>
    @endif
</div>
