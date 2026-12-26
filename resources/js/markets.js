/*
| The new markets' public pages (resources/views/markets/*)
| - photo gallery: [data-mk-thumb] swaps [data-mk-main], updates [data-mk-count]
| - printed menu viewer: [data-mk-open] opens dialog[data-mk-viewer] with prev / next
| - [data-mk-share] shares the page (or copies the link)
| - img[data-mk-fallback] that fail to load are removed so the icon behind shows
*/
const init = () => {
    document.querySelectorAll('img[data-mk-fallback]').forEach((img) => {
        if (img.dataset.mkBound) return;
        img.dataset.mkBound = '1';
        const drop = () => img.remove();
        if (img.complete && img.naturalWidth === 0) drop(); else img.addEventListener('error', drop, { once: true });
    });
};

document.addEventListener('click', async (e) => {
    const thumb = e.target.closest('[data-mk-thumb]');
    if (thumb) {
        const g = thumb.closest('[data-mk-gallery]');
        const main = g?.querySelector('[data-mk-main]');
        if (main) main.src = thumb.dataset.mkThumb;
        const all = [...g.querySelectorAll('[data-mk-thumb]')];
        all.forEach((t) => t.classList.toggle('is-on', t === thumb));
        const c = g.querySelector('[data-mk-count]');
        if (c) c.textContent = (all.indexOf(thumb) + 1) + ' / ' + all.length;
        return;
    }
    const openBtn = e.target.closest('[data-mk-open]');
    const viewer = document.querySelector('[data-mk-viewer]');
    if (openBtn && viewer) {
        const pages = [...document.querySelectorAll('[data-mk-open] img')].map((i) => i.src);
        let at = Number(openBtn.dataset.mkOpen) || 0;
        const show = () => {
            viewer.querySelector('[data-mk-viewer-img]').src = pages[at];
            viewer.querySelector('[data-mk-count]').textContent = 'Page ' + (at + 1) + ' of ' + pages.length;
        };
        viewer.onclick = (ev) => {
            if (ev.target.closest('[data-mk-close]') || ev.target === viewer) viewer.close();
            if (ev.target.closest('[data-mk-prev]')) { at = (at - 1 + pages.length) % pages.length; show(); }
            if (ev.target.closest('[data-mk-next]')) { at = (at + 1) % pages.length; show(); }
        };
        show();
        viewer.showModal();
        return;
    }
    const share = e.target.closest('[data-mk-share]');
    if (share) {
        const url = share.dataset.mkShare;
        try {
            if (navigator.share) await navigator.share({ url, title: document.title });
            else { await navigator.clipboard.writeText(url); share.innerHTML = '<i class="fa-solid fa-check"></i> Link copied'; }
        } catch { /* cancelled */ }
    }
});

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true }); else init();
document.addEventListener('softNavigationLoaded', init);

// Shop by car: "Change car" shows the picker again
document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-mk-toggle]');
    if (!t) return;
    const box = document.getElementById(t.dataset.mkToggle);
    if (!box) return;
    e.preventDefault();
    box.classList.toggle('is-open');
    if (box.classList.contains('is-open')) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
});
