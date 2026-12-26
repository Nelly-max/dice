@extends('markets.layouts.app')

@section('title', $category->name)
@section('subnav')@include('markets.shop._subnav')@endsection

@section('content')
<section class="mk-section">
    <h1 class="mk-title">{{ $category->name }} <small>{{ $products->count() }}</small></h1>
    @if ($products->isEmpty())
        <div class="mk-empty is-small"><i class="{{ $m['icon'] }}" aria-hidden="true"></i><p>No {{ $m['items'] }} here yet.</p></div>
    @else
        <div class="mk-grid">
            @foreach ($products as $p)@include('markets.partials.card', ['p' => $p])@endforeach
        </div>
    @endif
</section>
@endsection
