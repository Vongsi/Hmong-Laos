{{-- Visits (App\Widgets\Visits). Its styles are in public/vendor/app/css/cp.css (.dah-visits): the dashboard drops
     <style> and <script> from widgets. So the columns' details show on hover and keyboard focus with CSS alone, and
     "Show as a table" has every value. --}}
<div class="dah-visits">
    <h2>Visits</h2>
    <p class="note">Counted on our own server, without cookies or Google. A visit is one person on one day, whatever they open; page views count every page opened. Search engines and link previews aren't counted.</p>

    <div class="tiles">
        @foreach ($tiles as $tile)
            <div class="tile">
                <div class="tile-label">{{ $tile['label'] }}</div>
                <div class="tile-value">{{ number_format($tile['now']['visits']) }} <span style="font-size:13px;font-weight:400;opacity:.75">{{ $tile['now']['visits'] === 1 ? 'visit' : 'visits' }}</span></div>
                <div class="tile-sub">{{ number_format($tile['now']['views']) }} page {{ $tile['now']['views'] === 1 ? 'view' : 'views' }}</div>
                @if ($tile['change'] !== null)
                    <div class="tile-change {{ $tile['change'] > 0 ? 'up' : ($tile['change'] < 0 ? 'down' : '') }}">
                        @if ($tile['change'] > 0)▲ {{ $tile['change'] }}% more than {{ $tile['before'] }}
                        @elseif ($tile['change'] < 0)▼ {{ abs($tile['change']) }}% fewer than {{ $tile['before'] }}
                        @else Same as {{ $tile['before'] }}
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <h3>Visits a day, last 30 days</h3>
    @unless ($counted)
        <p class="note">Nothing counted yet: visits show here from the first page someone opens.</p>
    @endunless
    <div class="chart">
        <div class="ticks" aria-hidden="true">@foreach ($ticks as $tick)<span>{{ number_format($tick) }}</span>@endforeach</div>
        <div>
            <div class="plot">
                <div class="cols" role="list" aria-label="Visits a day, last 30 days">
                    @foreach ($columns as $column)
                        <div class="col" role="listitem" tabindex="0" aria-label="{{ $column['date'] }}: {{ $column['visits'] }} visits, {{ $column['views'] }} page views">
                            @if ($column['visits'] > 0)<span class="bar" style="height:{{ $column['height'] }}%;min-height:2px"></span>@endif
                            <span class="tip {{ $column['side'] }}" aria-hidden="true">{{ $column['date'] }}<br><b>{{ number_format($column['visits']) }}</b> visits · {{ number_format($column['views']) }} page views</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="axis" aria-hidden="true"><span>{{ $first }}</span><span>Today</span></div>
        </div>
    </div>
    <details>
        <summary>Show as a table</summary>
        <table>
            <thead><tr><th>Day</th><th>Visits</th><th>Page views</th></tr></thead>
            <tbody>
                @foreach (array_reverse($columns) as $column)
                    <tr><td>{{ $column['date'] }}</td><td>{{ number_format($column['visits']) }}</td><td>{{ number_format($column['views']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </details>

    <div class="lists">
        <div>
            <h3>Most viewed, last 7 days</h3>
            <ol>
                @forelse ($pages as $page)
                    <li>
                        <span class="name"><a href="{{ $page['path'] }}" target="_blank" rel="noopener">{{ $page['title'] }}</a>@if ($page['title'] !== $page['path'])<span class="path">{{ $page['path'] }}</span>@endif</span>
                        <span class="figure">{{ number_format($page['views']) }}</span>
                    </li>
                @empty
                    <li><span class="muted">No page views yet.</span></li>
                @endforelse
            </ol>
        </div>
        <div>
            <h3>Where visitors came from, last 7 days</h3>
            <ul>
                @forelse ($sources as $source)
                    <li><span class="name">{{ $source['name'] }}</span><span class="figure">{{ number_format($source['count']) }} <span class="muted">· {{ $source['share'] }}%</span></span><span class="meter" aria-hidden="true"><span style="width:{{ $source['share'] }}%"></span></span></li>
                @empty
                    <li><span class="muted">No visits yet.</span></li>
                @endforelse
            </ul>
        </div>
        <div>
            <h3>Language of their first page, last 7 days</h3>
            <ul>
                @forelse ($languages as $language)
                    <li><span class="name">{{ $language['name'] }}</span><span class="figure">{{ number_format($language['count']) }} <span class="muted">· {{ $language['share'] }}%</span></span><span class="meter" aria-hidden="true"><span style="width:{{ $language['share'] }}%"></span></span></li>
                @empty
                    <li><span class="muted">No visits yet.</span></li>
                @endforelse
            </ul>
        </div>
        <div>
            <h3>Countries, last 7 days</h3>
            <ul>
                @forelse ($countries as $country)
                    <li><span class="name">{{ $country['name'] }}</span><span class="figure">{{ number_format($country['count']) }} <span class="muted">· {{ $country['share'] }}%</span></span><span class="meter" aria-hidden="true"><span style="width:{{ $country['share'] }}%"></span></span></li>
                @empty
                    <li><span class="muted">No visits yet.</span></li>
                @endforelse
            </ul>
            @if ($country_list)
                <p class="note">From the network address, looked up on our own server; the address isn't kept. Country list: <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a>, {{ $country_list }}.</p>
            @else
                <p class="note">Countries show once the server has downloaded DB-IP's free country list (<code>php artisan visits:countries</code>; it tries every day).</p>
            @endif
        </div>
    </div>
</div>
