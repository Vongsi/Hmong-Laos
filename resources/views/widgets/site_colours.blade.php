{{-- Site colours (App\Widgets\SiteColours). Its styles are in public/vendor/app/css/cp.css (.dah-colours): the dashboard
     drops <style> from widgets, so each swatch's colour is a style attribute. "Preview" opens the site in that set, only
     for whoever is signed in to the control panel (App\Tags\SeasonColours). --}}
<div class="dah-colours">
    <h2>Site colours</h2>
    <p class="note">For Hmong New Year, Christmas, Lao New Year and other occasions. Choose the colours, or plan seasons with their own, in <a href="{{ $edit }}">Globals → Appearance</a>. Every set keeps text easy to read, in light and dark mode.</p>

    <dl class="status">
        <div><dt>Now</dt><dd><b>{{ $now['label'] }}</b> <span class="muted">· {{ $now['why'] }}</span></dd></div>
        @if ($next)
            <div><dt>Next</dt><dd><b>{{ $next['label'] }}</b> <span class="muted">· {{ $next['why'] }}</span></dd></div>
        @endif
    </dl>

    <ul class="sets">
        @foreach ($sets as $handle => $set)
            <li @class(['now' => $handle === $current])>
                <span class="swatches" aria-hidden="true">@foreach ($set['swatches'] as $colour)<span style="background:{{ $colour }}"></span>@endforeach</span>
                <span class="name">{{ $set['label'] }}@if ($handle === $current)<span class="badge">Now</span>@endif</span>
                <a class="preview" href="{{ $home }}?colours={{ $handle }}" target="_blank" rel="noopener">Preview ↗</a>
                <span class="about">{{ $set['about'] }}</span>
            </li>
        @endforeach
    </ul>
</div>
