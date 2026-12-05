{{-- One row in My account's lists (orders, posts, products, saved): what it is on the left, where it stands on the
     right. A saved one says "Offline" once this device has a copy (public/js/app.js). --}}
<a class="order-row" href="{{ $row['url'] }}" @if (! empty($row['offline'])) data-saved-id="{{ $row['id'] }}" @endif>
    <span class="order-main">
        <b>{{ $row['title'] }}</b>
        @if ($row['line'])<span class="order-items">{{ $row['line'] }}</span>@endif
        <small class="muted">{{ $row['meta'] }}</small>
    </span>
    <span class="order-side">
        <span class="badge {{ $row['tone'] }}">{{ $row['badge'] }}</span>
        @if (! empty($row['offline']))<small class="muted" data-offline-mark hidden>✓ {{ __('site.saved.offline') }}</small>@endif
        @if ($row['action'])
            <span class="order-action">{{ $row['action'] }} →</span>
        @elseif ($row['note'])
            <small class="muted">{{ $row['note'] }}</small>
        @endif
    </span>
</a>
