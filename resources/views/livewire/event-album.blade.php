{{-- The album of an event the member posted (App\Livewire\EventAlbum), on their Share page. --}}
<div class="join-card stack" style="gap:12px">
    @if ($closed)
        <p class="muted">{{ __('site.album.closed') }}</p>
    @else
        <h2 class="h-sm">{{ __('site.album.edit_title', ['title' => $title]) }}</h2>
        <p class="muted small">{{ __('site.album.help', ['max' => $max]) }}</p>
        <ul class="sell-photos album-edit" aria-label="{{ __('site.album.title') }}">
            @foreach ($photos as $photo)
                <li wire:key="a-{{ md5($photo['path']) }}">
                    @if ($photo['thumb'])<img src="{{ $photo['thumb'] }}" alt="">@endif
                    @if ($photo['mine'])
                        <button type="button" class="sell-photo-x" wire:click="remove(@js($photo['path']))" wire:confirm="{{ __('site.album.remove_confirm') }}" aria-label="{{ __('site.sell.photo_remove') }}">×</button>
                    @endif
                </li>
            @endforeach
            @if (count($photos) < $max)
                <li class="sell-add">
                    <label>
                        <span aria-hidden="true">+</span>
                        <span class="small">{{ __('site.album.add') }}</span>
                        <input class="sr" type="file" wire:model="uploads" accept="image/jpeg,image/png,image/webp" multiple>
                    </label>
                </li>
            @endif
        </ul>
        <p class="muted small" wire:loading wire:target="uploads">{{ __('site.sell.uploading') }}</p>
        @if ($added)<p class="flash" role="status">{{ trans_choice('site.album.added', $added, ['count' => $added]) }} <a href="{{ $url }}">{{ __('site.album.see') }}</a></p>@endif
        @if ($errors->first('uploads') ?: $errors->first('uploads.*'))
            <p class="error small" role="alert">{{ $errors->first('uploads') ?: $errors->first('uploads.*') }}</p>
        @endif
        <p class="muted small">{{ __('site.album.count', ['count' => count($photos), 'max' => $max]) }} · {{ __('site.album.team_note') }}</p>
    @endif
</div>
