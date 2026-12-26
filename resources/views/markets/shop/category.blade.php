@extends('markets.layouts.app')

@section('title', $category->name)
@section('subnav')@include('markets.shop._subnav')@endsection

@section('content')
@if (!empty($m['fitments']))@include('markets.shop._car')@endif
<section class="mk-section">
    <h1 class="mk-title">{{ $category->name }}@if ($car) <span class="mk-for">for {{ $car['label'] }}</span>@endif <small>{{ $products->count() }}</small></h1>
    @if ($products->isEmpty())
        <div class="mk-empty is-small"><i class="{{ $m['icon'] }}" aria-hidden="true"></i><p>{{ $car ? 'No ' . $m['items'] . ' here listed for this car yet.' : 'No ' . $m['items'] . ' here yet.' }}</p></div>
    @else
        <div class="mk-grid">
            @foreach ($products as $p)@include('markets.partials.card', ['p' => $p])@endforeach
        </div>
    @endif
</section>
@include('markets.shop._general')
@endsection
