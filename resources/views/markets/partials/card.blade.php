{{-- A product card. Params: $p (MarketFrontController::describe), $link, $m, $showShop --}}
<a href="{{ route('markets.product', [$link, $p->share_token]) }}" @class(['mk-card', 'is-out' => $p->sold_out])>
    <span class="mk-card-photo">
        @if ($p->photo)<img src="{{ $p->photo }}" alt="{{ $p->name }}" loading="lazy" data-mk-fallback>@endif
        <i class="{{ $m['icon'] }}" aria-hidden="true"></i>
        @if ($p->sold_out)<em class="mk-flag is-out">Sold out</em>@elseif ($p->condition_label)<em class="mk-flag">{{ $p->condition_label }}</em>@elseif ($p->is_featured)<em class="mk-flag is-hot">Popular</em>@endif
    </span>
    <span class="mk-card-body">
        <b>{{ $p->name }}</b>
        <small>{{ collect([$p->brand, ...$p->on_card])->filter()->take(3)->implode(' · ') ?: $p->category }}</small>
        <span class="mk-price">@if ($p->price_label){{ $p->price_label }}@endif @if ($p->was_label)<s>{{ $p->was_label }}</s>@endif</span>
        @if ($showShop ?? true)<small class="mk-shopname"><i class="fa-solid fa-store" aria-hidden="true"></i> {{ $p->shop }}</small>@endif
    </span>
</a>
