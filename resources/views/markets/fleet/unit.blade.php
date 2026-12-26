@extends('markets.layouts.app')

{{-- One car / machine (MarketFrontController@unit, /{link}/u/{token}): photos, charges, specs, the owner. --}}

@php $per = ['hour' => 'hour', 'day' => 'day', 'week' => 'week', 'month' => 'month', 'km' => 'km', 'trip' => 'trip', 'once' => 'hire']; @endphp

@section('title', $u->title)

@section('content')
<div class="mk-detail">
    <section class="mk-gallery" data-mk-gallery>
        <div class="mk-gallery-main">
            @if ($photos->isNotEmpty())<img src="{{ $photos->first() }}" alt="{{ $u->title }}" data-mk-main data-mk-fallback>@endif
            <i class="{{ $m['icon'] }}" aria-hidden="true"></i>
            @if ($photos->count() > 1)<span class="mk-count" data-mk-count>1 / {{ $photos->count() }}</span>@endif
        </div>
        @if ($photos->count() > 1)
            <div class="mk-thumbs">
                @foreach ($photos as $i => $ph)
                    <button type="button" @class(['is-on' => $i === 0]) data-mk-thumb="{{ $ph }}" aria-label="Photo {{ $i + 1 }}"><img src="{{ $ph }}" alt="" loading="lazy"></button>
                @endforeach
            </div>
        @endif
    </section>

    <section class="mk-info">
        <p class="mk-muted"><a href="{{ route('markets.shop', [$link, $business->account]) }}"><i class="fa-solid fa-store" aria-hidden="true"></i> {{ $business->name }}</a> · {{ $u->type }}</p>
        <h1>{{ $u->title }}</h1>
        <p class="mk-price is-big">{{ $u->price_label ?? 'Ask for the price' }}</p>
        <div class="mk-tags">
            @if ($u->busy)<span class="is-out">{{ $u->status === 'on_hire' ? 'On hire' : 'In maintenance' }}{{ $u->busy_until ? ' until ' . \Carbon\Carbon::parse($u->busy_until)->format('j M') : '' }}</span>@else<span class="is-ok">Available</span>@endif
            @if ($u->year)<span>{{ $u->year }}</span>@endif
            @if ($u->variant)<span>{{ $u->variant }}</span>@endif
            @if ($u->colour)<span>{{ $u->colour }}</span>@endif
            @if ($u->usage)<span>{{ number_format($u->usage) }} {{ $m['usage_unit'] }}</span>@endif
            <span>{{ ucfirst($u->condition) }} condition</span>
        </div>

        @unless ($live)<p class="mk-note">This {{ $m['item'] }} isn't listed right now.</p>@endunless

        @foreach (['rate' => 'Hire rates', 'extra' => 'Extras on request', 'deposit' => 'Deposit'] as $kind => $title)
            @if (($rates[$kind] ?? collect())->isNotEmpty())
                <h3>{{ $title }}</h3>
                <div class="mk-options">
                    @foreach ($rates[$kind] as $r)
                        <div class="mk-option"><span><b>{{ $r->name }}</b>@if ($r->min_qty)<small>min {{ $r->min_qty }} {{ \Illuminate\Support\Str::plural($per[$r->unit] ?? $r->unit, $r->min_qty) }}</small>@endif</span>
                            <span class="mk-option-price">Ksh {{ number_format((float) $r->amount) }}{{ $kind !== 'deposit' ? ' / ' . ($per[$r->unit] ?? $r->unit) : '' }}</span></div>
                    @endforeach
                </div>
            @endif
        @endforeach

        @if ($live)@include('markets.partials.contact', ['label' => 'Ask to hire on WhatsApp'])@endif

        @if ($u->description)<p class="mk-desc">{{ $u->description }}</p>@endif

        @foreach ($specs as $group => $list)
            <h3>{{ $group }}</h3>
            <table class="mk-specs">@foreach ($list as $s)<tr><td>{{ $s->name }}</td><td>{{ $s->value }}</td></tr>@endforeach</table>
        @endforeach
    </section>
</div>

@if ($more->isNotEmpty())
    <section class="mk-section">
        <h2>More from {{ $business->name }}</h2>
        <div class="mk-grid">@foreach ($more as $x)@include('markets.partials.unit-card', ['u' => $x, 'showShop' => false])@endforeach</div>
    </section>
@endif
@endsection
