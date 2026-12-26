/*
|--------------------------------------------------------------------------
| Checkout Page
|--------------------------------------------------------------------------
*/

document.addEventListener("DOMContentLoaded", async () => {

    // this file loads on every cart/checkout/payment page; only the checkout page has the form
    const form = document.getElementById("checkout-form");
    if (!form) return;

    //------------------------------------------------------------------
    // Delivery location: the one saved while shopping (the server put it
    // in the page). It can't be changed here.
    //------------------------------------------------------------------

    const money = (n) => `KES ${Math.round(Number(n) || 0).toLocaleString()}`;
    const deliveryDisplay = document.getElementById("delivery-cost-display");
    const hasLocation = document.querySelector("[data-has-location]")?.dataset.hasLocation === "1";

    const setTotals = (fee) => {
        const subtotal = Number(document.getElementById("subtotal-display").dataset.subtotal);
        const discount = Number(document.getElementById("discount-display").dataset.discount);
        const total = subtotal + Number(fee || 0) - discount;
        document.getElementById("grand-total-display").textContent = money(total);
        document.querySelectorAll(".js-confirm-total").forEach(el => { el.textContent = money(total); });
    };

    if (!hasLocation) {
        if (deliveryDisplay) deliveryDisplay.textContent = "Set location";
        form.dataset.deliveryReady = "";
        return;
    }

    //------------------------------------------------------------------
    // Delivery cost: road distance from each shop to the saved location,
    // priced by the distance bands (CheckoutController@calculateDistance)
    //------------------------------------------------------------------

    try {

        const response = await fetch(
            `${window.location.origin}/cart/checkout/distance`,
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content
                },
                body: "{}"
            }
        );

        if (response.status === 422) {
            const why = await response.json().catch(() => ({}));
            // the delivery location moved too far from a shop in this order: offer the two ways out
            if (why.code === "out_of_range") {
                form.dataset.deliveryReady = "";
                if (deliveryDisplay) deliveryDisplay.textContent = "Too far";
                showOutOfRange(form, why);
                return;
            }
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const data = await response.json();

        // a short line under a shop: parcel + arrival, or why it can't deliver here
        const shopRow = (account) => document.querySelector(`[data-route-account="${CSS.escape(String(account))}"]`);
        const shopNote = (account, text, tone) => {
            const row = shopRow(account);
            if (!row) return;
            let note = row.querySelector(".cx-route-note");
            if (!note) {
                note = document.createElement("small");
                note.className = "cx-route-note";
                (row.querySelector(".cx-route-text") || row).appendChild(note);
            }
            note.textContent = text;
            note.dataset.tone = tone;
            // styled here so no stylesheet change is needed
            note.style.cssText = "display:block;margin-top:3px;font-size:.78rem;line-height:1.35;font-weight:600;color:"
                + (tone === "blocked" ? "#b91c1c" : "#0369a1");
        };

        // distance per shop
        (data.businesses || []).forEach(biz => {
            const km = document.querySelector(`[data-route-account="${CSS.escape(String(biz.account))}"] [data-route-km]`);
            if (km) km.textContent = `${Number(biz.distance).toFixed(1)} km`;
            if (biz.method === "parcel" && biz.parcel) {
                shopNote(biz.account, `Sent as a parcel · arrives in ${biz.parcel.eta}`, "parcel");
            }
        });

        // shops that can't deliver this far (countrywide rules from the hub): say why, no retry
        const farReasons = {
            shop_not_countrywide: (p) => `Delivers only within ${Math.round(p.radius_km)} km; you are ${Number(p.distance).toFixed(0)} km away.`,
            products_not_countrywide: (p) => `Can't send ${(p.products || []).join(", ") || "some items"} this far. Remove them to order the rest.`,
            county_unknown: () => "Doesn't deliver to your area yet.",
            zone_missing: () => "Doesn't deliver to your area yet.",
            no_parcel_rate: () => "Doesn't deliver to your area yet.",
        };
        const far = (data.problems || []).filter(p => farReasons[p.reason]);
        far.forEach(p => {
            shopNote(p.account, farReasons[p.reason](p), "blocked");
            const km = shopRow(p.account)?.querySelector("[data-route-km]");
            if (km && p.distance) km.textContent = `${Number(p.distance).toFixed(1)} km`;
        });

        if (far.length && far.length === (data.problems || []).length) {
            form.dataset.deliveryReady = "";
            if (deliveryDisplay) deliveryDisplay.textContent = "Not available here";
            if (window.notify) window.notify.error(far.length === 1
                ? `${far[0].shop || "A shop"} can't deliver this order to your location.`
                : `${far.length} shops can't deliver this order to your location.`);
            return;
        }

        if (!data.complete || data.fee === null || data.fee === undefined) {
            // why, per shop (CheckoutController@calculateDistance): shop_location_missing,
            // shop_not_found, google_refused (+ Google's own message), google_unreachable, no_route
            (data.problems || []).forEach(p => {
                const g = p.google || {};
                // Google's answer written out (no need to expand the object in the console)
                const why = [g.http && "HTTP " + g.http, g.status, g.reason, g.message].filter(Boolean).join(" · ");
                console.warn(`Delivery distance: ${p.shop || p.account} → ${p.reason}${why ? " — " + why : ""}`);
            });
            throw new Error("Road distance unavailable for a shop: " + (data.problems || []).map(p => p.reason).join(", "));
        }

        deliveryDisplay.dataset.delivery = data.fee;
        deliveryDisplay.textContent = Number(data.fee) > 0 ? money(data.fee) : "Free";
        if (data.parcel_eta) deliveryDisplay.title = `Includes a parcel that arrives in ${data.parcel_eta}`;
        document.getElementById("delivery-fee-input").value = data.fee;
        form.dataset.deliveryReady = "1";

        setTotals(data.fee);

    } catch (error) {

        console.error("Delivery calculation failed:", error);

        form.dataset.deliveryReady = "";
        if (deliveryDisplay) {
            deliveryDisplay.innerHTML = 'Unavailable <button type="button" class="cx-link" data-retry-delivery>Retry</button>';
        }
    }

});

/**
 * The delivery location is more than a shop's delivery radius (5 km) away
 * (CheckoutController@calculateDistance, code out_of_range): say so at the top of the
 * checkout with two choices: change the delivery location, or empty that shop's items
 * (POST /cart/shop/clear) and go back to shop near the new location.
 */
function showOutOfRange(form, why) {
    const shops = Array.isArray(why.shops) ? why.shops : [];
    const first = shops[0] || {};
    const section = first.subdivision || "these";

    form.querySelector(".cx-far")?.remove();
    const box = document.createElement("div");
    box.className = "cx-far";
    box.setAttribute("role", "alert");
    // styled here so no stylesheet change is needed
    box.style.cssText = "margin:0 0 16px;padding:14px 16px;border-radius:12px;background:#fef2f2;color:#7f1d1d;"
        + "font-size:.92rem;line-height:1.45;grid-column:1/-1";

    const text = document.createElement("p");
    text.style.cssText = "margin:0 0 10px;font-weight:600";
    text.textContent = why.message || "Your delivery location is too far from a shop in this order.";
    box.appendChild(text);

    const row = document.createElement("div");
    row.style.cssText = "display:flex;flex-wrap:wrap;gap:8px";
    const button = (label, primary) => {
        const b = document.createElement("button");
        b.type = "button";
        b.textContent = label;
        b.style.cssText = "padding:9px 14px;border-radius:999px;font-weight:700;cursor:pointer;font-size:.88rem;"
            + (primary ? "border:0;background:#b91c1c;color:#fff" : "border:1px solid #b91c1c;background:transparent;color:#b91c1c");
        row.appendChild(b);
        return b;
    };

    button("Change delivery location", true).addEventListener("click", () => {
        if (typeof window.showModal === "function" && document.getElementById("mapModal")) window.showModal("mapModal");
        else location.href = "/cart";
    });

    const empty = button(shops.length > 1 ? "Empty those items" : `Empty my ${section} items`, false);
    empty.addEventListener("click", async () => {
        empty.disabled = true;
        const token = document.querySelector('meta[name="csrf-token"]')?.content || "";
        try {
            for (const s of shops) {
                const res = await fetch("/cart/shop/clear", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": token },
                    body: JSON.stringify({ business_account: s.business_account }),
                });
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
            }
            if (window.notify) window.notify.success("Those items were removed. Shops near your new location are shown now.");
            location.href = "/cart";
        } catch (e) {
            empty.disabled = false;
            if (window.notify) window.notify.error("We couldn't empty those items. Please try again.");
        }
    });

    box.appendChild(row);
    form.prepend(box);
    box.scrollIntoView({ behavior: "smooth", block: "start" });
}

// "Retry" after a failed delivery cost: reload the page (cheap, the route is cached on the server)
document.addEventListener("click", (e) => {
    if (e.target.closest && e.target.closest("[data-retry-delivery]")) location.reload();
});


/*
|--------------------------------------------------------------------------
| Customer Details
|--------------------------------------------------------------------------
*/

const checkbox = document.getElementById('use-account-details');

const name = document.getElementById('customer-name');
const email = document.getElementById('customer-email');
const phone = document.getElementById('customer-phone');
const altPhone = document.getElementById('customer-alt-phone');

function clearFields() {
    name.value = '';
    email.value = '';
    phone.value = '';
    altPhone.value = '';
}

function loadAccountDetails() {

    clearFields();

    fetch('/account-details',{
        method: 'GET',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {

            name.value = data.name ?? '';
            email.value = data.email ?? '';
            phone.value = data.phone ?? '';

        })
        .catch(error => {
            console.error(error);
        });

}

// Load automatically if checked by default
if (checkbox?.checked) {
    loadAccountDetails();
}

checkbox?.addEventListener('change', function () {

    if (this.checked) {
        loadAccountDetails();
    } else {
        clearFields();
    }

});


/*
|--------------------------------------------------------------------------
| SELECT PAYMENT METHOD
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', () => {

    const methods = document.querySelectorAll('.payment-method');

    methods.forEach(method => {

        method.addEventListener('click', () => {

            methods.forEach(item => {
                item.classList.remove('active');
            });

            method.classList.add('active');

            method.querySelector('input[type="radio"]').checked = true;

        });

    });

});

/*
|--------------------------------------------------------------------------
| CREATE CHECKOUT INVOICE
|--------------------------------------------------------------------------
*/

document.getElementById('checkout-form')?.addEventListener('submit', function (e) {

    // no delivery location, or its cost isn't worked out yet: don't send the order
    if (!document.getElementById('customer-lat')?.value) {
        e.preventDefault();
        if (window.notify) window.notify.error('Go back to the shop and set your delivery location first.');
        return;
    }
    if (this.dataset.deliveryReady !== '1') {
        e.preventDefault();
        if (window.notify) window.notify.error('The delivery cost is still being worked out. Please wait a moment or tap Retry.');
        return;
    }

    if (!this.reportValidity()) {
        e.preventDefault();
        return;
    }

    // one order per tap
    if (this.dataset.sending) {
        e.preventDefault();
        return;
    }
    this.dataset.sending = '1';
    this.querySelectorAll('button[type="submit"], button[form="checkout-form"]').forEach(btn => {
        btn.disabled = true;
        btn.classList.add('is-loading');
    });
    document.querySelectorAll('button[form="checkout-form"]').forEach(btn => {
        btn.disabled = true;
        btn.classList.add('is-loading');
    });
});
