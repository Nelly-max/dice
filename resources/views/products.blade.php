@extends('layouts.main')

@section('title', 'Products · Smart Market')
@section('description', 'Every Smart Market service in one place: shops, homes, gas and more.')

{{--
    Products: every service, grouped like the home page – by the hub's subdivision categories
    (App\Support\SubdivisionCategories, with uncategorised ones under their division), else by
    major division. The chips at the top show one group at a time; they are radio buttons, so
    they work without JavaScript (and after soft navigation).
--}}

@section('content')
@php
    $mediaBase = rtrim(config('app.media_url'), '/');
    $groups = collect($majorDivisions ?? [])->filter(fn ($g) => $g->subDivisions->isNotEmpty())->values();
@endphp

<div class="sm-page sm-products">
    <header class="sm-settings-head">
        <h1>Products</h1>
        <p>{{ $subdivisions->count() }} {{ \Illuminate\Support\Str::plural('service', $subdivisions->count()) }} on Smart Market. Pick one to start.</p>
    </header>

    @if ($groups->isEmpty())
        <p class="sm-empty">No services are open yet. Please check back soon.</p>
    @else
        @if ($groups->count() > 1)
            <div class="sm-chips sm-cat-chips" role="radiogroup" aria-label="Show">
                <input type="radio" name="sm-cat" id="sm-cat-all" class="sm-cat-input" checked>
                <label for="sm-cat-all" class="sm-chip">All <span class="sm-count">{{ $subdivisions->count() }}</span></label>
                @foreach ($groups as $g)
                    <input type="radio" name="sm-cat" id="sm-cat-{{ $loop->index }}" class="sm-cat-input">
                    <label for="sm-cat-{{ $loop->index }}" class="sm-chip">{{ $g->name }} <span class="sm-count">{{ $g->subDivisions->count() }}</span></label>
                @endforeach
            </div>
            <style>
                @foreach ($groups as $g)
                    .sm-products:has(#sm-cat-{{ $loop->index }}:checked) .sm-division:not([data-cat="{{ $loop->index }}"]) { display: none; }
                @endforeach
            </style>
        @endif

        @foreach ($groups as $g)
            <section class="sm-division" data-cat="{{ $loop->index }}" aria-labelledby="sm-cat-title-{{ $loop->index }}">
                <header class="sm-division-head">
                    <h2 id="sm-cat-title-{{ $loop->index }}">{{ $g->name }} <span class="sm-count">{{ $g->subDivisions->count() }}</span></h2>
                </header>
                <div class="sm-tiles sm-products-grid">
                    @foreach ($g->subDivisions as $sub)
                        <a href="{{ route('subdivision.route', $sub->weblink) }}" class="sm-tile">
                            <span class="sm-tile-logo">
                                @if (!empty($sub->logo))
                                    <img src="{{ $mediaBase . '/' . ltrim($sub->logo, '/') }}" alt="" loading="lazy">
                                @else
                                    <b>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($sub->name, 0, 1)) }}</b>
                                @endif
                            </span>
                            <span class="sm-tile-text">
                                <span class="sm-tile-name">{{ $sub->name }}</span>
                            </span>
                            <i class="fa-solid fa-chevron-right sm-tile-go" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
</div>
@endsection
