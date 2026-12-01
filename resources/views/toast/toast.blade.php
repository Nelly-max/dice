{{--
    Delivery request card for riders, on every page while a request is waiting for them
    (partials/rider-request, included by partials/theme-init in every layout).
    Driven by resources/js/rider-request.js; the alert (sound, vibration, notification) by
    resources/js/delivery-alert.js. Styles: "Rider delivery request card" in reused.css.

    Hooks: #accept (.active shows it), #pickupStore, #rqToPickup, #rqDrop, #rqTrip,
    #rqMeta, #acceptDeliveryBtn, #acceptProgress, #acceptCountdown, #rqRing, #rqLeft, [data-rq-dismiss].
--}}
<div class="toast notificationAlert rq-card" id="accept" role="alertdialog" aria-modal="false" aria-labelledby="rqTitle" aria-describedby="rqRoute">
    <div class="rq-inner">
        <div class="rq-top">
            <span class="rq-pulse" aria-hidden="true"><i class="fa-solid fa-motorcycle"></i></span>
            <div class="rq-text">
                <strong id="rqTitle">New delivery request</strong>
                <small class="rq-meta" id="rqMeta">Accept before the time runs out</small>
            </div>
            {{-- time left: ring + seconds --}}
            <span class="rq-timer" aria-hidden="true">
                <svg viewBox="0 0 44 44"><circle cx="22" cy="22" r="19" class="rq-timer-track"/><circle cx="22" cy="22" r="19" class="rq-timer-bar" id="rqRing"/></svg>
                <b id="rqLeft">15</b>
            </span>
        </div>

        {{-- the trip: shop (and how far it is from the rider) → customer's area (and the trip length) --}}
        <ol class="rq-route" id="rqRoute">
            <li class="is-pickup">
                <i aria-hidden="true"></i>
                <div>
                    <small>Pickup<span id="rqToPickup" hidden></span></small>
                    <b id="pickupStore">The shop</b>
                </div>
            </li>
            <li class="is-drop">
                <i aria-hidden="true"></i>
                <div>
                    <small>Drop-off<span id="rqTrip" hidden></span></small>
                    <b id="rqDrop">The customer</b>
                </div>
            </li>
        </ol>

        <div class="rq-actions">
            <button type="button" class="rq-skip" data-rq-dismiss aria-label="Hide this request">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn deliveryAcceptBtn rq-accept" id="acceptDeliveryBtn">
                <span class="acceptProgress" id="acceptProgress"></span>
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <span id="acceptCountdown">Accept delivery</span>
            </button>
        </div>
    </div>
</div>
