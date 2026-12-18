@extends('layouts.flow')

@section('title', 'Order placed')
@section('heading', 'Order #' . $order->order_id)
@section('back', $shopping['homeUrl'])

@section('content')
{{--
    Order placed (OrderController@orderPlaced). Styles: .op-* in flow.css, in the colour of the
    subdivision the customer shopped in (--accent).
    $steps: when each step happened (null = not yet): confirmed, ready (a shop accepted),
    rider (picked up / dispatched), delivered.
--}}
@php
    $kes = fn ($n) => 'KES ' . rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $firstName = trim(explode(' ', (string) ($invoice->name ?? $customer->name ?? ''))[0]);

    // the step the order is on now = the first one not done yet
    $labels = [
        'confirmed' => ['Order confirmed', 'Payment received and the order is in', 'fa-solid fa-receipt'],
        'ready' => [$shopCount > 1 ? 'Shops get your items ready' : 'Shop gets your items ready', $shopCount > 1 ? "{$shopCount} shops are packing your order" : 'They pack your order', 'fa-solid fa-box-open'],
        'rider' => ['Rider on the way', $riderAssigned ? 'A rider is heading to collect it' : 'A rider picks up your order', 'fa-solid fa-motorcycle'],
        'delivered' => ['Delivered', 'To ' . ($invoice->delivery_location ?? 'your delivery address'), 'fa-solid fa-house'],
    ];
    $current = collect($steps)->search(fn ($at) => $at === null);   // false = all done
    $done = $current === false;
@endphp

<div class="wrapper fl-page op">

    {{-- hero --}}
    <section class="op-hero" aria-labelledby="op-title">
        <div class="op-tick" aria-hidden="true">
            <svg viewBox="0 0 52 52"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16"/></svg>
        </div>
        <div class="op-hero-text">
            <span class="op-chip">{{ $done ? 'Delivered' : 'Order placed' }}</span>
            <h1 id="op-title">{{ $done ? 'Enjoy your order' : 'Thank you' }}{{ $firstName ? ', ' . $firstName : '' }}!</h1>
            <p>{{ $done ? 'Your order has been delivered.' : "We've got your order and we'll keep you posted as it moves." }}</p>
        </div>
        <dl class="op-hero-facts">
            <div><dt>Order no.</dt><dd>{{ $order->order_id }}</dd></div>
            <div><dt>Paid</dt><dd>{{ $kes($payment->amount ?? $order->total_amount) }}</dd></div>
            <div><dt>Items</dt><dd>{{ $itemCount ?: '—' }}</dd></div>
        </dl>
    </section>

    <div class="op-grid">

        {{-- progress --}}
        <section class="op-card op-track" aria-labelledby="op-track-h">
            <header class="op-card-head">
                <h2 id="op-track-h">Order progress</h2>
                @if (!$done)<span class="op-live"><i aria-hidden="true"></i> Live</span>@endif
            </header>

            <ol class="op-steps">
                @foreach ($labels as $key => [$title, $note, $icon])
                    @php
                        $at = $steps[$key];
                        $state = $at ? 'is-done' : ($key === $current ? 'is-now' : '');
                    @endphp
                    <li class="{{ $state }}">
                        <b aria-hidden="true">@if ($at)<i class="fa-solid fa-check"></i>@else<i class="{{ $icon }}"></i>@endif</b>
                        <div>
                            <strong>{{ $title }}</strong>
                            <small>{{ $key === $current ? ($key === 'ready' ? 'Next step · ' : 'Now · ') : '' }}{{ $note }}</small>
                        </div>
                        @if ($at)<time datetime="{{ $at->toIso8601String() }}">{{ $at->isToday() ? $at->format('g:i a') : $at->format('j M, g:i a') }}</time>@endif
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- summary --}}
        <aside class="op-side">
            <section class="op-card" aria-labelledby="op-pay-h">
                <header class="op-card-head"><h2 id="op-pay-h">Payment</h2>
                    <span class="op-paid"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Paid</span>
                </header>
                <dl class="op-lines">
                    <div><dt>Items ({{ $itemCount }})</dt><dd>{{ $kes($order->subtotal) }}</dd></div>
                    <div><dt>Delivery</dt><dd>{{ (float) $order->delivery_fee > 0 ? $kes($order->delivery_fee) : 'Free' }}</dd></div>
                    @if ((float) $order->discount > 0)<div class="is-save"><dt>Discount</dt><dd>− {{ $kes($order->discount) }}</dd></div>@endif
                    <div class="is-total"><dt>Total paid</dt><dd>{{ $kes($payment->amount ?? $order->total_amount) }}</dd></div>
                </dl>
                @if ($payment && $payment->mpesa_receipt)
                    <p class="op-receipt"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> M-Pesa <b>{{ $payment->mpesa_receipt }}</b>@if ($payment->phone) · {{ $payment->phone }}@endif</p>
                @endif
            </section>

            @if ($invoice && ($invoice->delivery_location || $invoice->phone_number))
                <section class="op-card op-where" aria-labelledby="op-where-h">
                    <header class="op-card-head"><h2 id="op-where-h">Delivering to</h2></header>
                    @if ($invoice->delivery_location)<p><i class="fa-solid fa-location-dot" aria-hidden="true"></i> {{ $invoice->delivery_location }}</p>@endif
                    @if ($invoice->phone_number)<p><i class="fa-solid fa-phone" aria-hidden="true"></i> {{ $invoice->name ? $invoice->name . ' · ' : '' }}{{ $invoice->phone_number }}</p>@endif
                    @if ($invoice->delivery_note)<p class="op-note"><i class="fa-regular fa-note-sticky" aria-hidden="true"></i> {{ $invoice->delivery_note }}</p>@endif
                </section>
            @endif

            <div class="op-actions">
                <a href="{{ route('hub.orders') }}" class="op-btn is-solid"><i class="fa-solid fa-list-ul" aria-hidden="true"></i> My orders</a>
                <a href="{{ $shopping['homeUrl'] }}" class="op-btn"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Keep shopping</a>
            </div>
        </aside>
    </div>

    {{-- help --}}
    <section class="op-help" aria-label="Help">
        <span class="op-help-icon" aria-hidden="true"><i class="fa-solid fa-headset"></i></span>
        <p><b>Need help with this order?</b> Call us on <a href="tel:{{ preg_replace('/\D/', '', config('smartmarket.contact.phone')) }}">{{ preg_replace('/^(\d{4})(\d{3})(\d{3})$/', '$1 $2 $3', preg_replace('/\D/', '', config('smartmarket.contact.phone'))) }}</a> and quote order no. {{ $order->order_id }}.</p>
        <span class="op-socials">
            <a href="#" aria-label="YouTube"><i class="fa-brands fa-youtube" aria-hidden="true"></i></a>
            <a href="#" aria-label="TikTok"><i class="fa-brands fa-tiktok" aria-hidden="true"></i></a>
            <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram" aria-hidden="true"></i></a>
            <em>@smartmarket_ke</em>
        </span>
    </section>

</div>

@endsection
