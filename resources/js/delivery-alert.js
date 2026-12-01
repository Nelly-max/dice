/*
|--------------------------------------------------------------------------
| New delivery request alert (Bolt-style), for riders
|--------------------------------------------------------------------------
| Used by riderLocation.js (Hub) and rider-request.js (every other page):
|
|   DeliveryAlert.start({ store: 'Tilly Gas', meta: '1.2 km away' })   when a request arrives
|   DeliveryAlert.stop()                                              accepted / expired / gone
|
| - rings /sounds/delivery-request.mp3 on a loop; if the phone refuses the file, plays a
|   generated two-tone chime every 1.6 s instead
| - vibrates in a repeating pattern (Android)
| - shows a system notification (with the phone's own sound) when the tab is in the background,
|   tapping it brings the rider back to the page
| - blinks the tab title ("🔔 New delivery") while the tab is hidden
|
| Browsers only allow sound after the rider has touched the page once, so the first tap /
| key press anywhere "unlocks" the sound, and asks once for permission to show notifications.
| The rider should keep the site open (it can be in the background) to get requests.
*/

const SOUND_URL = '/sounds/delivery-request.mp3';
const EXISTING = window.DeliveryAlert;   // already set up on this page (module loaded twice)
const VIBRATE = [500, 250, 500, 250, 900];

const A = {
    audio: null,
    ctx: null,
    unlocked: false,
    active: false,
    info: null,
    timers: {},
    note: null,
    title: document.title,
};

function audio() {
    if (A.audio) return A.audio;
    A.audio = new Audio(SOUND_URL);
    A.audio.loop = true;
    A.audio.preload = 'auto';
    A.audio.volume = 1;
    A.audio.setAttribute('playsinline', '');
    try { A.audio.load(); } catch { /* */ }
    return A.audio;
}

function ctx() {
    if (A.ctx) return A.ctx;
    const C = window.AudioContext || window.webkitAudioContext;
    if (C) A.ctx = new C();
    return A.ctx;
}

/** first touch / key: let sound play later, and ask (once) to show notifications */
function unlock() {
    if (A.unlocked) return;
    A.unlocked = true;
    const a = audio();
    a.muted = true;
    a.play().then(() => { if (!A.active) { a.pause(); a.currentTime = 0; } a.muted = false; })
        .catch(() => { a.muted = false; A.unlocked = false; });
    try { ctx()?.resume(); } catch { /* */ }
    try {
        if ('Notification' in window && Notification.permission === 'default' && !sessionStorage.getItem('dlvNotifyAsked')) {
            sessionStorage.setItem('dlvNotifyAsked', '1');
            Notification.requestPermission().catch(() => {});
        }
    } catch { /* */ }
    // a request that was already ringing silently: ring now
    if (A.active) ring();
}
// softnav.js removes page listeners / intervals on every soft page change: keep these for the visit
const on = (target, type, fn, opts) => (window.__snAdd ? window.__snAdd(target, type, fn, opts) : target.addEventListener(type, fn, opts));
const repeat = (key, fn, ms) => { clearTimeout(A.timers[key]); const loop = () => { if (!A.active) return; fn(); A.timers[key] = setTimeout(loop, ms); }; A.timers[key] = setTimeout(loop, ms); };

if (!EXISTING) ['pointerdown', 'touchstart', 'keydown', 'click'].forEach((t) => on(window, t, unlock, { capture: true, passive: true }));

/** generated chime (when the mp3 is not allowed / not loaded): two rising tones, like a ride app */
function chime() {
    const c = ctx();
    if (!c || c.state !== 'running') return;
    const now = c.currentTime;
    [[880, 0], [1318.5, 0.18], [1760, 0.36]].forEach(([f, at]) => {
        const o = c.createOscillator();
        const g = c.createGain();
        o.type = 'sine';
        o.frequency.value = f;
        g.gain.setValueAtTime(0.0001, now + at);
        g.gain.exponentialRampToValueAtTime(0.5, now + at + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, now + at + 0.32);
        o.connect(g).connect(c.destination);
        o.start(now + at);
        o.stop(now + at + 0.34);
    });
}

function ring() {
    const a = audio();
    clearTimeout(A.timers.chime);
    a.currentTime = 0;
    a.play().catch(() => {
        // the file isn't allowed yet: the generated chime, on repeat
        chime();
        repeat('chime', chime, 1600);
    });
}

function buzz() {
    const go = () => { try { navigator.vibrate?.(VIBRATE); } catch { /* */ } };
    go();
    repeat('buzz', go, 3000);
}

function notify() {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    if (document.visibilityState === 'visible' && document.hasFocus()) return;   // the card is on screen
    try {
        A.note?.close();
        A.note = new Notification('New delivery request', {
            body: [A.info?.store ? `Pickup: ${A.info.store}` : null, A.info?.meta].filter(Boolean).join(' · ') || 'Tap to see it before it expires.',
            tag: 'delivery-request',
            renotify: true,
            requireInteraction: true,
            silent: false,
            vibrate: VIBRATE,
            icon: '/img/motorbike.png',
        });
        A.note.onclick = () => { window.focus(); A.note?.close(); };
    } catch { /* some phones only allow notifications from a service worker */ }
}

function blinkTitle() {
    A.title = document.title.startsWith('🔔') ? A.title : document.title;
    let lit = false;
    repeat('title', () => {
        if (document.visibilityState === 'visible') { document.title = A.title; return; }
        lit = !lit;
        document.title = lit ? '🔔 New delivery' : A.title;
    }, 1000);
}

const fresh = {
    /** a new request is on screen */
    start(info = {}) {
        if (A.active) {
            // already ringing (e.g. after a soft page change): keep it going
            A.info = info;
            if (audio().paused && !A.timers.chime) ring();
            if (!A.timers.buzz) buzz();
            if (!A.timers.title) blinkTitle();
            return;
        }
        A.active = true;
        A.info = info;
        ring();
        buzz();
        notify();
        blinkTitle();
    },
    /** accepted, declined, expired or taken by another rider */
    stop() {
        if (!A.active) return;
        A.active = false;
        try { audio().pause(); audio().currentTime = 0; } catch { /* */ }
        Object.values(A.timers).forEach((t) => clearTimeout(t));
        A.timers = {};
        try { navigator.vibrate?.(0); } catch { /* */ }
        try { A.note?.close(); } catch { /* */ }
        A.note = null;
        document.title = A.title;
    },
    get ringing() { return A.active; },
};

export const DeliveryAlert = EXISTING || fresh;

if (!EXISTING) {
    window.DeliveryAlert = fresh;
    // back in the tab while it rings: make sure the sound is going (phones pause audio in the background)
    on(document, 'visibilitychange', () => {
        if (document.visibilityState === 'visible' && A.active && audio().paused) ring();
    });
}
