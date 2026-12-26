@extends('markets.layouts.app')

{{-- {market} home (MarketFrontController@home): categories, products of open shops, shops.
     Auto Parts: "Shop by car" first; with a car picked, only the parts that fit it. --}}

@section('subnav')@include('markets.shop._subnav')@endsection

@section('content')
@if ($q === '')
    <section class="mk-hero">
        <div>
            <h1>{{ $m['label'] }}</h1>
            <p>{{ $products->count() }} {{ $m['items'] }} from {{ $shops->count() }} {{ \Illuminate\Support\Str::plural('shop', $shops->count()) }} on Smart Market. Order straight from the shop.</p>
        </div>
        <span class="mk-hero-icon" aria-hidden="true">{{ $m['emoji'] }}</span>
    </section>
    @if (!empty($m['fitments']))@include('markets.shop._car')@endif
    <section class="mk-section">
        <div class="mk-cats">
            @foreach ($categories->where('count', '>', 0) as $c)
                <a href="{{ route('markets.category', [$link, $c->slug]) }}" class="mk-cat">
                    <span>@if ($c->icon && str_starts_with($c->icon, 'fa'))<i class="{{ $c->icon }}" aria-hidden="true"></i>@else{{ $c->icon ?: $m['emoji'] }}@endif</span>
                    <b>{{ $c->name }}</b><small>{{ $c->count }}</small>
                </a>
            @endforeach
        </div>
    </section>
@endif

@if ($q !== '' && !empty($m['fitments']) && $car)@include('markets.shop._car')@endif
<section class="mk-section">
    <h2>{{ $q !== '' ? 'Results for "' . $q . '"' : ($car ? ucfirst($m['items']) . ' for your ' . $car['label'] : 'Latest ' . $m['items']) }}</h2>
    @if ($products->isEmpty())
        <div class="mk-empty is-small"><i class="{{ $m['icon'] }}" aria-hidden="true"></i><p>{{ $q !== '' ? 'Nothing matches. Try another word.' : ($car ? 'No shop has listed ' . $m['items'] . ' for this car yet. Call a shop below: they may have it.' : 'No ' . $m['items'] . ' yet. Shops are adding theirs.') }}</p></div>
    @else
        <div class="mk-grid">
            @foreach ($products as $p)@include('markets.partials.card', ['p' => $p])@endforeach
        </div>
    @endif
</section>

@include('markets.shop._general')

@include('markets.partials.shops')
@endsection
