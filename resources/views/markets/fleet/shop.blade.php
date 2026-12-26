@extends('markets.layouts.app')

@section('title', $business->name)

@section('content')
<section class="mk-shopcard">
    <span class="mk-shop-logo is-big">@if ($business->logo)<img src="{{ rtrim(config('app.media_url'), '/') . '/' . ltrim($business->logo, '/') }}" alt="" data-mk-fallback>@endif<i class="{{ $m['icon'] }}" aria-hidden="true"></i></span>
    <div>
        <h1>{{ $business->name }}</h1>
        <p class="mk-muted"><span @class(['mk-dot', 'is-open' => $open])>{{ $open ? 'Open' : 'Closed' }}</span> · {{ $units->count() }} {{ \Illuminate\Support\Str::plural($m['item'], $units->count()) }}</p>
        @include('markets.partials.contact', ['label' => 'Ask on WhatsApp'])
    </div>
</section>

<section class="mk-section">
    @if ($units->isEmpty())
        <div class="mk-empty is-small"><i class="{{ $m['icon'] }}" aria-hidden="true"></i><p>{{ $open ? 'No ' . $m['items'] . ' listed yet.' : 'This business is closed right now.' }}</p></div>
    @else
        <div class="mk-grid">@foreach ($units as $u)@include('markets.partials.unit-card', ['u' => $u, 'showShop' => false])@endforeach</div>
    @endif
</section>
@endsection
