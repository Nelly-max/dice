/*
|--------------------------------------------------------------------------
| Rider delivery requests — on every page (Hub included)
|--------------------------------------------------------------------------
| Loaded by partials/rider-request.blade.php (from partials/theme-init, so every layout)
| for signed-in riders. The card is toast/toast.blade.php (#accept).
|
|  - checks GET /rider/delivery/request every 3 s (the server only returns a request the
|    dispatcher sent to this rider and that hasn't run out)
|  - shows the card: shop and how far it is, the customer's area and the trip length,
|    and a timer (ring + Accept button that empties as time runs out)
|  - rings / vibrates / notifies through delivery-alert.js until it is answered
|  - "Accept" posts /rider/delivery/{request}/accept, then opens /hub/navigate/{delivery}
|  - ✕ hides that request on this device (it still expires on the server as usual)
|
| Works with both soft navigations (softnav.js on the shops, hubnav.js in the Hub).
*/

import { DeliveryAlert } from './delivery-alert.js';

const POLL_MS = 3000;
const FALLBACK_SECONDS = 15;

if (!window.__riderRequestStarted) {
    window.__riderRequestStarted = true;

    const state = { req: null, end: 0, total: 0, timer: null, poll: null, busy: false, dismissed: new Set() };

    // softnav.js removes every listener / interval a page added when it swaps pages; these must
    // stay for the whole visit: listeners through its "keep" door (__snAdd), timers as timeouts
    const on = (target, type, fn, opts) => (window.__snAdd ? window.__snAdd(target, type, fn, opts) : target.addEventListener(type, fn, opts));
    const every = (fn, ms) => { let id; const loop = () => { fn(); id = setTimeout(loop, ms); }; id = setTimeout(loop, ms); return { stop: () => clearTimeout(id) }; };

    const $ = (id) => document.getElementById(id);
    const els = () => ({
        card: $('accept'),
        store: $('pickupStore'),
        toPickup: $('rqToPickup'),
        drop: $('rqDrop'),
        trip: $('rqTrip'),
        meta: $('rqMeta'),
        btn: $('acceptDeliveryBtn'),
        bar: $('acceptProgress'),
        count: $('acceptCountdown'),
        ring: $('rqRing'),
        left: $('rqLeft'),
    });

    const km = (v) => {
        const n = Number(v);
        if (v === null || v === undefined || v === '' || !Number.isFinite(n)) return null;
        return n < 1 ? `${Math.max(50, Math.round((n * 1000) / 50) * 50)} m` : `${n.toFixed(1)} km`;
    };
    const RING = 2 * Math.PI * 19;   // circle r=19 in the timer svg

    /* ---------------- card ---------------- */

    function fill(req) {
        const e = els();
        if (e.store) e.store.textContent = req.pickup_store || 'The shop';

        const toPickup = km(req.to_pickup_km);
        if (e.toPickup) { e.toPickup.textContent = toPickup ? `${toPickup} away` : ''; e.toPickup.hidden = !toPickup; }

        if (e.drop) e.drop.textContent = req.dropoff_area || (req.customer_name ? `${req.customer_name}'s place` : 'The customer');
        const trip = km(req.trip_km ?? req.distance);
        if (e.trip) { e.trip.textContent = trip ? `${trip} trip` : ''; e.trip.hidden = !trip; }

        if (e.meta) e.meta.textContent = 'Accept before the time runs out';
    }

    function tick() {
        const e = els();
        const left = state.end - Date.now();
        if (left <= 0) { hide(); return; }
        const share = Math.max(0, Math.min(1, left / state.total));
        const secs = Math.ceil(left / 1000);
        if (e.bar) e.bar.style.width = `${share * 100}%`;
        if (e.ring) e.ring.style.strokeDashoffset = String(RING * (1 - share));
        if (e.left) e.left.textContent = String(secs);
        if (e.count && !state.busy) e.count.textContent = `Accept delivery`;
        e.card?.classList.toggle('is-late', secs <= 5);
    }

    function show(req) {
        const e = els();
        if (!e.card) return;

        const fresh = !state.req || state.req.id !== req.id;
        state.req = req;
        fill(req);

        if (fresh) {
            // the server's own count of seconds left (a phone's clock may be off)
            const secs = Number.isFinite(Number(req.expires_in)) && req.expires_in !== null
                ? Number(req.expires_in)
                : ((Date.parse(req.expires_at) - Date.now()) / 1000 || FALLBACK_SECONDS);
            state.end = Date.now() + Math.max(1, secs) * 1000;
            state.total = Math.max(1000, state.end - Date.now());
        }
        if (e.ring) e.ring.style.strokeDasharray = String(RING);
        if (e.btn) e.btn.disabled = false;
        e.card.classList.add('active');
        DeliveryAlert.start({
            store: req.pickup_store || '',
            meta: [km(req.to_pickup_km) ? `${km(req.to_pickup_km)} away` : null, km(req.trip_km ?? req.distance) ? `${km(req.trip_km ?? req.distance)} trip` : null].filter(Boolean).join(' · '),
        });

        state.timer?.stop();
        tick();
        state.timer = every(tick, 250);
    }

    function hide() {
        const { card, btn } = els();
        state.timer?.stop();
        state.timer = null;
        state.req = null;
        DeliveryAlert.stop();
        card?.classList.remove('active', 'is-late');
        if (btn) btn.disabled = false;
    }

    /* ---------------- server ---------------- */

    async function check() {
        if (state.busy) return;
        try {
            const res = await fetch('/rider/delivery/request', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!res.ok) return;
            const data = await res.json();

            if (data.success && data.request?.id && !state.dismissed.has(data.request.id)) {
                if (!state.req || state.req.id !== data.request.id) show(data.request);
                else fill(data.request);                      // distances can change as the rider moves
            } else if (state.req) {
                hide();          // taken by someone else, cancelled or expired
            }
        } catch {
            /* offline for a moment: try again on the next round */
        }
    }

    async function accept() {
        const req = state.req;
        const { btn, count } = els();
        if (!req || state.busy) return;

        state.busy = true;
        if (btn) btn.disabled = true;
        if (count) count.textContent = 'Accepting…';
        DeliveryAlert.stop();

        try {
            const res = await fetch(`/rider/delivery/${encodeURIComponent(req.id)}/accept`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: '{}',
            });
            const data = await res.json().catch(() => ({}));

            if (!res.ok || !data.success) {
                hide();
                window.notify?.error(data.message && !/no query results/i.test(data.message)
                    ? data.message
                    : 'This delivery is no longer available. It may have expired or gone to another rider.', { title: 'Not accepted' });
                return;
            }

            try { localStorage.setItem('activeDeliveryId', String(req.delivery_id)); } catch { /* */ }
            state.timer?.stop();
            if (count) count.textContent = 'Accepted · opening the map…';
            window.location.href = `/hub/navigate/${encodeURIComponent(req.delivery_id)}`;
        } catch {
            if (btn) btn.disabled = false;
            if (count) count.textContent = 'Accept delivery';
            window.notify?.error('Check your connection and try again.', { title: 'Network error' });
        } finally {
            state.busy = false;
        }
    }

    on(document, 'click', (e) => {
        if (!e.target.closest) return;
        if (e.target.closest('#accept #acceptDeliveryBtn')) {
            e.preventDefault();
            accept();
            return;
        }
        if (e.target.closest('#accept [data-rq-dismiss]')) {
            e.preventDefault();
            if (state.req) state.dismissed.add(state.req.id);
            hide();
            return;
        }
        // floating map button (a delivery in progress): back to the map
        const open = e.target.closest('#openNavigation');
        if (open && !open.getAttribute('href')) {
            e.preventDefault();
            let id = open.dataset.deliveryId;
            if (!id) { try { id = localStorage.getItem('activeDeliveryId'); } catch { /* */ } }
            if (id) window.location.href = `/hub/navigate/${encodeURIComponent(id)}`;
        }
    });

    // remember the last page so "minimise" on the map can bring the rider back here
    const remember = () => { try { sessionStorage.setItem('riderLastPage', location.href); } catch { /* */ } };
    remember();

    // after a soft page change the card is new (shops) or the same (Hub): show the request again
    const afterNav = () => { remember(); if (state.req) show(state.req); else check(); };
    on(document, 'softnav:after', afterNav);
    on(document, 'hubnav:after', afterNav);

    // check now, then every few seconds; straight away when the tab comes back
    const begin = () => {
        if (!document.getElementById('accept')) return;
        check();
        state.poll?.stop();
        state.poll = every(check, POLL_MS);
    };
    on(document, 'visibilitychange', () => { if (!document.hidden) check(); });

    if (document.readyState === 'loading') on(document, 'DOMContentLoaded', begin);
    else begin();
}
