@extends('layouts.main')

{{--
    Smart Market home, laid out like the app's home (smartmarket-app src/app/(tabs)/index.jsx):
    top card (greeting, "Where do we deliver today?", Deliver to), the banner slider, the three
    promises, then the sections as panels of tiles. Styles: smart-home.css ("App home").
    Panels follow the app's layoutRows(): two small divisions (≤ 2 sections each) share a row,
    a lone one-section division is one wide row, anything else is a full panel.
--}}

@section('content')
@php
    $customer = auth('customer')->user();
    $hour = now()->hour;
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = $customer ? \Illuminate\Support\Str::of($customer->name ?? '')->explode(' ')->first() : null;
    $mediaBase = rtrim(config('app.media_url'), '/');
    $radiusKm = config('homemarket.max_radius_m', 5000) / 1000;

    // the cart's delivery location (DeliveryLocationService: the session's, or the account's saved one)
    $place = app(\App\Services\DeliveryLocationService::class)->details(request());
    $placeText = $place ? ($place['address'] ?: trim(($place['town'] ?? '') . ', ' . ($place['county'] ?? ''), ', ') ?: 'Location set') : null;

    // slides uploaded from the hub (Home → Banners) into {MEDIA_ROOT}/img/smartMarket/Sliders; the built-in ones until then
    $heroes = app(\App\Services\SmartMarket\MediaGallery::class)->images('Sliders') ?: array_map(fn ($u) => ['url' => $u, 'href' => null], [
        asset('img/Hero_Banner_1.png'),
        asset('img/homeMarket/Hero_Banner_2.jpg'),
        asset('img/homeMarket/Hero_Banner_3.jpg'),
        asset('img/homeMarket/Hero_Banner_1.jpg'),
    ]);

    // each section's soft tint and accent, as in the app (lib/theme.js PALETTES)
    $tints = [
        'homemarket' => ['#ffe3cc', '#e8590c'], 'liquorhub' => ['#ffe4e9', '#9f1239'],
        'glamroom' => ['#fce7f3', '#db2777'], 'farmmarket' => ['#ecfccb', '#4d7c0f'],
        'cookinggas' => ['#e6efff', '#1d63d8'], 'gas' => ['#e6efff', '#1d63d8'],
        'water' => ['#dff4fa', '#0891b2'], 'homecity' => ['#eef0ff', '#4f46e5'],
        'airbnb' => ['#efe8fd', '#7c3aed'],
    ];
    $tintFor = function ($sub) use ($tints) {
        $key = preg_replace('/[^a-z]/', '', \Illuminate\Support\Str::lower($sub->weblink ?: $sub->name));
        return $tints[$key] ?? ['#e8f7ee', '#16a34a'];
    };

    // the app's layoutRows()
    $groups = collect($majorDivisions)->filter(fn ($m) => $m->subDivisions->isNotEmpty())->values();
    $rows = [];
    for ($i = 0; $i < $groups->count(); $i++) {
        $d = $groups[$i];
        $next = $groups[$i + 1] ?? null;
        if ($d->subDivisions->count() <= 2 && $next && $next->subDivisions->count() <= 2) {
            $rows[] = ['type' => 'pair', 'items' => [$d, $next]];
            $i++;
        } elseif ($d->subDivisions->count() === 1) {
            $rows[] = ['type' => 'wide', 'division' => $d];
        } else {
            $rows[] = ['type' => 'panel', 'division' => $d];
        }
    }
@endphp

<div class="ah">

    {{-- top card: greeting, question, where to deliver --}}
    <section class="ah-top">
        <p class="ah-greeting">{{ $greeting }}{{ $firstName ? ', ' . $firstName : '' }}</p>
        <h1 class="ah-h1">Where do we deliver today?</h1>

        <button type="button" class="ah-deliver" onclick="showModal('mapModal')">
            <span class="ah-pin"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span>
            <span class="ah-deliver-text">
                <small>Deliver to</small>
                <strong id="current-delivery-location">{{ $placeText ?? 'Set your location' }}</strong>
            </span>
            <span class="ah-change">{{ $place ? 'Change' : 'Set' }}</span>
        </button>
    </section>

    <div class="ah-page">

        {{-- banner slider: reused.js drives .slider .list .item, #prev / #next and .dots --}}
        <section class="slider sm-hero ah-hero" aria-label="Offers">
            <div class="list">
                @foreach ($heroes as $slide)
                    <div class="item">@if (!empty($slide['href']))<a href="{{ $slide['href'] }}" class="bn-link" style="display: contents" aria-label="{{ $slide['link']['name'] ?? 'Open offer' }}">@endif<img src="{{ $slide['url'] }}" alt="" @if (!$loop->first) loading="lazy" @endif>@if (!empty($slide['href']))</a>@endif</div>
                @endforeach
            </div>
            <div class="buttons">
                <button type="button" id="prev" aria-label="Previous offer"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
                <button type="button" id="next" aria-label="Next offer"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
            </div>
            <ul class="dots" aria-hidden="true">
                @foreach ($heroes as $src)
                    <li @class(['active' => $loop->first])></li>
                @endforeach
            </ul>
        </section>

        {{-- the three promises --}}
        <section class="ah-promises" aria-label="Why Smart Market">
            <div class="ah-promise">
                <i class="fa-solid fa-person-biking" aria-hidden="true"></i>
                <strong>Fast delivery</strong>
                <small>Within {{ $radiusKm + 0 }} km</small>
            </div>
            <div class="ah-promise">
                <i class="fa-solid fa-mobile-screen" aria-hidden="true"></i>
                <strong>M-Pesa</strong>
                <small>Pay on your phone</small>
            </div>
            <div class="ah-promise">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                <strong>Trusted shops</strong>
                <small>Near you</small>
            </div>
        </section>

        {{-- the sections, as panels of tiles --}}
        <div id="services" class="ah-sections">
            @forelse ($rows as $row)
                @if ($row['type'] === 'pair')
                    <div class="ah-pair">
                        @foreach ($row['items'] as $division)
                            @include('partials.main.home-panel', ['division' => $division, 'tintFor' => $tintFor, 'mediaBase' => $mediaBase])
                        @endforeach
                    </div>
                @elseif ($row['type'] === 'wide')
                    @php $sub = $row['division']->subDivisions->first(); [$tint, $accent] = $tintFor($sub); @endphp
                    <a href="{{ route('subdivision.route', $sub->weblink) }}" class="ah-panel ah-wide">
                        <span class="ah-mark ah-mark-lg" style="--tint: {{ $tint }}; --mark: {{ $accent }}">
                            @if (!empty($sub->logo))
                                <img src="{{ $mediaBase . '/' . ltrim($sub->logo, '/') }}" alt="" loading="lazy">
                            @else
                                <b>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($sub->name, 0, 1)) }}</b>
                            @endif
                        </span>
                        <span class="ah-wide-text">
                            <small>{{ \Illuminate\Support\Str::upper($row['division']->name) }}</small>
                            <strong>{{ $sub->name }}</strong>
                        </span>
                        <i class="fa-solid fa-chevron-right ah-go" aria-hidden="true"></i>
                    </a>
                @else
                    @include('partials.main.home-panel', ['division' => $row['division'], 'tintFor' => $tintFor, 'mediaBase' => $mediaBase])
                @endif
            @empty
                <p class="ah-empty">No services are open yet. Please check back soon.</p>
            @endforelse
        </div>

    </div>
</div>
@endsection
