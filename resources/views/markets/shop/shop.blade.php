@extends('markets.layouts.app')

{{-- One shop (MarketFrontController@shop): its products by category; Foods: the printed menu too. --}}

@section('title', $business->name)

@section('content')
<section class="mk-shopcard">
    <span class="mk-shop-logo is-big">@if ($business->logo)<img src="{{ rtrim(config('app.media_url'), '/') . '/' . ltrim($business->logo, '/') }}" alt="" data-mk-fallback>@endif<i class="fa-solid fa-store" aria-hidden="true"></i></span>
    <div>
        <h1>{{ $business->name }}</h1>
        <p class="mk-muted">
            <span @class(['mk-dot', 'is-open' => $open])>{{ $open ? 'Open' : 'Closed' }}</span>
            @if ($business->opening_time && $business->closing_time) · {{ substr($business->opening_time, 0, 5) }}–{{ substr($business->closing_time, 0, 5) }}@endif
            · {{ $products->count() }} {{ \Illuminate\Support\Str::plural($m['item'], $products->count()) }}
        </p>
        @include('markets.partials.contact', ['label' => 'Order on WhatsApp'])
    </div>
</section>

@if ($menu->isNotEmpty())
    <section class="mk-section">
        <h2>Printed menu <small>{{ $menu->count() }} {{ \Illuminate\Support\Str::plural('page', $menu->count()) }}</small></h2>
        <div class="mk-menu" data-mk-gallery>
            @foreach ($menu as $i => $page)
                <button type="button" class="mk-menu-page" data-mk-open="{{ $i }}"><img src="{{ $page }}" alt="Menu page {{ $i + 1 }}" loading="lazy"><span>Page {{ $i + 1 }}</span></button>
            @endforeach
        </div>
        <dialog class="mk-viewer" data-mk-viewer>
            <button type="button" class="mk-viewer-x" data-mk-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
            <button type="button" class="mk-viewer-nav is-prev" data-mk-prev aria-label="Previous page"><i class="fa-solid fa-chevron-left"></i></button>
            <img src="" alt="" data-mk-viewer-img>
            <button type="button" class="mk-viewer-nav is-next" data-mk-next aria-label="Next page"><i class="fa-solid fa-chevron-right"></i></button>
            <span class="mk-viewer-count" data-mk-count></span>
        </dialog>
    </section>
@endif

@if (!$open)
    <div class="mk-empty is-small"><i class="fa-solid fa-door-closed" aria-hidden="true"></i><p>This shop is closed right now.</p></div>
@endif

@foreach ($grouped as $cat => $list)
    <section class="mk-section">
        <h2>{{ $cat }} <small>{{ $list->count() }}</small></h2>
        <div class="mk-grid">
            @foreach ($list as $p)@include('markets.partials.card', ['p' => $p, 'showShop' => false])@endforeach
        </div>
    </section>
@endforeach
@endsection
