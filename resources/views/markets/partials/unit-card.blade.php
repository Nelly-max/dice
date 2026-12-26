{{-- A car / machine card. Params: $u (MarketFrontController::describeFleet), $link, $m, $showShop --}}
<a href="{{ route('markets.unit', [$link, $u->share_token]) }}" @class(['mk-card', 'is-out' => $u->busy])>
    <span class="mk-card-photo">
        @if ($u->photo)<img src="{{ $u->photo }}" alt="{{ $u->title }}" loading="lazy" data-mk-fallback>@endif
        <i class="{{ $m['icon'] }}" aria-hidden="true"></i>
        @if ($u->busy)<em class="mk-flag is-out">{{ $u->status === 'on_hire' ? 'On hire' : 'In maintenance' }}{{ $u->busy_until ? ' until ' . \Carbon\Carbon::parse($u->busy_until)->format('j M') : '' }}</em>@else<em class="mk-flag is-ok">Available</em>@endif
    </span>
    <span class="mk-card-body">
        <b>{{ $u->title }}</b>
        <small>{{ collect([$u->type, $u->year, $u->variant])->filter()->implode(' · ') }}</small>
        <span class="mk-price">{{ $u->price_label ?? 'Ask for the price' }}</span>
        @if ($showShop ?? true)<small class="mk-shopname"><i class="fa-solid fa-store" aria-hidden="true"></i> {{ $u->shop }}</small>@endif
    </span>
</a>
