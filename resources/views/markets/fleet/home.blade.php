@extends('markets.layouts.app')

{{-- Car Hire / Heavy Machines home (MarketFrontController@home): types, units of open shops, shops. --}}

@section('subnav')
<div class="mk-subnav-inner">
    <a href="{{ route('markets.home', $link) }}" @class(['active' => $type === ''])>All <b>{{ $units->count() }}</b></a>
    @foreach ($types as $t => $n)
        <a href="{{ route('markets.home', [$link, 'type' => $t]) }}" @class(['active' => $type === $t])>{{ $t }} <b>{{ $n }}</b></a>
    @endforeach
</div>
@endsection

@section('content')
@if ($q === '' && $type === '')
    <section class="mk-hero">
        <div>
            <h1>{{ $m['label'] }}</h1>
            <p>{{ $units->where('busy', false)->count() }} {{ $m['items'] }} available now from {{ $shops->count() }} {{ \Illuminate\Support\Str::plural('business', $shops->count()) }}. Contact the owner to hire.</p>
        </div>
        <span class="mk-hero-icon" aria-hidden="true">{{ $m['emoji'] }}</span>
    </section>
@endif

<section class="mk-section">
    <h2>{{ $q !== '' ? 'Results for "' . $q . '"' : ($type !== '' ? $type : 'Available ' . $m['items']) }}</h2>
    @if ($shown->isEmpty())
        <div class="mk-empty is-small"><i class="{{ $m['icon'] }}" aria-hidden="true"></i><p>No {{ $m['items'] }} here yet.</p></div>
    @else
        <div class="mk-grid">
            @foreach ($shown as $u)@include('markets.partials.unit-card', ['u' => $u])@endforeach
        </div>
    @endif
</section>

@include('markets.partials.shops')
@endsection
