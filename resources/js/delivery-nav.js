/*
|--------------------------------------------------------------------------
| Rider delivery map  (Hub/deliveryMap.blade.php, layouts/delivery)
|--------------------------------------------------------------------------
| - live GPS: moves the rider's motorbike marker, sends the position to the server
|   (POST /rider/location/update, every ~8 s or 25 m) and keeps the screen on
| - route + time / distance / arrival to the shop, then to the customer
|   (Google Directions; re-routed when the rider leaves the route)
| - one main button per stage:
|     rider_assigned      I'm at the shop        → /arrived-shop (within ~100 m)
|     rider_arrived_shop  waiting for hand-over  (checks /state every 5 s)
|     waiting_pickup      Got it, start delivery → /pickup then /start
|     picked_up           Start the trip         → /start
|     on_transit          Delivered              → /deliver (within ~300 m, after a confirm)
| - minimise goes back to the Hub (the floating map button there reopens this page)
*/

import './notify.js';   // window.notify toasts

const root = document.getElementById('dn');

const S = {
    id: root?.dataset.id,
    status: root?.dataset.status || '',
    toCustomer: (() => { try { return JSON.parse(root?.dataset.toCustomer || '[]'); } catch { return ['picked_up', 'on_transit', 'delivering']; } })(),
    pickup: point(root?.dataset.pickupLat, root?.dataset.pickupLng),
    dropoff: point(root?.dataset.dropoffLat, root?.dataset.dropoffLng),
    me: point(root?.dataset.riderLat, root?.dataset.riderLng),   // last known (server) until the GPS answers
    accuracy: null,
    heading: null,
    gpsLive: false,

    map: null,
    marks: {},
    route: { line: null, casing: null, path: [], total: { m: 0, s: 0 }, at: 0, target: null, busy: false },
    follow: true,
    view: 'drive',   // drive | route (route button)
    face: false,     // drive view turned to face the way the rider is going (route button)
    sentAt: 0,
    sentPos: null,
    busy: false,
    wake: null,
    timers: {},
};

const $ = (sel) => root?.querySelector(sel);
const ends = $('[data-dn-ends]')?.dataset || {};

function point(lat, lng) {
    const a = parseFloat(lat), b = parseFloat(lng);
    return Number.isFinite(a) && Number.isFinite(b) && !(a === 0 && b === 0) ? { lat: a, lng: b } : null;
}

/* ------------------------------------------------------------------ map looks */

const LIGHT = [
    { featureType: 'poi', elementType: 'labels.icon', stylers: [{ visibility: 'off' }] },
    { featureType: 'poi.business', stylers: [{ visibility: 'off' }] },
    { featureType: 'transit', stylers: [{ visibility: 'off' }] },
];
const DARK = [
    ...LIGHT,
    { elementType: 'geometry', stylers: [{ color: '#1d2329' }] },
    { elementType: 'labels.text.fill', stylers: [{ color: '#9aa7b2' }] },
    { elementType: 'labels.text.stroke', stylers: [{ color: '#1d2329' }] },
    { featureType: 'road', elementType: 'geometry', stylers: [{ color: '#2e3842' }] },
    { featureType: 'road.highway', elementType: 'geometry', stylers: [{ color: '#3d4a55' }] },
    { featureType: 'water', elementType: 'geometry', stylers: [{ color: '#0f1a24' }] },
];

/* ------------------------------------------------------------------ stage */

const STAGES = {
    rider_assigned:     { to: 'pickup',  chip: 'To the shop',            icon: 'fa-store',     step: 'to_shop' },
    rider_arrived_shop: { to: 'pickup',  chip: 'At the shop',            icon: 'fa-box',       step: 'at_shop' },
    waiting_pickup:     { to: 'pickup',  chip: 'Order ready to collect', icon: 'fa-box',       step: 'at_shop' },
    picked_up:          { to: 'dropoff', chip: 'To the customer',        icon: 'fa-motorcycle', step: 'to_customer' },
    on_transit:         { to: 'dropoff', chip: 'To the customer',        icon: 'fa-motorcycle', step: 'to_customer' },
    delivering:         { to: 'dropoff', chip: 'To the customer',        icon: 'fa-motorcycle', step: 'to_customer' },
    delivered:          { to: null,      chip: 'Delivered',              icon: 'fa-check',     step: 'delivered' },
};
const stage = () => STAGES[S.status] || (S.toCustomer.includes(S.status) ? STAGES.on_transit : STAGES.rider_assigned);
const target = () => (stage().to === 'dropoff' ? S.dropoff : stage().to === 'pickup' ? S.pickup : null);

const NEAR_SHOP = 100;      // metres (the server checks 100 m)
const NEAR_CUSTOMER = 300;  // metres (the server checks 300 m)

/* ------------------------------------------------------------------ helpers */

function meters(a, b) {
    if (!a || !b) return Infinity;
    const R = 6371000, r = Math.PI / 180;
    const dLat = (b.lat - a.lat) * r, dLng = (b.lng - a.lng) * r;
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
}
function bearing(a, b) {
    const r = Math.PI / 180;
    const y = Math.sin((b.lng - a.lng) * r) * Math.cos(b.lat * r);
    const x = Math.cos(a.lat * r) * Math.sin(b.lat * r) - Math.sin(a.lat * r) * Math.cos(b.lat * r) * Math.cos((b.lng - a.lng) * r);
    return (Math.atan2(y, x) / r + 360) % 360;
}
const fmtDist = (m) => (!Number.isFinite(m) ? '—' : m < 995 ? `${Math.max(10, Math.round(m / 10) * 10)} m` : `${(m / 1000).toFixed(m < 9950 ? 1 : 0)} km`);
const fmtTime = (s) => (!Number.isFinite(s) ? '—' : s < 60 ? '1 min' : s < 3600 ? `${Math.round(s / 60)} min` : `${Math.floor(s / 3600)} h ${Math.round((s % 3600) / 60)} min`);
const fmtClock = (d) => d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

function say(message, type = 'info') {
    if (window.notify && window.notify[type]) window.notify[type](message);
    else if (window.notify?.show) window.notify.show(message, type);
    else console[type === 'error' ? 'warn' : 'log']('[delivery]', message);
}

async function api(url, method = 'GET', body = null) {
    const res = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(method !== 'GET' ? { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } : {}),
        },
        body: body ? JSON.stringify(body) : null,
        cache: 'no-store',
        credentials: 'same-origin',
    });
    let data = {};
    try { data = await res.json(); } catch { /* not JSON */ }
    if (!res.ok || data.success === false) {
        const err = new Error(data.message || `Something went wrong (${res.status}).`);
        err.data = data; err.status = res.status;
        throw err;
    }
    return data;
}

/* ------------------------------------------------------------------ map */

function initMap() {
    if (!root || !window.google?.maps || S.map) return;
    const start = S.me || S.pickup || S.dropoff || { lat: -1.286389, lng: 36.817223 };

    // GOOGLE_MAPS_MAP_ID: a vector map, which can turn to face the way the rider is going and tilt.
    // Without one Google gives a flat map that can't turn: Google's own DEMO_MAP_ID keeps it working
    // until a Map ID of our own (Cloud Console > Map Management, type Vector) is set in .env.
    const mapId = root.dataset.mapId || 'DEMO_MAP_ID';
    S.map = new google.maps.Map(document.getElementById('dnMap'), {
        center: start,
        zoom: 16,
        disableDefaultUI: true,
        clickableIcons: false,
        gestureHandling: 'greedy',
        keyboardShortcuts: false,
        ...(mapId
            ? { mapId, renderingType: google.maps.RenderingType?.VECTOR, colorScheme: document.body.classList.contains('dark-mode') ? 'DARK' : 'LIGHT' }
            : { styles: document.body.classList.contains('dark-mode') ? DARK : LIGHT }),
    });

    // the rider leaves follow mode by moving the map
    S.map.addListener('dragstart', () => { if (S.view === 'drive') { S.follow = false; viewButtons(); } });

    S.marks.pickup = S.pickup && new google.maps.Marker({ map: S.map, position: S.pickup, icon: pin('#16a34a', ''), title: ends.pickupName, zIndex: 5 });
    S.marks.dropoff = S.dropoff && new google.maps.Marker({ map: S.map, position: S.dropoff, icon: pin('#e5484d', ''), title: ends.customerName, zIndex: 5 });
    S.marks.accuracy = new google.maps.Circle({ map: S.map, center: start, radius: 0, strokeOpacity: 0, fillColor: '#2563eb', fillOpacity: 0.12, clickable: false });
    S.marks.me = new google.maps.Marker({ map: S.map, position: start, icon: riderIcon(), zIndex: 10, visible: !!S.me, title: 'You', optimized: false });

    render();
    viewButtons();
    if (S.me) { route(true); followCamera(); } else overview();
}

function pin(color, glyph) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="40" height="50" viewBox="0 0 40 50">
        <path d="M20 49s16-15.4 16-28A16 16 0 0 0 4 21c0 12.6 16 28 16 28z" fill="${color}" stroke="#fff" stroke-width="3"/>
        <circle cx="20" cy="20" r="7" fill="#fff"/></svg>`;
    return { url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg), scaledSize: new google.maps.Size(40, 50), anchor: new google.maps.Point(20, 49) };
}

/** the rider on the map: the motorbike marker (public/img/motorbike.png), centred on the position */
const RIDER_ICON = '/img/motorbike.png';
function riderIcon() {
    return { url: RIDER_ICON, scaledSize: new google.maps.Size(42, 42), anchor: new google.maps.Point(21, 21) };
}

/** the sheet covers the bottom of the map: keep the rider above it */
const wide = () => window.innerWidth >= 900;   // the sheet is a side panel (delivery-nav.css)

function sheetOffset() {
    if (wide()) return 0;
    const sheet = $('[data-dn-sheet]');
    return sheet ? Math.min(sheet.getBoundingClientRect().height, window.innerHeight * 0.6) : 0;
}

/*
| Camera: two views, switched with the route button (top right)
|   drive  – follows the rider, close in, turned to face the way they're going and tilted
|   route  – the whole delivery: the rider, the shop and the customer, and the route
| Moving the map by hand stops following; the blue button brings the drive view back.
*/
const vector = () => !!S.map && typeof S.map.getRenderingType === 'function'
    && S.map.getRenderingType() === google.maps.RenderingType?.VECTOR;

/*
| Drive view faces the way the rider is going (heading up), like before: the map turns with the
| rider's direction. The turn is eased and takes the short way round (350° → 10° is 20°, not 340°).
*/
function camHeading() {
    const cur = S.map.getHeading() || 0;
    const want = S.face ? S.heading : 0;      // north up until the route button turns the map
    if (!Number.isFinite(want)) return cur;
    let d = ((want - cur + 540) % 360) - 180;
    if (Math.abs(d) < 3) return cur;          // tiny wobbles of the GPS heading: keep still
    return (cur + d * 0.35 + 360) % 360;
}

function followCamera() {
    if (!S.map || !S.follow || !S.me || S.view !== 'drive') return;
    if (vector()) {
        S.map.moveCamera({ center: S.me, zoom: Math.max(S.map.getZoom() || 0, 17.5), tilt: 45, heading: camHeading() });
        return;
    }
    S.map.panTo(S.me);
    if ((S.map.getZoom() || 0) < 16) S.map.setZoom(17);
    if (wide()) { S.map.panBy(-200, 0); return; }   // keep the rider clear of the side panel
    const off = sheetOffset() / 2 - 40;
    if (off > 0) S.map.panBy(0, off);
}

function setFollow(on) {
    S.follow = on;
    if (on) S.view = 'drive';
    viewButtons();
    if (on) glideCamera(() => followCamera());
}

/** the whole delivery on screen */
function overview() {
    if (!S.map) return;
    const b = new google.maps.LatLngBounds();
    const pts = [S.me, S.dropoff, stage().to === 'pickup' ? S.pickup : null, ...S.route.path].filter(Boolean);
    pts.forEach((p) => b.extend(p));
    if (b.isEmpty()) return;
    S.follow = false;
    S.view = 'route';
    viewButtons();
    if (vector()) S.map.moveCamera({ tilt: 0, heading: 0 });
    S.map.fitBounds(b, wide() ? { top: 70, left: 440, right: 80, bottom: 50 } : { top: 100, left: 50, right: 80, bottom: sheetOffset() + 40 });
    // a short route would zoom right in: keep some streets around it
    google.maps.event.addListenerOnce(S.map, 'idle', () => { if (S.map.getZoom() > 17) S.map.setZoom(17); });
}

/*
| The route button, tap by tap:
|   driving view (north up) → turned to face the way you're going → the whole route → driving view …
| The recenter button shows only after moving the map by hand.
*/
function toggleView() {
    if (S.view === 'route') { S.face = false; setFollow(true); return; }
    if (!S.face) {
        S.face = true;
        if (!Number.isFinite(S.heading) && S.me && S.route.path.length > 1) S.heading = bearing(S.me, S.route.path[1]);   // standing still: face along the route
        setFollow(true);
        return;
    }
    S.face = false;
    overview();
}

function viewButtons() {
    const r = $('[data-dn-overview]');
    if (r) {
        const route = S.view === 'route';
        const facing = !route && S.face;
        r.classList.toggle('is-on', route || facing);
        r.innerHTML = `<i class="fa-solid ${route ? 'fa-location-arrow' : facing ? 'fa-map' : 'fa-route'}" aria-hidden="true"></i>`;
        const label = route ? 'Back to the driving view' : facing ? 'See the whole route' : 'Face the way you are going';
        r.setAttribute('aria-label', label);
        r.title = label;
    }
    const c = $('[data-dn-recenter]');
    if (c) c.hidden = S.follow || S.view === 'route';
}

/** a soft camera move into the drive view (vector maps: zoom / tilt glide; others: Google's pan) */
function glideCamera(done) {
    if (!vector() || !S.me) { done(); return; }
    const from = { c: S.map.getCenter(), z: S.map.getZoom() || 16, t: S.map.getTilt() || 0, h: S.map.getHeading() || 0 };
    const to = { z: Math.max(from.z, 17.5), t: 45, h: !S.face ? 0 : Number.isFinite(S.heading) ? S.heading : from.h };
    const turn = ((to.h - from.h + 540) % 360) - 180;   // the short way round
    const t0 = performance.now(), ms = 900;
    cancelAnimationFrame(S.timers.cam);
    const ease = (k) => 1 - Math.pow(1 - k, 3);
    const step = (t) => {
        const k = ease(Math.min(1, (t - t0) / ms));
        S.map.moveCamera({
            center: { lat: from.c.lat() + (S.me.lat - from.c.lat()) * k, lng: from.c.lng() + (S.me.lng - from.c.lng()) * k },
            zoom: from.z + (to.z - from.z) * k,
            tilt: from.t + (to.t - from.t) * k,
            heading: (from.h + turn * k + 360) % 360,
        });
        if (k < 1) S.timers.cam = requestAnimationFrame(step); else done();
    };
    S.timers.cam = requestAnimationFrame(step);
}

/* ------------------------------------------------------------------ route */

let directions = null;

/** Google's encoded polyline → [{lat, lng}] */
function decodePolyline(str) {
    const pts = [];
    let i = 0, lat = 0, lng = 0;
    while (i < str.length) {
        for (const k of [0, 1]) {
            let shift = 0, out = 0, b;
            do { b = str.charCodeAt(i++) - 63; out |= (b & 0x1f) << shift; shift += 5; } while (b >= 0x20);
            const d = out & 1 ? ~(out >> 1) : out >> 1;
            if (k === 0) lat += d; else lng += d;
        }
        pts.push({ lat: lat / 1e5, lng: lng / 1e5 });
    }
    return pts;
}

async function route(force = false) {
    const to = target();
    if (!S.map || !S.me || !to) { clearRoute(); return; }
    const now = Date.now();
    if (S.route.busy) return;
    if (!force && now - S.route.at < 15000) return;   // at most every 15 s
    S.route.busy = true;
    S.route.at = now;

    try {
        // 1) the server: Google Routes for a MOTORBIKE (two-wheeler roads), the shortest of its
        //    routes (Api\V1\RiderController::route, the same one the app uses)
        let got = null;
        if (root.dataset.urlRoute) {
            try {
                const u = `${root.dataset.urlRoute}?from=${S.me.lat.toFixed(6)},${S.me.lng.toFixed(6)}&to=${to.lat.toFixed(6)},${to.lng.toFixed(6)}`;
                const r = (await api(u))?.data;
                if (r?.polyline) got = { path: decodePolyline(r.polyline), m: r.meters, s: r.seconds };
            } catch (e) { console.warn('[delivery] motorbike route', e?.message || e); }
        }
        // 2) otherwise Google Directions in the browser (car roads): the shortest of its alternatives
        if (!got) {
            directions ??= new google.maps.DirectionsService();
            const ask = { origin: S.me, destination: to, travelMode: google.maps.TravelMode.DRIVING, provideRouteAlternatives: true };
            let res;
            try {
                // with live traffic where the key allows it
                res = await directions.route({ ...ask, drivingOptions: { departureTime: new Date(), trafficModel: 'bestguess' } });
            } catch {
                res = await directions.route(ask);
            }
            const leg = res.routes.map((x) => x.legs[0]).sort((a, b) => a.distance.value - b.distance.value)[0];
            const path = [];
            leg.steps.forEach((st) => st.path.forEach((p) => path.push({ lat: p.lat(), lng: p.lng() })));
            got = { path, m: leg.distance.value, s: (leg.duration_in_traffic || leg.duration).value };
        }
        S.route.path = got.path;
        S.route.total = { m: got.m, s: got.s };
        S.route.target = to;
        drawRoute();
        progress();
        if (force && S.view === 'route') overview();
    } catch (e) {
        // no route (no key / quota / offline): a straight line keeps the map useful
        console.warn('[delivery] route', e?.code || e?.message || e);
        S.route.path = [S.me, to];
        const m = meters(S.me, to);
        S.route.total = { m: m * 1.3, s: (m * 1.3) / 6.5 };   // ~23 km/h in town
        S.route.target = to;
        drawRoute(true);
        progress();
    } finally {
        S.route.busy = false;
    }
}

function drawRoute(straight = false) {
    if (!S.map) return;
    S.route.casing ??= new google.maps.Polyline({ map: S.map, strokeColor: '#1e3a8a', strokeOpacity: 0.35, strokeWeight: 10, zIndex: 1 });
    S.route.line ??= new google.maps.Polyline({ map: S.map, strokeColor: '#2563eb', strokeOpacity: 1, strokeWeight: 6, zIndex: 2 });
    S.route.line.setOptions(straight
        ? { strokeOpacity: 0, icons: [{ icon: { path: 'M 0,-1 0,1', strokeOpacity: 1, scale: 3, strokeColor: '#2563eb' }, offset: '0', repeat: '14px' }] }
        : { strokeOpacity: 1, icons: [] });
    S.route.casing.setVisible(!straight);
    S.route.casing.setPath(S.route.path);
    S.route.line.setPath(S.route.path);
}

function clearRoute() {
    S.route.path = [];
    S.route.line?.setPath([]);
    S.route.casing?.setPath([]);
    progress();
}

/** what's left of the route from where the rider is now: distance, time, arrival; and re-route when off it */
function progress() {
    const path = S.route.path;
    const to = target();
    if (!S.me || !to || path.length < 2) {
        // no route yet: straight line × 1.3 at ~23 km/h (town riding)
        const m = to && S.me ? meters(S.me, to) : NaN;
        setEta(m, (m * 1.3) / 6.5);
        return;
    }
    // nearest point of the route
    let best = 0, bestD = Infinity;
    for (let i = 0; i < path.length; i++) {
        const d = meters(S.me, path[i]);
        if (d < bestD) { bestD = d; best = i; }
    }
    let left = meters(S.me, path[best]);
    for (let i = best; i < path.length - 1; i++) left += meters(path[i], path[i + 1]);

    let whole = 0;
    for (let i = 0; i < path.length - 1; i++) whole += meters(path[i], path[i + 1]);
    const share = whole > 0 ? Math.min(1, left / whole) : 1;
    setEta(left, S.route.total.s * share);

    // off the route by more than 60 m (or the GPS margin): new route
    if (bestD > Math.max(60, Math.min(S.accuracy || 0, 120))) route();
    // the trimmed route behind the rider is drawn away
    if (best > 0 && S.route.line) {
        const rest = [S.me, ...path.slice(best)];
        S.route.line.setPath(rest);
        S.route.casing?.setPath(rest);
    }
}

function setEta(m, s) {
    $('[data-dn-dist]').textContent = fmtDist(m);
    $('[data-dn-time]').textContent = fmtTime(s);
    $('[data-dn-arrive]').textContent = Number.isFinite(s) ? fmtClock(new Date(Date.now() + s * 1000)) : '—';
    updateMain();
}

/* ------------------------------------------------------------------ GPS */

function startGps() {
    if (!('geolocation' in navigator)) { gpsProblem('This phone has no GPS in the browser. Use Google Maps instead.'); return; }
    if (!window.isSecureContext) { gpsProblem('Location needs the secure (https) address of the site.'); return; }
    gpsProblem(S.me ? null : 'Waiting for your location…');

    S.timers.watch = navigator.geolocation.watchPosition(onFix, (err) => {
        gpsProblem(err.code === 1
            ? 'Location is blocked. Allow location for this site in your browser settings.'
            : 'Can\'t get your location right now. Move to open sky.');
    }, { enableHighAccuracy: true, maximumAge: 2000, timeout: 20000 });
}

function onFix(pos) {
    const c = pos.coords;
    const next = { lat: c.latitude, lng: c.longitude };
    // a very rough fix right after a good one is ignored (indoors, wifi-only)
    if (S.gpsLive && c.accuracy > 150 && (S.accuracy || 999) < 60) return;

    const prev = S.me;
    S.me = next;
    S.accuracy = c.accuracy;
    S.gpsLive = true;
    gpsProblem(null);

    // heading: the phone's own when moving, otherwise from the last two fixes
    if (Number.isFinite(c.heading) && (c.speed || 0) > 1) S.heading = c.heading;
    else if (prev && meters(prev, next) > 8) S.heading = bearing(prev, next);

    if (S.marks.me) {
        S.marks.me.setVisible(true);
        glide(S.marks.me, prev || next, next);
        S.marks.accuracy.setCenter(next);
        S.marks.accuracy.setRadius(Math.min(c.accuracy, 200));
    }

    if (!S.route.path.length) route(true); else progress();
    if (!vector()) followCamera();
    send(next);
}

/** smooth move of the rider's marker between fixes */
function glide(marker, from, to) {
    const t0 = performance.now(), ms = 700;
    cancelAnimationFrame(S.timers.glide);
    const step = (t) => {
        const k = Math.min(1, (t - t0) / ms);
        const p = { lat: from.lat + (to.lat - from.lat) * k, lng: from.lng + (to.lng - from.lng) * k };
        marker.setPosition(p);
        if (vector() && S.follow && S.view === 'drive') S.map.moveCamera({ center: p, heading: camHeading() });   // camera rides along, turned to the way the rider goes
        if (k < 1) S.timers.glide = requestAnimationFrame(step);
    };
    S.timers.glide = requestAnimationFrame(step);
}

/** tell the server where the rider is (it checks arrival with it) */
async function send(p, now = false) {
    const due = now || Date.now() - S.sentAt > 8000 || meters(S.sentPos, p) > 25;
    if (!due || !root.dataset.urlLocation) return;
    S.sentAt = Date.now(); S.sentPos = p;
    try { await api(root.dataset.urlLocation, 'POST', { latitude: p.lat, longitude: p.lng, accuracy: S.accuracy, heading: S.heading }); }
    catch (e) { console.warn('[delivery] location not sent', e.message); }
}

function gpsProblem(text) {
    const box = $('[data-dn-gps]');
    if (!box) return;
    box.hidden = !text;
    if (text) $('[data-dn-gps-text]').textContent = text;
}

/** keep the screen on while the map is open (where the phone allows it) */
async function keepAwake() {
    try { if ('wakeLock' in navigator && document.visibilityState === 'visible') S.wake = await navigator.wakeLock.request('screen'); }
    catch { /* not allowed: fine */ }
}

/* ------------------------------------------------------------------ the sheet */

function render() {
    const st = stage();
    const to = st.to;
    const chip = $('[data-dn-chip]');
    if (chip) chip.textContent = st.chip;
    const ci = $('[data-dn-chip-icon]');
    if (ci) ci.className = `fa-solid ${st.icon}`;

    const pick = to !== 'dropoff';
    $('[data-dn-dest-kicker]').textContent = pick ? 'Pickup' : 'Drop-off';
    $('[data-dn-dest-name]').textContent = pick ? ends.pickupName : ends.customerName;
    const place = $('[data-dn-dest-place]');
    place.textContent = pick ? '' : (ends.customerPlace || '');
    place.hidden = !place.textContent;
    $('[data-dn-dest-icon]').className = `dn-dest-icon ${pick ? 'is-pickup' : 'is-dropoff'}`;
    $('[data-dn-dest-icon]').innerHTML = `<i class="fa-solid ${pick ? 'fa-store' : 'fa-house'}"></i>`;

    const phone = pick ? ends.pickupPhone : ends.customerPhone;
    const wa = pick ? ends.pickupWa : ends.customerWa;
    const call = $('[data-dn-call]');
    call.href = phone ? `tel:${phone.replace(/[^\d+]/g, '')}` : '#';
    call.classList.toggle('is-off', !phone);
    const w = $('[data-dn-wa]');
    w.href = wa || '#';
    w.classList.toggle('is-off', !wa);
    const t = target();
    const g = $('[data-dn-gmaps]');
    g.href = t ? `https://www.google.com/maps/dir/?api=1&destination=${t.lat},${t.lng}&travelmode=driving&dir_action=navigate` : '#';
    g.classList.toggle('is-off', !t);

    // steps
    const order = ['to_shop', 'at_shop', 'to_customer', 'delivered'];
    const now = order.indexOf(st.step);
    root.querySelectorAll('[data-dn-steps] li').forEach((li) => {
        const i = order.indexOf(li.dataset.step);
        li.className = i < now ? 'is-done' : i === now ? 'is-now' : '';
    });

    if (SH.peek && !wide()) requestAnimationFrame(() => sheet(SH.open));   // the texts changed: new heights

    if (S.marks.pickup) S.marks.pickup.setOpacity(pick ? 1 : 0.45);
    if (S.marks.dropoff) S.marks.dropoff.setOpacity(pick ? 0.6 : 1);

    updateMain();
}

/** the main button for the stage, and whether it can be pressed yet */
function updateMain() {
    const btn = $('[data-dn-main]');
    const hint = $('[data-dn-hint]');
    if (!btn) return;
    const st = S.status;
    const d = meters(S.me, target());
    let label = '', icon = '', ready = false, text = '';

    if (st === 'rider_assigned') {
        icon = 'fa-store';
        label = 'I\'m at the shop';
        ready = d <= NEAR_SHOP + Math.min(S.accuracy || 0, 50);
        text = !S.me ? 'Waiting for your location.' : ready ? 'Tap when you get to the counter.' : `${fmtDist(d)} to go. The button works within ${NEAR_SHOP} m of the shop.`;
    } else if (st === 'rider_arrived_shop') {
        icon = 'fa-hourglass-half';
        label = 'Waiting for the shop';
        text = 'The shop hands the order over in their app. This updates by itself.';
    } else if (st === 'waiting_pickup') {
        icon = 'fa-box';
        label = 'Got the order, start delivery';
        ready = true;
        text = 'Check you have every item before you leave.';
    } else if (st === 'picked_up') {
        icon = 'fa-motorcycle';
        label = 'Start the trip';
        ready = true;
        text = 'The route switches to the customer.';
    } else if (S.toCustomer.includes(st) || st === 'on_transit') {
        icon = 'fa-house-circle-check';
        label = 'Delivered';
        ready = d <= NEAR_CUSTOMER + Math.min(S.accuracy || 0, 100);
        text = !S.me ? 'Waiting for your location.' : ready ? 'Tap once the customer has the order.' : `${fmtDist(d)} to go. You can confirm within ${NEAR_CUSTOMER} m of the drop-off.`;
    } else {
        label = 'Delivery closed';
        text = '';
    }

    if (S.busy) { icon = 'fa-spinner fa-spin'; ready = false; }
    btn.innerHTML = `<i class="fa-solid ${icon}" aria-hidden="true"></i><span>${label}</span>`;
    btn.disabled = !ready;
    btn.classList.toggle('is-ready', ready);
    btn.classList.toggle('is-wait', st === 'rider_arrived_shop');
    if (hint) hint.textContent = text;
}

async function onMain() {
    if (S.busy) return;
    const st = S.status;
    const u = root.dataset;
    S.busy = true; updateMain();
    try {
        if (st === 'rider_assigned') {
            if (S.me) await send(S.me, true);          // the server checks the latest position
            const r = await api(u.urlArrived, 'POST');
            setStatus(r.status || 'rider_arrived_shop');
            say('You\'re at the shop. They\'ll hand the order over.', 'success');
        } else if (st === 'waiting_pickup') {
            const r = await api(u.urlPickup, 'POST');
            setStatus(r.status || 'picked_up');
            const r2 = await api(u.urlStart, 'POST');
            setStatus(r2.status || 'on_transit');
            say('On your way to the customer.', 'success');
        } else if (st === 'picked_up') {
            const r = await api(u.urlStart, 'POST');
            setStatus(r.status || 'on_transit');
        } else if (S.toCustomer.includes(st) || st === 'on_transit') {
            if (!(await confirmDelivered())) return;
            if (S.me) await send(S.me, true);
            const r = await api(u.urlDeliver, 'POST');
            setStatus(r.status || 'delivered');
        }
    } catch (e) {
        say(e.message, 'error');
        if (e.data?.status) setStatus(e.data.status);
    } finally {
        S.busy = false; updateMain();
    }
}

function confirmDelivered() {
    const dlg = document.getElementById('dnConfirm');
    if (!dlg?.showModal) return Promise.resolve(window.confirm('Has the customer got the order?'));
    return new Promise((resolve) => {
        dlg.returnValue = '';
        dlg.addEventListener('close', () => resolve(dlg.returnValue === 'ok'), { once: true });
        dlg.showModal();
    });
}

function setStatus(status) {
    if (!status || status === S.status) return;
    const before = stage().to;
    S.status = status;
    root.dataset.status = status;

    if (['delivered', 'completed'].includes(status)) return finished();
    if (['canceled', 'cancelled'].includes(status)) {
        say('This delivery was cancelled.', 'warning');
        setTimeout(() => { location.href = root.dataset.back; }, 1500);
        return;
    }
    render();
    if (stage().to !== before) { clearRoute(); route(true); setFollow(true); }
    poll();
}

function finished() {
    stopAll();
    $('[data-dn-done]').hidden = false;
    clearRoute();
}

/* ------------------------------------------------------------------ status checks */

function poll() {
    clearTimeout(S.timers.poll);
    const every = S.status === 'rider_arrived_shop' ? 5000 : 15000;
    S.timers.poll = setTimeout(async () => {
        if (document.visibilityState === 'visible') {
            try {
                const r = await api(root.dataset.urlState);
                if (r.status && r.status !== S.status) {
                    if (S.status === 'rider_arrived_shop' && r.status === 'waiting_pickup') say('The shop has handed the order over.', 'success');
                    setStatus(r.status);
                }
            } catch (e) { /* offline for a moment: try again */ }
        }
        if (!['delivered', 'completed', 'canceled', 'cancelled'].includes(S.status)) poll();
    }, every);
}

/* ------------------------------------------------------------------ wiring */

function stopAll() {
    if (S.timers.watch != null) navigator.geolocation?.clearWatch(S.timers.watch);
    clearTimeout(S.timers.poll);
    cancelAnimationFrame(S.timers.glide);
    cancelAnimationFrame(S.timers.cam);
    try { S.wake?.release(); } catch { /* */ }
}

/*
| Bottom sheet (phones): two heights, "peek" (up to the main button) and "open" (everything).
| It follows the finger while dragged and glides to the nearer height (or the one flicked to);
| the height change itself is a CSS transition (delivery-nav.css).
*/
const SH = { open: false, peek: 0, full: 0, drag: null };

function sheetHeights() {
    const el = $('[data-dn-sheet]');
    const more = $('[data-dn-more]');
    if (!el || !more) return;
    const max = el.parentElement.clientHeight - 80;              // room for the top bar
    SH.peek = Math.min(more.offsetTop + 6, max);                  // everything above "more"
    SH.full = Math.min(el.scrollHeight, max);
}

function sheetSet(h, animate = true) {
    const el = $('[data-dn-sheet]');
    if (!el || wide()) { if (el) el.style.height = ''; return; }
    el.classList.toggle('is-dragging', !animate);
    el.style.height = `${Math.round(h)}px`;
    // the extra details fade in as the sheet rises
    const k = SH.full > SH.peek ? Math.max(0, Math.min(1, (h - SH.peek) / (SH.full - SH.peek))) : 1;
    el.style.setProperty('--dn-open', k.toFixed(3));
}

function sheet(open) {
    const el = $('[data-dn-sheet]');
    const h = $('[data-dn-handle]');
    if (!el) return;
    SH.open = open ?? !SH.open;
    el.classList.toggle('is-open', SH.open);
    if (!SH.open) el.scrollTop = 0;
    h?.setAttribute('aria-expanded', String(SH.open));
    h?.setAttribute('aria-label', SH.open ? 'Show less' : 'Show more');
    sheetHeights();
    sheetSet(SH.open ? SH.full : SH.peek);
    setTimeout(followCamera, 400);
}

/** drag the sheet by any part that isn't a button / link (or by the handle), with a flick */
function sheetDrag(el) {
    const start = (e) => {
        if (wide() || e.button > 0) return;
        const t = e.target;
        if (!t.closest('[data-dn-handle]') && t.closest('a, button, input, dl')) return;
        if (SH.open && el.scrollTop > 0) return;                  // scrolling the details instead
        sheetHeights();
        SH.drag = { y: e.clientY, h: el.getBoundingClientRect().height, t: performance.now(), v: 0, lastY: e.clientY, moved: false, id: e.pointerId };
    };
    const move = (e) => {
        const d = SH.drag;
        if (!d || e.pointerId !== d.id) return;
        const dy = e.clientY - d.y;
        if (!d.moved && Math.abs(dy) < 6) return;
        if (!d.moved) { d.moved = true; try { el.setPointerCapture(e.pointerId); } catch { /* */ } }
        const now = performance.now();
        d.v = (e.clientY - d.lastY) / Math.max(1, now - d.t);    // px per ms (+ = down)
        d.t = now; d.lastY = e.clientY;
        // past the ends it resists (rubber band)
        let h = d.h - dy;
        if (h > SH.full) h = SH.full + (h - SH.full) * 0.25;
        if (h < SH.peek) h = SH.peek - (SH.peek - h) * 0.25;
        sheetSet(h, false);
        e.preventDefault();
    };
    const end = (e) => {
        const d = SH.drag;
        SH.drag = null;
        if (!d || !d.moved) return;
        const h = el.getBoundingClientRect().height;
        const open = Math.abs(d.v) > 0.45 ? d.v < 0 : h > (SH.peek + SH.full) / 2;
        el.dataset.dragged = '1';
        setTimeout(() => { delete el.dataset.dragged; }, 0);
        sheet(open);
    };
    el.addEventListener('pointerdown', start);
    el.addEventListener('pointermove', move, { passive: false });
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
    // a tap on the handle toggles; a drag that started there must not also count as a tap
    el.addEventListener('click', (e) => { if (e.target.closest('[data-dn-handle]') && el.dataset.dragged === '1') e.stopImmediatePropagation(); }, true);
}

function wire() {
    $('[data-dn-main]')?.addEventListener('click', onMain);
    $('[data-dn-recenter]')?.addEventListener('click', () => setFollow(true));
    $('[data-dn-overview]')?.addEventListener('click', toggleView);
    $('[data-dn-handle]')?.addEventListener('click', () => sheet());
    root.querySelectorAll('[data-dn-call], [data-dn-wa], [data-dn-gmaps]').forEach((a) =>
        a.addEventListener('click', (e) => { if (a.classList.contains('is-off')) e.preventDefault(); }));

    // the sheet follows the finger (phones)
    const el = $('[data-dn-sheet]');
    if (el) {
        sheetDrag(el);
        // heights once the fonts / contents are in, and again when the screen turns
        requestAnimationFrame(() => sheet(false));
        document.fonts?.ready?.then(() => sheet(SH.open));
        window.addEventListener('resize', () => sheet(SH.open));
    }

    $('[data-dn-note-open]')?.addEventListener('click', (e) => {
        const dlg = document.getElementById('dnNote');
        e.currentTarget.classList.remove('has-dot');
        if (dlg?.showModal) dlg.showModal();
    });

    $('[data-dn-minimise]')?.addEventListener('click', () => {
        stopAll();
        let back = root.dataset.back || '/hub/deliveries';
        try {
            const last = sessionStorage.getItem('riderLastPage');   // partials/rider-request remembers it
            if (last && last.startsWith(location.origin) && !last.includes('/hub/navigate')) back = last;
        } catch { /* */ }
        location.href = back;
    });

    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { keepAwake(); poll(); } });
    window.addEventListener('pagehide', stopAll);
    window.addEventListener('resize', () => followCamera());
}

if (root) {
    wire();
    render();
    if (['delivered', 'completed'].includes(S.status)) finished();
    else { startGps(); keepAwake(); poll(); }
    // the map loads on its own (callback=initDeliveryNav); without it the sheet still works
    setTimeout(() => { if (!S.map) $('[data-dn-overview]')?.setAttribute('hidden', ''); }, 8000);
}

// Google calls initDeliveryNav when its script is ready; it may be ready before this module runs
// (kept last: everything above must exist first)
window.initDeliveryNav = initMap;
if (window.google?.maps) initMap();
