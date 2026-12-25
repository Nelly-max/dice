{{--
    Floating "expand the delivery map" button, shown on every page while the rider has a delivery
    in progress (layouts/hub and partials/rider-request). It is a plain link to /hub/navigate/{delivery},
    so it works without any script. Which deliveries count: App\Support\RiderDeliveries.
--}}
@php
    $activeDelivery = \App\Support\RiderDeliveries::current();
    $toCustomer = $activeDelivery && in_array($activeDelivery->status, \App\Support\RiderDeliveries::TO_CUSTOMER, true);
    $fabLabel = !$activeDelivery ? null : match (true) {
        $toCustomer => 'To ' . ($activeDelivery->customer_name ?: 'the customer'),
        $activeDelivery->status === 'waiting_pickup' => 'Collect: ' . ($activeDelivery->pickup_name ?: 'order ready'),
        $activeDelivery->status === 'rider_arrived_shop' => 'At ' . ($activeDelivery->pickup_name ?: 'the shop'),
        default => 'Pickup: ' . ($activeDelivery->pickup_name ?: 'shop'),
    };
@endphp

<div class="toast {{ $activeDelivery ? 'active' : '' }}" id="activeDeliveryToast">
    @if ($activeDelivery)
        <div class="bottom-toast no-sidebar">
            <div class="bottom-toast-data">
                <div class="btns">
                    <a href="{{ url('/hub/navigate/' . $activeDelivery->id) }}"
                       class="btn btn-open dm-fab"
                       id="openNavigation"
                       data-delivery-id="{{ $activeDelivery->id }}"
                       data-no-soft   {{-- the map is its own full-screen page (layouts/delivery) --}}
                       aria-label="Expand the delivery map: {{ $fabLabel }}"
                       title="Expand the delivery map">
                        <i class="fa-solid fa-up-right-and-down-left-from-center" aria-hidden="true"></i>
                        <span class="dm-fab-label">{{ $fabLabel }}</span>
                    </a>
                </div>
            </div>
        </div>
    @endif
</div>
