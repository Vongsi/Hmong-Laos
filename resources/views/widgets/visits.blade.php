{{-- Visits (App\Widgets\Visits). The control panel's own CSS only has the classes it uses itself, so this widget
     brings its own, scoped to .dah-visits, with its dark-mode steps under html.dark. Widgets can't run scripts: the
     columns' details show on hover and keyboard focus with CSS, and "Show as a table" has every value. --}}
<div class="dah-visits">
<style>
.dah-visits{--bar:#257de0;--track:#cce3fd;--rule:rgba(127,127,127,.28);--up:#006c10;--down:#c43435;--tip-bg:#191919;--tip-ink:#efefef;padding:16px 20px;font-size:14px}
html.dark .dah-visits{--bar:#338ced;--track:#0e3d7e;--up:#0aac23;--down:#eb6263;--tip-bg:#efefef;--tip-ink:#191919}
.dah-visits h2{margin:0 0 4px;font-size:16px;font-weight:600}
.dah-visits h3{margin:0 0 6px;font-size:14px;font-weight:600}
.dah-visits .note{margin:0 0 14px;font-size:13px;opacity:.7}
.dah-visits .muted{opacity:.7}
.dah-visits .tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:0 0 18px}
.dah-visits .tile{border:1px solid var(--rule);border-radius:8px;padding:10px 12px}
.dah-visits .tile-label{font-size:13px;opacity:.75}
.dah-visits .tile-value{font-size:26px;font-weight:600;line-height:1.25}
.dah-visits .tile-sub{font-size:12px;opacity:.75}
.dah-visits .tile-change{font-size:12px;font-weight:600}
.dah-visits .tile-change.up{color:var(--up)}
.dah-visits .tile-change.down{color:var(--down)}
.dah-visits .chart{display:grid;grid-template-columns:auto 1fr;gap:0 8px;margin:0 0 4px}
.dah-visits .ticks{display:flex;flex-direction:column;justify-content:space-between;height:130px;font-size:11px;opacity:.7;text-align:right;font-variant-numeric:tabular-nums;transform:translateY(-.5em)}
.dah-visits .plot{position:relative;height:130px;background:linear-gradient(var(--rule),var(--rule)) 0 0/100% 1px no-repeat,linear-gradient(var(--rule),var(--rule)) 0 50%/100% 1px no-repeat,linear-gradient(var(--rule),var(--rule)) 0 100%/100% 1px no-repeat}
.dah-visits .cols{position:absolute;inset:0;display:flex;align-items:stretch;gap:2px}
.dah-visits .col{position:relative;flex:1 1 0;display:flex;align-items:flex-end;justify-content:center;outline:none;cursor:default}
.dah-visits .bar{display:block;width:100%;max-width:24px;background:var(--bar);border-radius:4px 4px 0 0}
.dah-visits .col:hover .bar,.dah-visits .col:focus-visible .bar{filter:brightness(1.18)}
.dah-visits .col:focus-visible{box-shadow:0 0 0 2px var(--bar);border-radius:4px}
.dah-visits .tip{display:none;position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%);z-index:5;white-space:nowrap;padding:6px 9px;border-radius:6px;background:var(--tip-bg);color:var(--tip-ink);font-size:12px;line-height:1.4;pointer-events:none}
.dah-visits .tip.start{left:0;transform:none}
.dah-visits .tip.end{left:auto;right:0;transform:none}
.dah-visits .tip b{font-size:14px}
.dah-visits .col:hover .tip,.dah-visits .col:focus .tip{display:block}
.dah-visits .axis{display:flex;justify-content:space-between;margin:4px 0 0;font-size:11px;opacity:.7}
.dah-visits details{margin:8px 0 18px;font-size:13px}
.dah-visits summary{cursor:pointer;opacity:.8}
.dah-visits table{margin-top:8px;border-collapse:collapse;font-variant-numeric:tabular-nums}
.dah-visits th,.dah-visits td{padding:3px 14px 3px 0;text-align:right;border-bottom:1px solid var(--rule)}
.dah-visits th:first-child,.dah-visits td:first-child{text-align:left}
.dah-visits .lists{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:18px 28px}
.dah-visits ol,.dah-visits ul{margin:0;padding:0;list-style:none}
.dah-visits li{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 10px;align-items:baseline;padding:5px 0;border-top:1px solid var(--rule);font-size:13px}
.dah-visits li .name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.dah-visits li .name a{text-decoration:underline}
.dah-visits li .path{display:block;font-size:11px;opacity:.65;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.dah-visits li .figure{font-variant-numeric:tabular-nums;text-align:right}
.dah-visits .meter{grid-column:1/-1;height:8px;border-radius:4px;background:var(--track);overflow:hidden}
.dah-visits .meter span{display:block;height:100%;border-radius:4px;background:var(--bar)}
</style>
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
    </div>
</div>
