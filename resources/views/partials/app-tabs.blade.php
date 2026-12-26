{{--
    Phone tab bar, the same five tabs as the Smart Market app: Home · Products · Orders · Cart · Profile.
    Shown on phones and small tablets only (resources/css/app-look.css); computers keep their headers.

    Included by every customer layout: layouts/main, the shop layouts (Home Market, Liquor Hub,
    Glam Room, Farm Market, Cooking Gas, Water, Home City, Airbnb), layouts/flow (cart page only)
    and layouts/hub. Pass ['active' => 'home'|'products'|'orders'|'cart'|'profile'] to override the tab
    worked out from the route. app-look.css also holds the site-wide "fewer shadows" rules.
--}}
@php
    $tabCustomer = auth('customer')->user();
    $tabCart = \App\Models\Customer\Cart::forCurrent()->sum('quantity');
    $tabActive = $active ?? match (true) {
        request()->routeIs('products') => 'products',
        request()->routeIs('cart.*') => 'cart',
        request()->routeIs('hub.orders*', 'orders.*') => 'orders',
        request()->routeIs('hub.*', 'login', 'register', 'setting') => 'profile',
        default => 'home',
    };
    $tabInitial = $tabCustomer
        ? \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($tabCustomer->name ?? 'U'), 0, 1))
        : null;
@endphp

@vite('resources/css/app-look.css')

<nav class="app-tabs" aria-label="Main">
    <a href="{{ route('home') }}" @class(['app-tab', 'is-on' => $tabActive === 'home']) @if ($tabActive === 'home') aria-current="page" @endif>
        <span class="app-tab-icon">@include('partials.icons.home-mark')</span>
        <span class="app-tab-label">Home</span>
    </a>
    <a href="{{ route('products') }}" @class(['app-tab', 'is-on' => $tabActive === 'products']) @if ($tabActive === 'products') aria-current="page" @endif>
        <span class="app-tab-icon"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i></span>
        <span class="app-tab-label">Products</span>
    </a>
    <a href="{{ route('hub.orders') }}" @class(['app-tab', 'is-on' => $tabActive === 'orders']) @if ($tabActive === 'orders') aria-current="page" @endif>
        <span class="app-tab-icon"><i class="fa-solid fa-receipt" aria-hidden="true"></i></span>
        <span class="app-tab-label">Orders</span>
    </a>
    <a href="{{ route('cart.index') }}" @class(['app-tab', 'is-on' => $tabActive === 'cart']) @if ($tabActive === 'cart') aria-current="page" @endif>
        <span class="app-tab-icon">
            <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
            {{-- cart.js updates every .cart-count after an add or remove --}}
            <b class="cart-count app-tab-count" @style(['display: none' => $tabCart < 1])>{{ $tabCart }}</b>
        </span>
        <span class="app-tab-label">Cart</span>
    </a>
    <a href="{{ $tabCustomer ? route('hub.index') : route('login') }}" @class(['app-tab', 'is-on' => $tabActive === 'profile']) @if ($tabActive === 'profile') aria-current="page" @endif>
        <span class="app-tab-icon">
            @if ($tabInitial)
                <span class="app-tab-avatar" aria-hidden="true">{{ $tabInitial }}</span>
            @else
                <i class="fa-regular fa-circle-user" aria-hidden="true"></i>
            @endif
        </span>
        <span class="app-tab-label">Profile</span>
    </a>
</nav>
