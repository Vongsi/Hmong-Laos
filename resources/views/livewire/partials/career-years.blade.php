{{-- From and to years of a work or education row (livewire/member-career.blade.php); no "to" while it's current. --}}
<div class="career-years">
    <label class="field">{{ __('site.career.from') }}
        <select wire:model="{{ $list }}.{{ $i }}.from">
            <option value="">—</option>
            @foreach ($years as $year)
                <option value="{{ $year }}">{{ $year }}</option>
            @endforeach
        </select>
        @error("$list.$i.from") <span class="error small">{{ $message }}</span> @enderror
    </label>
    @unless ($row['current'])
        <label class="field">{{ __('site.career.to') }}
            <select wire:model="{{ $list }}.{{ $i }}.to">
                <option value="">—</option>
                @foreach ($years as $year)
                    <option value="{{ $year }}">{{ $year }}</option>
                @endforeach
            </select>
            @error("$list.$i.to") <span class="error small">{{ $message }}</span> @enderror
        </label>
    @endunless
</div>
