@extends('layouts.delivery')

@section('title', 'Delivery ' . ($delivery->delivery_number ?? $delivery->id))

@section('content')
{{--
    The rider's delivery map (Hub\RiderLocationController@navigate, /hub/navigate/{delivery}).
    Behaviour: resources/js/delivery-nav.js · styles: resources/css/delivery-nav.css.

    - the phone's GPS moves the rider on the map and is sent to the server (the shop / arrival checks use it)
    - the route and ETA go to the shop until the order is picked up, then to the customer
    - one main button per stage: at the shop → (shop hands over) → got the order → delivered
    - minimise (top left) goes back to the Hub; the floating map button there brings the rider back
--}}
@php
    use App\Support\RiderDeliveries as RD;

    $status = $delivery->status;
    $phone = fn ($p) => preg_replace('/\D+/', '', (string) $p);
    $wa = function ($p) use ($phone) {
        $d = $phone($p);
        if ($d === '') return null;
        if (str_starts_with($d, '0')) $d = '254' . substr($d, 1);
        return 'https://wa.me/' . $d;
    };
    $back = route('hub.deliveries');
    try {
        $ref = request()->headers->get('referer');
        if ($ref && str_starts_with($ref, url('/')) && !str_contains($ref, '/hub/navigate')) $back = $ref;
    } catch (\Throwable $e) {}

    $steps = [
        ['to_shop', 'Go to the shop', 'fa-solid fa-store', $delivery->assigned_at],
        ['at_shop', 'Collect the order', 'fa-solid fa-box', $delivery->arrived_shop_at],
        ['to_customer', 'Take it to the customer', 'fa-solid fa-motorcycle', $delivery->picked_up_at],
        ['delivered', 'Delivered', 'fa-solid fa-house-circle-check', $delivery->delivered_at],
    ];
@endphp

<div class="dn" id="dn"
     data-id="{{ $delivery->id }}"
     data-status="{{ $status }}"
     data-to-customer='@json(RD::TO_CUSTOMER)'
     data-pickup-lat="{{ $delivery->pickup_latitude }}" data-pickup-lng="{{ $delivery->pickup_longitude }}"
     data-dropoff-lat="{{ $delivery->dropoff_latitude }}" data-dropoff-lng="{{ $delivery->dropoff_longitude }}"
     data-rider-lat="{{ $riderLocation->latitude ?? '' }}" data-rider-lng="{{ $riderLocation->longitude ?? '' }}"
     data-url-state="{{ route('rider.delivery.state', $delivery->id) }}"
     data-url-route="{{ route('rider.route.web') }}"
     data-url-arrived="{{ route('rider.delivery.arrived-shop', $delivery->id) }}"
     data-url-pickup="{{ route('rider.delivery.pickup', $delivery->id) }}"
     data-url-start="{{ route('rider.delivery.start', $delivery->id) }}"
     data-url-deliver="{{ route('rider.delivery.deliver', $delivery->id) }}"
     data-url-location="{{ route('account.riderLocation.update') }}"
     data-url-done="{{ route('hub.deliveries.show', $delivery->id) }}"
     data-map-id="{{ config('services.google_maps.map_id') }}"
     data-back="{{ $back }}">

    <div class="dn-map" id="dnMap" role="application" aria-label="Delivery map"></div>

    {{-- top: minimise · where to · the customer's note --}}
    <header class="dn-top">
        <button type="button" class="dn-round" data-dn-minimise aria-label="Minimise the map" title="Minimise">
            <i class="fa-solid fa-down-left-and-up-right-to-center" aria-hidden="true"></i>
        </button>
        <div class="dn-chip" aria-live="polite">
            <i class="fa-solid fa-store" aria-hidden="true" data-dn-chip-icon></i>
            <span data-dn-chip>To the shop</span>
        </div>
        <button type="button" @class(['dn-round', 'has-dot' => !empty($deliveryNote)]) data-dn-note-open
                aria-label="{{ $deliveryNote ? 'Read the customer\'s note' : 'No note from the customer' }}" title="Customer's note">
            <i class="fa-regular fa-message" aria-hidden="true"></i>
        </button>
    </header>

    {{-- map buttons --}}
    <div class="dn-mapbtns">
        <button type="button" class="dn-round" data-dn-overview aria-label="See the whole route" title="Whole route">
            <i class="fa-solid fa-route" aria-hidden="true"></i>
        </button>
        <button type="button" class="dn-round dn-recenter" data-dn-recenter aria-label="Follow me" title="Follow me" hidden>
            <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
        </button>
    </div>

    {{-- GPS problems --}}
    <div class="dn-gps" data-dn-gps hidden role="alert">
        <i class="fa-solid fa-satellite-dish" aria-hidden="true"></i>
        <span data-dn-gps-text>Waiting for your location…</span>
    </div>

    {{-- bottom sheet --}}
    <section class="dn-sheet" data-dn-sheet aria-label="Delivery">
        <button type="button" class="dn-handle" data-dn-handle aria-expanded="false" aria-label="Show more"><span></span></button>

        <div class="dn-eta" aria-live="polite">
            <div><b data-dn-time>—</b><small>to go</small></div>
            <div><b data-dn-dist>—</b><small>distance</small></div>
            <div><b data-dn-arrive>—</b><small>arrive</small></div>
        </div>

        {{-- where to now (filled by the script for the stage) --}}
        {{-- where to now + call / WhatsApp / Google Maps (one compact row) --}}
        <div class="dn-dest">
            <span class="dn-dest-icon" data-dn-dest-icon aria-hidden="true"><i class="fa-solid fa-store"></i></span>
            <div class="dn-dest-text">
                <small data-dn-dest-kicker>Pickup</small>
                <b data-dn-dest-name>{{ $delivery->pickup_name ?: 'The shop' }}</b>
                <span data-dn-dest-place hidden></span>
            </div>
            <div class="dn-acts">
                <a class="dn-act" data-dn-call href="#" title="Call" aria-label="Call"><i class="fa-solid fa-phone" aria-hidden="true"></i><span>Call</span></a>
                <a class="dn-act" data-dn-wa href="#" target="_blank" rel="noopener" title="WhatsApp" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i><span>WhatsApp</span></a>
                <a class="dn-act" data-dn-gmaps href="#" target="_blank" rel="noopener" title="Open in Google Maps" aria-label="Open in Google Maps"><i class="fa-solid fa-diamond-turn-right" aria-hidden="true"></i><span>Maps</span></a>
            </div>
        </div>

        <button type="button" class="dn-main" data-dn-main disabled>
            <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Loading…</span>
        </button>
        <p class="dn-hint" data-dn-hint></p>

        {{-- more (sheet pulled up) --}}
        <div class="dn-more" data-dn-more>
            <ol class="dn-steps" data-dn-steps>
                @foreach ($steps as [$key, $label, $icon, $at])
                    <li data-step="{{ $key }}">
                        <b aria-hidden="true"><i class="{{ $icon }}"></i></b>
                        <span>{{ $label }}</span>
                        <time>{{ $at ? \Illuminate\Support\Carbon::parse($at)->format('g:i A') : '' }}</time>
                    </li>
                @endforeach
            </ol>

            <dl class="dn-facts">
                <div><dt>Pickup</dt><dd>{{ $delivery->pickup_name ?: '—' }}@if ($delivery->pickup_phone) · <a href="tel:{{ $phone($delivery->pickup_phone) }}">{{ $delivery->pickup_phone }}</a>@endif</dd></div>
                <div><dt>Customer</dt><dd>{{ $delivery->customer_name ?: '—' }}@if ($delivery->customer_phone) · <a href="tel:{{ $phone($delivery->customer_phone) }}">{{ $delivery->customer_phone }}</a>@endif</dd></div>
                @if ($dropoffPlace)<div><dt>Drop-off</dt><dd>{{ $dropoffPlace }}</dd></div>@endif
                @if ($orderNumber)<div><dt>Order</dt><dd>{{ $orderNumber }}</dd></div>@endif
                @if ($delivery->delivery_number)<div><dt>Delivery</dt><dd>{{ $delivery->delivery_number }}</dd></div>@endif
            </dl>

            <a href="{{ route('hub.deliveries.show', $delivery->id) }}" class="dn-link">Delivery details <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
        </div>

        {{-- the two ends, for the script --}}
        <template data-dn-ends
                  data-pickup-name="{{ $delivery->pickup_name ?: 'The shop' }}"
                  data-pickup-phone="{{ $delivery->pickup_phone }}"
                  data-pickup-wa="{{ $wa($delivery->pickup_phone) }}"
                  data-customer-name="{{ $delivery->customer_name ?: 'The customer' }}"
                  data-customer-phone="{{ $delivery->customer_phone }}"
                  data-customer-wa="{{ $wa($delivery->customer_phone) }}"
                  data-customer-place="{{ $dropoffPlace }}"></template>
    </section>

    {{-- delivered --}}
    <div class="dn-done" data-dn-done hidden>
        <div class="dn-done-card">
            <span class="dn-done-tick" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
            <h1>Delivered</h1>
            <p>Great job. This delivery is complete.</p>
            <a href="{{ route('hub.deliveries') }}" class="dn-main is-ready"><span>Back to my deliveries</span></a>
        </div>
    </div>
</div>

{{-- the customer's note --}}
<dialog class="dn-dialog" id="dnNote" aria-labelledby="dnNoteTitle">
    <div class="dn-dialog-head">
        <span aria-hidden="true"><i class="fa-regular fa-message"></i></span>
        <strong id="dnNoteTitle">Note from the customer</strong>
    </div>
    @if (!empty($deliveryNote))
        <p>{{ $deliveryNote }}</p>
        <small>From {{ $delivery->customer_name ?? 'the customer' }}</small>
    @else
        <p class="is-empty">The customer didn't leave a note for this delivery.</p>
    @endif
    <form method="dialog"><button class="dn-main is-ready" value="ok"><span>OK</span></button></form>
</dialog>

{{-- confirm the hand-over --}}
<dialog class="dn-dialog" id="dnConfirm" aria-labelledby="dnConfirmTitle">
    <div class="dn-dialog-head">
        <span aria-hidden="true"><i class="fa-solid fa-house-circle-check"></i></span>
        <strong id="dnConfirmTitle">Hand the order over?</strong>
    </div>
    <p>Only confirm once {{ $delivery->customer_name ?: 'the customer' }} has the order in hand.</p>
    <form method="dialog" class="dn-dialog-btns">
        <button class="dn-ghost" value="cancel">Not yet</button>
        <button class="dn-main is-ready" value="ok"><span>Yes, delivered</span></button>
    </form>
</dialog>
@endsection
