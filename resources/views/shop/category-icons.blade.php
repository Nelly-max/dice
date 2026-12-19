{{--
    The category row under the hero on the product shops' home pages (Home Market, Liquor Hub,
    Glam Room, Farm Market), in the same tile style as before: only the shop's real categories
    (no Hot Sales / Online Exclusive tiles; those pages are reached from the Hot deals row and the
    offers strip), from its database (Web\Concerns\ShopPages::shopHome → $shop['tiles']):
      picture = config tile with the same label, else a product photo from that category, else an icon.
    Only categories with products listed are shown; when none has any (no shop near the buyer yet)
    the row is left out. Only while the shop has no categories in its database at all is $fallback
    (the shop's own fixed list) shown.

    @include('shop.category-icons', ['fallback' => 'HomeMarket.partials.category-tiles'])
--}}
@php
    $tiles = collect($shop['tiles'] ?? []);
    $iconSwap = "this.replaceWith(Object.assign(document.createElement('span'),{className:'hc-tile-icon',innerHTML:'<i class=\\'%s\\'></i>'}))";
@endphp

@if (empty($shop['hasCategories']))
    @include($fallback)
@elseif ($tiles->isNotEmpty())
    <section class="category-icons main-cat-icons" aria-label="Categories">
        @foreach ($tiles as $tile)
            <a href="{{ $tile->url }}" class="category-icon">
                @if ($tile->image)
                    <img src="{{ $tile->image }}" alt="" loading="lazy" onerror="{{ sprintf($iconSwap, $tile->icon) }}">
                @else
                    <span class="hc-tile-icon" aria-hidden="true"><i class="{{ $tile->icon }}"></i></span>
                @endif
                <span>{{ $tile->name }}</span>
            </a>
        @endforeach
    </section>
@endif
