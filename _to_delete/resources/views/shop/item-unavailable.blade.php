{{--
    Item page when the buyer can't order the item (Web\Concerns\ShopPages::itemElsewhere, 404):
    no shop they can order from has it. Shows what it was, a way to change the location and
    similar items from shops that do deliver to them. Uses the shop's own layout and cards.
--}}
@extends($meta['views'] . '.layouts.app')

@section('title', ($item->product_name ?? 'Item not available') . ' || ' . $meta['name'])

@section('content')
@php $home = route($meta['route'] . '.home'); @endphp
<main class="wrapper sp-page iu-page">

    <nav class="sv-crumbs" aria-label="Breadcrumb">
        <a href="{{ $home }}">{{ $meta['name'] }}</a>
        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        <span>{{ $item->product_name ?? 'Item' }}</span>
    </nav>

    <section class="iu-card">
        @if ($item)
            <img class="iu-img" src="{{ $item->image_url }}" alt="">
        @else
            <span class="iu-img iu-img--icon" aria-hidden="true"><i class="fa-solid fa-box-open"></i></span>
        @endif
        <div class="iu-text">
            <span class="iu-tag"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Not available near you</span>
            <h1>{{ $item ? trim($item->product_name . ' ' . ($item->variant_label ?? '')) : 'This item is no longer available' }}</h1>
            <p>
                @if (!$item) It may have sold out or been removed by the shop.
                @elseif ($cartShopName) {{ $cartShopName }}, the shop your cart is from, doesn’t have it. Finish or clear that order to shop from other shops.
                @else No shop that delivers to your location has it right now. Try another delivery location, or have a look at similar items below.
                @endif
            </p>
            <div class="iu-actions">
                @unless ($cartShopName)
                    <button type="button" class="hm-btn" onclick="showModal('mapModal')"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Change location</button>
                @endunless
                <a class="iu-link" href="{{ $home }}">Back to {{ $meta['name'] }}</a>
            </div>
        </div>
    </section>

    @if ($similar->count())
        <h2 class="iu-title">Similar items near you</h2>
        <div class="hm-grid sp-grid">
            @include($meta['views'] . '.products.items', ['products' => $similar])
        </div>
    @endif
</main>

<style>
    .iu-page { padding-bottom: 3rem; }
    .iu-card { display: flex; gap: 1.25rem; align-items: center; margin: 1rem 0 2rem; padding: 1.25rem; border-radius: 18px; background: var(--surface, #fff); box-shadow: 0 6px 24px -12px rgba(15, 23, 42, .25); }
    .iu-img { flex: 0 0 auto; width: 120px; height: 120px; border-radius: 14px; object-fit: contain; background: #f5f6f8; }
    .iu-img--icon { display: grid; place-items: center; font-size: 2.2rem; color: var(--accent); background: color-mix(in srgb, var(--accent) 10%, transparent); }
    .iu-text { min-width: 0; }
    .iu-tag { display: inline-flex; align-items: center; gap: .35rem; padding: .25rem .65rem; border-radius: 999px; background: color-mix(in srgb, var(--accent) 12%, transparent); color: var(--accent); font-size: .75rem; font-weight: 700; }
    .iu-text h1 { margin: .5rem 0 .35rem; font-size: 1.2rem; line-height: 1.3; color: var(--ink, #0f172a); }
    .iu-text p { margin: 0; color: var(--ink-soft, #64748b); line-height: 1.55; max-width: 34rem; }
    .iu-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1.25rem; }
    .iu-link { margin-top: .85rem; color: var(--accent); font-weight: 700; text-decoration: none; }
    .iu-title { margin: 0 0 1rem; font-size: 1.1rem; }
    @media (max-width: 560px) {
        .iu-card { flex-direction: column; text-align: center; }
        .iu-actions { justify-content: center; }
        .iu-text p { margin-inline: auto; }
    }
</style>
@endsection
