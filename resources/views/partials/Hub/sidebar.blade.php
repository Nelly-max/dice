{{--
    Hub sidebar. Desktop: fixed on the left (#menu in the top bar collapses it to icons).
    Phones/tablets: a drawer opened by .menu-sidebar and closed by .remove-sidebar or the scrim
    (resources/js/hub.js toggles .close / .active on .sidebar).
--}}
@php
    $customer = auth('customer')->user();

    $hasMarketerAccount = \App\Models\Hub\Marketer::where('customer_id', $customer->id)->exists();
    $hasRiderAccount = \App\Models\Hub\Rider::where('customer_id', $customer->id)->exists();
    // riders: deliveries still to finish (accepted, not yet delivered)
    $openDeliveries = $hasRiderAccount ? \App\Support\RiderDeliveries::activeCount() : 0;
    // professionals see their jobs (bookings); the badge is the new ones waiting for an answer
    $professional = \App\Models\Hub\Professional::mine();
    $newJobs = $professional ? (int) rescue(fn () => \Illuminate\Support\Facades\DB::connection('customer')->table('professional_jobs')
        ->where('professional_id', $professional->id)->where('status', 'new')->count(), 0, false) : 0;

    $mediaBase = rtrim(config('app.media_url'), '/');
    $avatar = $customer->profile_image
        ? $mediaBase . '/' . ltrim($customer->profile_image, '/')
        : $mediaBase . '/img/Customer/Profiles/user.png';
@endphp

<aside class="sidebar hub-side" aria-label="Hub menu">

    {{-- top: whose Hub this is (opens My account); the close button shows on phones only --}}
    <div class="hub-side-head">
        <a href="{{ route('hub.account.index') }}" class="hub-user" title="My account">
            <img src="{{ $avatar }}" alt="">
            <span>
                <strong>{{ $customer->name }}</strong>
                <small>{{ $customer->account }}</small>
            </span>
        </a>

        <button type="button" class="hub-side-close remove-sidebar" aria-label="Close menu">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <nav class="hub-menu">
        <p class="hub-menu-label">Overview</p>
        <a href="{{ route('hub.index') }}" @class(['hub-link', 'active' => request()->routeIs('hub.index')])>
            <i class="fa-solid fa-gauge-high" aria-hidden="true"></i><span>Dashboard</span>
        </a>

        <p class="hub-menu-label">Shopping</p>
        <a href="{{ route('hub.orders') }}" @class(['hub-link', 'active' => request()->routeIs('hub.orders', 'hub.orders.*')])>
            <i class="fa-solid fa-receipt" aria-hidden="true"></i><span>Orders</span>
        </a>
        <a href="#" class="hub-link is-soon" aria-disabled="true">
            <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i><span>Purchases</span><em>Soon</em>
        </a>
        <a href="{{ route('hub.bookings') }}" @class(['hub-link', 'active' => request()->routeIs('hub.bookings')])>
            <i class="fa-regular fa-calendar-check" aria-hidden="true"></i><span>Bookings</span>
        </a>

        @if ($hasRiderAccount || $hasMarketerAccount || ($professional && $professional->account_status === 'active'))
            <p class="hub-menu-label">Work</p>
            @if ($professional && $professional->account_status === 'active')
                <a href="{{ route('hub.jobs') }}" @class(['hub-link', 'active' => request()->routeIs('hub.jobs*')])>
                    <i class="fa-solid fa-briefcase" aria-hidden="true"></i><span>Jobs</span>@if ($newJobs)<b class="hub-link-count" title="New bookings">{{ $newJobs }}</b>@endif
                </a>
            @endif
            @if ($hasRiderAccount)
                <a href="{{ route('hub.deliveries') }}" @class(['hub-link', 'active' => request()->routeIs('hub.deliveries*')])>
                    <i class="fa-solid fa-motorcycle" aria-hidden="true"></i><span>Deliveries</span>@if ($openDeliveries)<b class="hub-link-count" title="Deliveries in progress">{{ $openDeliveries }}</b>@endif
                </a>
            @endif
            @if ($hasMarketerAccount)
                <a href="{{ route('hub.referrals') }}" @class(['hub-link', 'active' => request()->routeIs('hub.referral*')])>
                    <i class="fa-solid fa-link" aria-hidden="true"></i><span>Referrals</span>
                </a>
                <a href="{{ route('hub.leads') }}" @class(['hub-link', 'active' => request()->routeIs('hub.leads*')])>
                    <i class="fa-solid fa-store" aria-hidden="true"></i><span>Leads</span>
                </a>
            @endif
        @endif

        <p class="hub-menu-label">Account</p>
        <a href="{{ route('hub.account.index') }}" @class(['hub-link', 'active' => request()->routeIs('hub.account.*')])>
            <i class="fa-regular fa-circle-user" aria-hidden="true"></i><span>My account</span>
        </a>
    </nav>

    <div class="hub-side-foot">
        <a href="{{ route('home') }}" class="hub-link">
            <i class="fa-solid fa-store" aria-hidden="true"></i><span>Back to shop</span>
        </a>

        <form method="POST" action="{{ route('logout') }}" data-notify-loading="Signing you out…">
            @csrf
            <button type="submit" class="hub-link hub-logout">
                <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span>Log out</span>
            </button>
        </form>
    </div>
</aside>

<div class="hub-scrim" data-hub-scrim aria-hidden="true"></div>
