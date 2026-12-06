<div>
    @if ($signedIn)
        {{-- public/js/live.js redraws it ([data-bell-list]) when the bell rings; every minute too, in case it can't. --}}
        <section class="panel my-orders bell-list" data-bell-list wire:poll.60s.visible>
            <div class="account-section-head bell-head">
                <p class="muted small" style="margin:0">{{ $unread ? trans_choice('site.bell.unread', $unread) : __('site.bell.all_read') }}</p>
                @if ($unread)
                    <button type="button" class="btn ghost" wire:click="readAll">✓ {{ __('site.bell.read_all') }}</button>
                @endif
            </div>
            @forelse ($rows as $row)
                <a class="notice-row {{ $row['unread'] ? 'unread' : '' }}" href="{{ $row['url'] }}" wire:key="notice-{{ $row['id'] }}">
                    <span class="notice-icon" aria-hidden="true">{{ $row['icon'] }}</span>
                    <span class="notice-main">
                        <span class="notice-text">{!! $row['text'] !!}</span>
                        @if ($row['note'] !== '')<span class="notice-note">“{{ $row['note'] }}”</span>@endif
                        <small class="muted">@if ($row['unread'])<span class="sr">{{ __('site.bell.new') }} · </span>@endif{{ $row['time'] }}</small>
                    </span>
                    @if ($row['unread'])<span class="notice-dot" aria-hidden="true"></span>@endif
                </a>
            @empty
                <p class="muted">{{ __('site.bell.empty') }}</p>
            @endforelse
            @include('livewire.partials.pager')
        </section>
    @endif
</div>
