@extends('layouts.main')

@section('title', 'Settings · Smart Market')

{{--
    Settings, laid out like the app's Settings screen (smartmarket-app src/app/(tabs)/settings.jsx):
    title and a line, then groups with small capital titles over flat white cards: Account,
    Delivery, Appearance (Light · Dark · Device, smart-home.js), Help & information, Follow us.
    Styles: smart-home.css ("App settings", classes as-*). On phones the page has no header,
    as in the app: the tabs do the navigating.
--}}

@section('content')
@php
    $customer = auth('customer')->user();
    $socials = array_filter(config('smartmarket.socials', []));
    $icons = ['instagram' => 'fa-brands fa-instagram', 'tiktok' => 'fa-brands fa-tiktok', 'youtube' => 'fa-brands fa-youtube', 'facebook' => 'fa-brands fa-facebook', 'x' => 'fa-brands fa-x-twitter'];
    $names = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'x' => 'X'];
    $place = app(\App\Services\DeliveryLocationService::class)->details(request());
    $placeText = $place ? ($place['address'] ?: trim(($place['town'] ?? '') . ', ' . ($place['county'] ?? ''), ', ') ?: 'Location set') : null;
@endphp

<div class="ah as">
    <header class="as-head">
        <h1>Settings</h1>
        <p>Your account and information about Smart Market.</p>
    </header>

    {{-- Account --}}
    <section class="as-group" aria-labelledby="set-account">
        <h2 id="set-account">Account</h2>
        <div class="as-card">
            @if ($customer)
                <a href="{{ route('hub.index') }}" class="as-row as-profile">
                    <span class="as-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($customer->name ?? 'U'), 0, 1)) }}</span>
                    <span class="as-text">
                        <strong>{{ $customer->name }}</strong>
                        <small>{{ $customer->account }}@if ($customer->email) · {{ $customer->email }}@endif</small>
                    </span>
                    <i class="fa-solid fa-chevron-right as-go" aria-hidden="true"></i>
                </a>
                <a href="{{ route('hub.account.index') }}" class="as-row">
                    <span class="as-icon"><i class="fa-regular fa-user" aria-hidden="true"></i></span>
                    <span class="as-text"><strong>Profile</strong><small>Name, phone, email and photo</small></span>
                    <i class="fa-solid fa-chevron-right as-go" aria-hidden="true"></i>
                </a>
                <a href="{{ route('hub.orders') }}" class="as-row">
                    <span class="as-icon"><i class="fa-solid fa-receipt" aria-hidden="true"></i></span>
                    <span class="as-text"><strong>My orders</strong><small>Track and review your orders</small></span>
                    <i class="fa-solid fa-chevron-right as-go" aria-hidden="true"></i>
                </a>
                <a href="{{ route('hub.bookings') }}" class="as-row">
                    <span class="as-icon"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
                    <span class="as-text"><strong>My bookings</strong><small>Stays and property viewings</small></span>
                    <i class="fa-solid fa-chevron-right as-go" aria-hidden="true"></i>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="as-form" data-notify-loading="Signing you out…">
                    @csrf
                    <button type="submit" class="as-row is-danger">
                        <span class="as-icon"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i></span>
                        <span class="as-text"><strong>Log out</strong></span>
                    </button>
                </form>
            @else
                <div class="as-guest">
                    <span class="as-icon is-lg"><i class="fa-regular fa-user" aria-hidden="true"></i></span>
                    <div class="as-text">
                        <strong>You're not signed in</strong>
                        <small>Sign in to track orders and checkout faster.</small>
                    </div>
                    <div class="as-guest-btns">
                        <a href="{{ route('login') }}" class="as-btn is-primary">Login</a>
                        <a href="{{ route('account.register') }}" class="as-btn">Create account</a>
                    </div>
                </div>
            @endif
        </div>
    </section>

    {{-- Delivery: the same location sheet as the home page (modals.map, map.js) --}}
    <section class="as-group" aria-labelledby="set-delivery">
        <h2 id="set-delivery">Delivery</h2>
        <div class="as-card">
            <button type="button" class="as-row" onclick="showModal('mapModal')">
                <span class="as-icon"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span>
                <span class="as-text">
                    <strong>Delivery location</strong>
                    <small id="current-delivery-location">{{ $placeText ?? 'Where your orders are brought' }}</small>
                </span>
                <i class="fa-solid fa-chevron-right as-go" aria-hidden="true"></i>
            </button>
        </div>
    </section>

    {{-- Appearance: Light / Dark / Device (smart-home.js; same "mode" setting as the shops) --}}
    <section class="as-group" aria-labelledby="set-look">
        <h2 id="set-look">Appearance</h2>
        <div class="as-card">
            <div class="as-theme">
                <div class="as-row is-static">
                    <span class="as-icon"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i></span>
                    <span class="as-text"><strong>Theme</strong><small>Device follows your phone or computer setting</small></span>
                </div>
                <div class="as-segment" role="radiogroup" aria-label="Theme">
                    <button type="button" role="radio" data-theme-choice="light"><i class="fa-regular fa-sun" aria-hidden="true"></i> Light</button>
                    <button type="button" role="radio" data-theme-choice="dark"><i class="fa-regular fa-moon" aria-hidden="true"></i> Dark</button>
                    <button type="button" role="radio" data-theme-choice="system"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i> Device</button>
                </div>
            </div>
        </div>
    </section>

    {{-- Information pages (shareable links) --}}
    <section class="as-group" aria-labelledby="set-info">
        <h2 id="set-info">Help &amp; information</h2>
        <div class="as-card">
            @foreach (config('smartmarket.pages') as $slug => $item)
                <a href="{{ route('page', $slug) }}" class="as-row">
                    <span class="as-icon"><i class="{{ $item['icon'] }}" aria-hidden="true"></i></span>
                    <span class="as-text"><strong>{{ $item['menu'] }}</strong></span>
                    <i class="fa-solid fa-chevron-right as-go" aria-hidden="true"></i>
                </a>
            @endforeach
            <button type="button" class="as-row" data-share data-share-title="Smart Market" data-share-text="{{ config('smartmarket.tagline') }}" data-share-url="{{ route('home') }}">
                <span class="as-icon"><i class="fa-solid fa-share-nodes" aria-hidden="true"></i></span>
                <span class="as-text"><strong>Share Smart Market</strong><small>Send the link to friends and family</small></span>
            </button>
        </div>
    </section>

    @if ($socials)
        <section class="as-group" aria-labelledby="set-social">
            <h2 id="set-social">Follow us</h2>
            <div class="as-socials">
                @foreach ($socials as $key => $url)
                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="as-social">
                        <i class="{{ $icons[$key] ?? 'fa-solid fa-link' }}" aria-hidden="true"></i>
                        <span>{{ $names[$key] ?? ucfirst($key) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <p class="as-foot">© {{ now()->year }} {{ config('smartmarket.company') }}</p>
</div>
@endsection
