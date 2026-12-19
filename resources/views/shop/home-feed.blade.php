{{--
    The lower half of a product shop's home page (Home Market, Liquor Hub, Glam Room, Farm Market):
    full-width sections stacked one under the other. A leaflet or banner strip, then two product
    rows, then the next strip, and so on, until every category has had its row:

      Fresh in store
      <category 1>
      This week's offers               (leaflets, Carousel_1)
      Hot deals + <next category>      (two categories when nothing is discounted)
      banners 1
      <next category> + <next category>
      More deals                       (leaflets, Carousel_2)
      <next category> + <next category>
      banners 2
      <next category> + <next category>
      More offers                      (leaflets, Carousel_3)
      <next category> + <next category>
      banners 3
      every category left              (one row each)

    A strip with no images shows nothing, so its two rows simply follow the ones before. No strip
    comes after the last product row: once the rows run out, the remaining strips are left out.
    Rows come from Web\Concerns\ShopPages::shopHome ($shop['categoryRows'], $shop['discounted']).

    @include('shop.home-feed', ['ns' => 'HomeMarket'])   (uses the home page's $rows, $shop, $leaflets, $banners)
    Styles: .hm-band / .hm-leaflets in homemarket-ui.css.
--}}
@php
    $row = $ns . '.partials.product-row';
    $leafletsPartial = $ns . '.partials.leaflets';
    $bannersPartial = $ns . '.partials.banners';
    $catRows = collect($shop['categoryRows'] ?? [])->values();
    $discounted = collect($shop['discounted'] ?? ($rows['hot'] ?? []));
    $next = 0;   // the next category row to show

    // the strips between the pairs of rows, in order
    $strips = [
        ['leaflets', "This week's offers", $leaflets[1] ?? []],
        ['banners', 'static_two', $banners[1] ?? []],
        ['leaflets', 'More deals', $leaflets[2] ?? []],
        ['banners', 'static_one', $banners[2] ?? []],
        ['leaflets', 'More offers', $leaflets[3] ?? []],
        ['banners', 'static_three', $banners[3] ?? []],
    ];
@endphp

@include($row, ['title' => 'Fresh in store', 'products' => $rows['fresh']])

@if ($cat = $catRows->get($next++))
    @include($row, ['title' => $cat->title, 'products' => $cat->products, 'more' => $cat->url])
@endif

@foreach ($strips as $i => [$kind, $label, $images])
    {{-- no strip after the last product row: stop once no row is left to follow it --}}
    @break($next >= $catRows->count() && !($i === 0 && $discounted->isNotEmpty()))

    @if ($kind === 'leaflets')
        @include('shop.leaflet-section', ['partial' => $leafletsPartial, 'title' => $label, 'images' => $images])
    @else
        @include($bannersPartial, ['images' => $images, 'class' => $label])
    @endif

    @if ($i === 0 && $discounted->isNotEmpty())
        <section class="hm-band hm-band--deals" aria-label="Hot deals">
            @include($row, ['id' => 'hot-deals', 'title' => 'Hot deals', 'products' => $discounted, 'more' => $shop['dealsUrl'] ?? null, 'endsAt' => $shop['endsAt'] ?? null])
        </section>
        @if ($cat = $catRows->get($next++))
            @include($row, ['title' => $cat->title, 'products' => $cat->products, 'more' => $cat->url])
        @endif
    @else
        @foreach ([1, 2] as $_)
            @if ($cat = $catRows->get($next++))
                @include($row, ['title' => $cat->title, 'products' => $cat->products, 'more' => $cat->url])
            @endif
        @endforeach
    @endif
@endforeach

@foreach ($catRows->slice($next) as $cat)
    @include($row, ['title' => $cat->title, 'products' => $cat->products, 'more' => $cat->url])
@endforeach
