<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $m['label']) · {{ $m['label'] }} · Smart Market</title>

    {{-- The new markets' public pages (config/newmarkets.php). Same base as the other shops;
         markets.css gives each market its colour (body[data-subdivision]) and the page pieces. --}}
    @vite([
        'resources/css/reused.css',
        'resources/css/modal.css',
        'resources/css/tokens.css',
        'resources/css/homemarket-ui.css',
        'resources/css/components.css',
        'resources/css/responsive.css',
        'resources/css/quick-switch.css',
        'resources/css/markets.css',
        'resources/js/softnav.js',
        'resources/js/reused.js',
        'resources/js/modal.js',
        'resources/js/quick-switch.js',
        'resources/js/markets.js',
    ])

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="icon" href="{{ asset('img/favicon.png') }}">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@4.1.0/fonts/remixicon.css" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>
<body data-subdivision="{{ $m['connection'] }}" class="mk-body">
    @include('partials.theme-init')

    @php $customer = auth('customer')->user(); @endphp
    <header class="mk-header">
        <div class="mk-bar">
            <a href="{{ route('markets.home', $link) }}" class="mk-logo" aria-label="{{ $m['label'] }} home">
                <span class="mk-logo-icon"><i class="{{ $m['icon'] }}" aria-hidden="true"></i></span>
                <span>{{ $m['label'] }}</span>
            </a>
            <form method="GET" action="{{ route('markets.home', $link) }}" class="mk-search" role="search">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search {{ strtolower($m['label']) }}…" aria-label="Search {{ $m['label'] }}">
            </form>
            <a href="{{ $customer ? route('hub.index') : route('login') }}" class="mk-account" aria-label="{{ $customer ? 'My account' : 'Login or register' }}">
                <i class="fa-regular fa-user" aria-hidden="true"></i>
                <span>{{ $customer ? \Illuminate\Support\Str::of($customer->name ?? '')->explode(' ')->first() : 'Login' }}</span>
            </a>
        </div>
        @hasSection('subnav')
            <nav class="mk-subnav" aria-label="{{ $m['label'] }} sections">@yield('subnav')</nav>
        @endif
    </header>

    <main class="mk-main">
        @yield('content')
    </main>

    <footer class="mk-footer">
        <span>{{ $m['label'] }} · Smart Market</span>
        <a href="{{ url('/') }}">All markets</a>
    </footer>

    @include('partials.quick-switch')
</body>
</html>
