@extends('layouts.hub')

@section('content')
{{--
    One order (OrderController@show, Hub → Orders → an order): where it is up to, the items per shop,
    the payment and where it is delivered. Progress comes from the shop and rider records (see details()).
    Styles: the shared .hd-* detail page + .lead-flow steps, and .ho-* in hub-ui.css.
--}}
@php
    $kes = fn ($n) => 'KES ' . rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $flow = [
        'confirmed' => ['Confirmed', 'fa-solid fa-receipt', 'Paid and sent to the shop'],
        'ready' => ['Getting ready', 'fa-solid fa-box-open', $shopCount > 1 ? 'The shops pack your items' : 'The shop packs your items'],
        'rider' => ['On the way', 'fa-solid fa-motorcycle', $riderAssigned && !$steps['rider'] ? 'A rider is heading to the shop' : 'A rider brings it to you'],
        'delivered' => ['Delivered', 'fa-solid fa-house', 'At your delivery address'],
    ];
    $current = collect($steps)->search(fn ($at) => $at === null);   // false = all done
    $placed = $order->placed_at ?? $order->created_at;
    $status = $order->cancelled_at ? 'cancelled' : ($current === false ? 'delivered' : ($order->status ?? 'placed'));
@endphp
<div class="hub-content no-sidebar hd-page ho-page">

    @include('partials.Hub.back', ['fallback' => route('hub.orders'), 'label' => 'My orders', 'class' => 'hd-back'])

    <header class="hd-head">
        <span class="hd-head-icon"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i></span>
        <div>
            <h1>Order {{ $order->order_id }}</h1>
            <p>{{ collect([$placed ? 'Placed ' . $placed->format('d M Y, g:i A') : null, $invoice?->invoice_number, $itemCount . ' ' . \Illuminate\Support\Str::plural('item', $itemCount)])->filter()->implode(' · ') }}</p>
        </div>
        <span class="hub-pill hub-pill--{{ \Illuminate\Support\Str::slug($status) }}">{{ ucwords(str_replace('_', ' ', $status)) }}</span>
    </header>

    {{-- progress --}}
    <section class="hub-card">
        <div class="ho-card-head">
            <h2 class="hub-card-title">Where it is up to</h2>
            @if ($current !== false && !$order->cancelled_at)<span class="ho-live"><i aria-hidden="true"></i> Live</span>@endif
        </div>
        <ol class="lead-flow ho-flow" aria-label="Order progress">
            @foreach ($flow as $key => [$stepLabel, $icon, $hint])
                @php
                    $at = $steps[$key];
                    $state = $at ? 'is-done' : ($key === $current ? 'is-current' : 'is-todo');
                @endphp
                <li class="{{ $state }}" @if ($state === 'is-current') aria-current="step" @endif>
                    <span class="lead-flow-dot">@if ($at)<i class="fa-solid fa-check" aria-hidden="true"></i>@else<i class="{{ $icon }}" aria-hidden="true"></i>@endif</span>
                    <span class="lead-flow-text">
                        <b>{{ $stepLabel }}</b>
                        <small>@if ($at){{ $at->isToday() ? 'Today ' . $at->format('g:i A') : $at->format('d M, g:i A') }}@else{{ $hint }}@endif</small>
                    </span>
                </li>
            @endforeach
        </ol>
    </section>

    <div class="ho-grid">

        {{-- items, per shop --}}
        <section class="hub-card ho-items">
            <h2 class="hub-card-title">Items</h2>
            @forelse ($groups as $g)
                <div class="ho-shop">
                    <div class="ho-shop-head">
                        <span class="ho-shop-icon" aria-hidden="true"><i class="fa-solid fa-store"></i></span>
                        <div>
                            <b>{{ $g['shop'] }}</b>
                            @if ($g['market'])<small>{{ $g['market'] }}</small>@endif
                        </div>
                        @if ($g['status'])<span class="ho-shop-status">{{ $g['status'] }}</span>@endif
                    </div>
                    <ul class="ho-lines">
                        @foreach ($g['items'] as $it)
                            <li>
                                <span class="ho-img">@if ($it['image'])<img src="{{ $it['image'] }}" alt="" loading="lazy" onerror="this.remove()">@endif<i class="fa-solid fa-box" aria-hidden="true"></i></span>
                                <span class="ho-name"><b>{{ $it['name'] }}</b><small>{{ $it['quantity'] }} × {{ $kes($it['unit_price']) }}</small></span>
                                <strong>{{ $kes($it['subtotal']) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="hd-text">The items of this order aren't available.</p>
            @endforelse
        </section>

        <div class="ho-side">
            {{-- payment --}}
            <section class="hub-card">
                <div class="ho-card-head">
                    <h2 class="hub-card-title">Payment</h2>
                    @if ($order->payment_status)
                        <span class="hub-pill hub-pill--{{ \Illuminate\Support\Str::slug($order->payment_status) }}">{{ ucwords(str_replace(['_', '-'], ' ', $order->payment_status)) }}</span>
                    @endif
                </div>
                <dl class="ho-sum">
                    <div><dt>Items</dt><dd>{{ $kes($order->subtotal) }}</dd></div>
                    <div><dt>Delivery</dt><dd>{{ (float) $order->delivery_fee > 0 ? $kes($order->delivery_fee) : 'Free' }}</dd></div>
                    @if ((float) $order->discount > 0)<div class="is-save"><dt>Discount</dt><dd>− {{ $kes($order->discount) }}</dd></div>@endif
                    <div class="is-total"><dt>Total</dt><dd>{{ $kes($order->total_amount) }}</dd></div>
                </dl>
                @if ($payment && $payment->mpesa_receipt)
                    <p class="ho-receipt"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> M-Pesa <b>{{ $payment->mpesa_receipt }}</b>@if ($payment->phone)<span> · {{ $payment->phone }}</span>@endif</p>
                @endif
            </section>

            {{-- delivery --}}
            <section class="hub-card">
                <h2 class="hub-card-title">Delivery</h2>
                <dl class="hd-list">
                    <div><dt>To</dt><dd>{{ $invoice?->delivery_location ?: '—' }}</dd></div>
                    <div><dt>Name</dt><dd>{{ $invoice?->name ?: '—' }}</dd></div>
                    <div><dt>Phone</dt><dd>@if ($invoice?->phone_number)<a href="tel:{{ $invoice->phone_number }}">{{ $invoice->phone_number }}</a>@else — @endif</dd></div>
                    @if ($invoice?->delivery_note || $order->delivery_note)<div><dt>Note</dt><dd>{{ $invoice?->delivery_note ?: $order->delivery_note }}</dd></div>@endif
                </dl>
            </section>

            <p class="ho-help"><i class="fa-solid fa-headset" aria-hidden="true"></i><span>Need help? Call <a href="tel:{{ preg_replace('/\D/', '', config('smartmarket.contact.phone')) }}">{{ preg_replace('/^(\d{4})(\d{3})(\d{3})$/', '$1 $2 $3', preg_replace('/\D/', '', config('smartmarket.contact.phone'))) }}</a> and quote order {{ $order->order_id }}.</span></p>
        </div>
    </div>
</div>
@endsection
