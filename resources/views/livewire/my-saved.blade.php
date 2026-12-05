<div>
    @if ($signedIn)
        <section class="panel my-orders my-saved" id="saved">
            @unless ($all)
                <div class="account-section-head">
                    <h2 class="h-sm" style="margin:0">{{ __('site.saved.title') }}</h2>
                    @if ($count)<a class="small" href="{{ $allUrl }}">{{ __('site.auth.see_all', ['count' => $count]) }} →</a>@endif
                </div>
            @endunless
            @if ($count)<p class="muted small" style="margin:0">{{ __('site.saved.help') }}</p>@endif
            @forelse ($rows as $row)
                @include('livewire.partials.account-row')
            @empty
                <p class="muted">{{ __('site.saved.empty') }}</p>
            @endforelse
            @include('livewire.partials.pager')
            {{-- The newest saves, for this device to keep for reading offline (public/js/app.js). --}}
            <script type="application/json" data-saved-offline>@json($offline)</script>
        </section>
    @endif
</div>
