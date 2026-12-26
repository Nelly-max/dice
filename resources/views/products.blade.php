@extends('layouts.main')

@section('title', 'Products · Smart Market')
@section('description', 'Every Smart Market service in one place: shops, homes, gas and more.')

{{--
    Products, laid out like the app's Products tab (smartmarket-app src/app/(tabs)/products.jsx):
    the title and a line, a row of chips that stays fixed at the top while scrolling (All, then
    each group), then each group as a panel of tiles, four to a row on phones.
    Groups: the hub's subdivision categories (App\Support\SubdivisionCategories, uncategorised
    sections under their division), else the major divisions. The chips are radio buttons, so they
    work without JavaScript and after soft navigation. Styles: smart-home.css ("App products").
--}}

@section('content')
@php
    $groups = collect($majorDivisions ?? [])->filter(fn ($g) => $g->subDivisions->isNotEmpty())->values();
    $total = $groups->sum(fn ($g) => $g->subDivisions->count());
@endphp

<div class="ah ah-products">
    <header class="ah-products-head">
        <h1>Products</h1>
        <p>{{ $total ? $total . ' ' . \Illuminate\Support\Str::plural('service', $total) . ' on Smart Market. Pick one to start.' : 'Every Smart Market service in one place.' }}</p>
    </header>

    @if ($groups->isEmpty())
        <p class="ah-empty">No services are open yet. Please check back soon.</p>
    @else
        @if ($groups->count() > 1)
            <div class="ah-chips" role="radiogroup" aria-label="Show">
                <input type="radio" name="ah-cat" id="ah-cat-all" class="ah-cat-input" checked>
                <label for="ah-cat-all" class="ah-chip">All <b>{{ $total }}</b></label>
                @foreach ($groups as $g)
                    <input type="radio" name="ah-cat" id="ah-cat-{{ $loop->index }}" class="ah-cat-input">
                    <label for="ah-cat-{{ $loop->index }}" class="ah-chip">{{ $g->name }} <b>{{ $g->subDivisions->count() }}</b></label>
                @endforeach
            </div>
            <style>
                @foreach ($groups as $g)
                    .ah-products:has(#ah-cat-{{ $loop->index }}:checked) .ah-panel:not([data-cat="{{ $loop->index }}"]) { display: none; }
                @endforeach
            </style>
        @endif

        <div class="ah-products-list">
            @foreach ($groups as $g)
                @include('partials.main.home-panel', ['division' => $g, 'count' => true, 'attrs' => 'data-cat="' . $loop->index . '"'])
            @endforeach
        </div>
    @endif
</div>
@endsection
