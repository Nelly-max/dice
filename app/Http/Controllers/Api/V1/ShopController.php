<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Shop\ProductPresenter;
use App\Services\Shop\ShopDiscovery;
use App\Support\Api\MobileShape;
use App\Support\Api\MobileShops;
use App\Support\ShopCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Home Market, Liquor Hub, Glam Room and Farm Market for the app, with the website's own
 * rules (App\Services\Shop\ShopDiscovery): only open, subscribed shops that sell online;
 * with a delivery location only shops within the radius; once the cart holds a shop's items,
 * only that shop.
 *
 *   GET /shops/{shop}                 home: offers, new, categories, shops near you, banners
 *   GET /shops/{shop}/products        ?category=&sub=&brand=&store=&offers=1&q=&sort=&page=
 *   GET /shops/{shop}/products/{id}   one item, its other sizes, pictures and related items
 *   GET /shops/{shop}/stores          shops near the delivery location
 *   GET /shops/{shop}/categories/{id} sub-categories and brands for the filter sheet
 */
class ShopController extends ApiController
{
    private const PER_PAGE = 30;

    /**
     * The shop's home page, laid out like the website's (shop.home-feed): hero slider, category
     * tiles with pictures, then product rows alternating with leaflet carousels and banner strips.
     * The website's own ItemsController@index builds the data, so both always show the same things.
     */
    public function home(Request $request, string $shop)
    {
        [$shops] = $this->services($shop);
        $context = $shops->context($request);

        try {
            $view = app()->call([app(MobileShops::PRODUCT_SHOPS[$shop]['web']), 'index']);
            $d = $view instanceof \Illuminate\View\View ? $view->getData() : null;
        } catch (\Throwable $e) {
            report($e);
            $d = null;
        }
        if (!$d) {
            return $this->fail('This shop could not be loaded. Please try again.', 503, 'shop_unavailable');
        }

        $p = fn ($items) => collect($items ?? [])->map(fn ($x) => MobileShape::product($shop, $x))->values();
        $img = fn ($list) => array_values(array_map(fn ($i) => $i['url'], (array) ($list ?? [])));
        // what each picture opens when tapped (hub → Banners), in the same order as the images
        $links = fn ($list) => array_values(array_map(fn ($i) => \App\Support\BannerLinks::forApp($i['link'] ?? null), (array) ($list ?? [])));
        $home = $d['shop'] ?? [];
        $rows = $d['rows'] ?? [];
        $catRows = collect($home['categoryRows'] ?? []);
        $leaflets = $d['leaflets'] ?? [];
        $banners = $d['banners'] ?? [];

        $row = fn (string $key, string $title, $items, ?int $category = null, ?string $more = null) => collect($items ?? [])->isEmpty() ? null : [
            'type' => 'row', 'key' => $key, 'title' => $title, 'items' => $p($items), 'category' => $category, 'more' => $more,
        ];
        $catRow = function ($i) use ($catRows, $row) {
            $r = $catRows->get($i);
            if (!$r) return null;
            preg_match('~/(\d+)(?:\?|$)~', (string) $r->url, $m);
            return $row('cat-' . $i, $r->title, $r->products, isset($m[1]) ? (int) $m[1] : null, 'category');
        };
        $images = fn (string $type, string $key, ?string $title, $list) => $img($list) ? ['type' => $type, 'key' => $key, 'title' => $title, 'images' => $img($list), 'links' => $links($list)] : null;

        /*
         * The app's home feed, the same as the website's (shop.home-feed):
         *   Fresh in store, the first category row,
         *   then a strip (leaflets 1, banners 1, leaflets 2, banners 2, leaflets 3, banners 3) and two
         *   rows after each: Hot deals + the next category after the first strip (two categories
         *   when nothing is discounted), two categories after the others,
         *   then the categories left. A missing strip is skipped (its rows simply move up), and no
         *   strip comes after the last product row.
         */
        $cats = array_values(array_filter($catRows->keys()->map(fn ($i) => $catRow($i))->all()));
        $take = function (int $n) use (&$cats): array {
            return array_splice($cats, 0, $n);
        };
        $hot = $row('hot', 'Hot deals', $home['discounted'] ?? ($rows['hot'] ?? []), null, 'deals');

        $feed = [$row('fresh', 'Fresh in store', $rows['fresh'] ?? [])];
        array_push($feed, ...$take(1));
        $strips = [
            ['leaflets', 1, "This week's offers"], ['banners', 1, null],
            ['leaflets', 2, 'More deals'], ['banners', 2, null],
            ['leaflets', 3, 'More offers'], ['banners', 3, null],
        ];
        foreach ($strips as $i => [$type, $n, $title]) {
            $withHot = $i === 0 && $hot;
            if (!$cats && !$withHot) break;   // nothing left to show under it
            $set = $images($type, "$type-$n", $title, $type === 'leaflets' ? ($leaflets[$n] ?? []) : ($banners[$n] ?? []));
            if ($set) $feed[] = $set;
            if ($withHot) {
                $feed[] = $hot;
                array_push($feed, ...$take(1));
            } else {
                array_push($feed, ...$take(2));
            }
        }
        array_push($feed, ...$cats);

        return $this->ok([
            'shop' => $this->shopMeta($shop),
            'context' => $this->contextData($shops, $context),
            'hero' => $img($d['hero'] ?? []),
            'hero_links' => $links($d['hero'] ?? []),
            'tiles' => collect($home['tiles'] ?? [])->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'count' => $t->count, 'offers' => $t->offers, 'image' => $t->image,
            ])->values(),
            'offers' => [
                'deals' => (int) ($home['deals'] ?? 0),
                'deals_top' => (int) ($home['dealsTop'] ?? 0),
                'exclusives' => (int) ($home['exclusives'] ?? 0),
                'hot_image' => $home['hotPic'] ?? null,
                'exclusive_image' => $home['exclPic'] ?? null,
                'ends_at' => MobileShape::date($home['endsAt'] ?? null),
            ],
            'feed' => array_values(array_filter($feed)),
            // every category of the shop, for the strip under the header (as the website's nav,
            // ShopCatalog::categories): shown even when no shop near you stocks it yet
            'categories' => \App\Support\ShopCatalog::categories($shop)->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->values(),
            'stores' => collect($d['nearbyShops'] ?? [])->map(fn ($s) => MobileShape::store($s))->values(),
        ]);
    }

    public function products(Request $request, string $shop)
    {
        [$shops, $presenter] = $this->services($shop);
        $request->validate([
            'category' => ['nullable', 'integer'],
            'sub' => ['nullable', 'integer'],
            'brand' => ['nullable', 'string', 'max:120'],
            'store' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:60'],
            'sort' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $context = $shops->context($request);
        $query = $shops->restrict($shops->catalogue(), $context);

        if ($request->filled('category')) {
            $query->where('p.category_id', (int) $request->query('category'));
        }
        if ($request->filled('sub')) {
            $query->where('p.subcategory_id', (int) $request->query('sub'));
        }
        if ($request->filled('brand')) {
            $query->where('p.brand', (string) $request->query('brand'));
        }
        if ($request->filled('store')) {
            $query->where('ri.business_account', (string) $request->query('store'));
        }
        if ($request->boolean('offers')) {
            ShopCatalog::onOffer($query);
        }

        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) >= 2) {
            $this->search($query, $term);
        }

        $sort = array_key_exists((string) $request->query('sort'), ShopCatalog::sorts()) ? (string) $request->query('sort') : 'new';
        $page = ShopCatalog::applySort($query, $sort, $shop)->simplePaginate(self::PER_PAGE);

        return $this->ok(
            collect($page->items())->map(fn ($row) => MobileShape::product($shop, $presenter->present($row)))->values(),
            [
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
                'sort' => $sort,
                'sorts' => collect(ShopCatalog::sorts())->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
                'context' => $this->contextData($shops, $context),
            ]
        );
    }

    public function show(Request $request, string $shop, int $id)
    {
        [$shops, $presenter] = $this->services($shop);
        $context = $shops->context($request);

        $row = $shops->restrict($shops->catalogue(), $context)->where('ri.id', $id)->first();

        if (!$row) {
            return $this->unavailable($shop, $shops, $context, $id);
        }

        $product = $presenter->present($row);

        // the other sizes this shop sells of the same product (same packaging)
        $sizes = $shops->catalogue()
            ->where('ri.business_account', $product->business_account)
            ->where('ri.product_id', $product->product_id)
            ->where('pi.packaging_id', $product->packaging_id)
            ->get()
            ->unique('item_id')
            ->map(fn ($r) => $presenter->present($r))
            ->sortBy('final_price')
            ->values();

        // every picture of this item (the primary one first)
        $images = collect([$product->image_url]);
        try {
            $paths = DB::connection(ShopCatalog::SHOPS[$shop]['connection'])
                ->table('product_item_images')
                ->where('product_item_id', $product->item_id)
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->limit(10)
                ->pluck('image_path');
            $images = $images->merge($paths->map(fn ($p) => $presenter->imageUrl($p)))->filter()->unique()->values();
        } catch (\Throwable $e) {
            // pictures beyond the first are a nice-to-have
        }

        $related = collect();
        try {
            $related = $shops->restrict($shops->catalogue(), $context)
                ->where('p.category_id', $product->category_id)
                ->where('p.id', '!=', $product->product_id)
                ->latest('ri.updated_at')
                ->limit(60)
                ->get()
                ->unique('product_id')
                ->take(12)
                ->map(fn ($r) => MobileShape::product($shop, $presenter->present($r)))
                ->values();
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->ok(MobileShape::product($shop, $product) + [
            'description' => $product->description ?: null,
            'origin' => $product->origin ?? null,
            // the website's specification box (viewItem.blade.php .specs): Brand, Packaging, Weight
            'specs' => collect([
                'Brand' => $product->brand ?? null,
                'Packaging' => !empty($product->packaging_name) ? ucfirst(strtolower((string) $product->packaging_name)) : null,
                'Weight' => !empty($product->weight_value) ? trim(rtrim(rtrim((string) $product->weight_value, '0'), '.') . ' ' . ($product->weight_unit ?? '')) : null,
                'Origin' => $product->origin ?? null,
            ])->filter()->map(fn ($v, $k) => ['label' => $k, 'value' => (string) $v])->values(),
            'images' => $images,
            'sizes' => $sizes->map(fn ($s) => [
                'id' => (int) $s->id,
                'variant' => trim(($s->variant_label ?? '') ?: 'Standard'),
                'price' => MobileShape::money($s->final_price),
                'was' => $s->has_discount ? MobileShape::money($s->retail_price) : null,
                // the website's thumbnails under the main picture (viewItem.blade.php .sit tiles)
                'image' => $s->image_url ?? null,
                'discount' => $s->has_discount && $s->discount_percentage ? (int) $s->discount_percentage : null,
            ])->values(),
            'related' => $related,
            'max_quantity' => max(1, min(99, (int) ($product->stock_available ?? 99))),
            'context' => $this->contextData($shops, $context),
        ]);
    }

    public function stores(Request $request, string $shop)
    {
        [$shops] = $this->services($shop);
        $context = $shops->context($request);

        $stores = ($context['location'] && $context['radius'] && !$context['shop'])
            ? $shops->nearbyShops($context['location'], $context['radius'], 50)
            : collect();

        return $this->ok($stores->map(fn ($s) => MobileShape::store($s))->values(), [
            'context' => $this->contextData($shops, $context),
        ]);
    }

    public function category(Request $request, string $shop, int $id)
    {
        [$shops] = $this->services($shop);
        $category = ShopCatalog::category($shop, $id);
        if (!$category) {
            return $this->fail('This category was not found.', 404, 'not_found');
        }

        $context = $shops->context($request);
        $subs = collect();
        $brands = collect();
        try {
            $counts = $this->groupable($shops, $context)->where('p.category_id', $id)
                ->select('p.subcategory_id')->selectRaw('COUNT(*) as n')->groupBy('p.subcategory_id')
                ->pluck('n', 'p.subcategory_id');
            $subs = ShopCatalog::subCategories($shop, $id)
                ->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->name, 'count' => (int) ($counts[$s->id] ?? 0)])
                ->filter(fn ($s) => $s['count'] > 0)->values();

            $brands = $this->groupable($shops, $context)->where('p.category_id', $id)
                ->whereNotNull('p.brand')->where('p.brand', '!=', '')
                ->select('p.brand')->selectRaw('COUNT(*) as n')->groupBy('p.brand')
                ->orderByDesc('n')->limit(30)->pluck('p.brand')->values();
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->ok([
            'id' => (int) $category->id,
            'name' => $category->name,
            'subs' => $subs,
            'brands' => $brands,
        ]);
    }

    /* ------------------------------------------------------------------ helpers */

    /** @return array{0: ShopDiscovery, 1: ProductPresenter} */
    private function services(string $shop): array
    {
        abort_unless(MobileShops::isProductShop($shop), 404);

        return [
            app(MobileShops::PRODUCT_SHOPS[$shop]['discovery']),
            app(MobileShops::PRODUCT_SHOPS[$shop]['presenter']),
        ];
    }

    private function shopMeta(string $shop): array
    {
        $s = MobileShops::PRODUCT_SHOPS[$shop];

        return [
            'key' => $shop,
            'name' => MobileShops::name($shop),
            'color' => $s['color'],
            'tagline' => $s['tagline'],
            'adults_only' => (bool) ($s['adults_only'] ?? false),
        ];
    }

    /** what the app needs to explain an empty or limited list */
    private function contextData(ShopDiscovery $shops, array $context): array
    {
        return [
            'has_location' => !is_null($context['location']),
            'out_of_range' => $context['location'] && !$context['shop'] && is_null($context['radius']),
            'radius_km' => $context['radius'] ? round($context['radius'] / 1000, 1) : null,
            'cart_store' => $context['shop'] ? ['account' => $context['shop'], 'name' => $shops->shopName($context['shop'])] : null,
        ];
    }

    /** categories that have something for this buyer, biggest first, with a sample picture */
    private function categoriesWithCounts(string $shop, ShopDiscovery $shops, array $context): array
    {
        try {
            $counts = $this->groupable($shops, $context)
                ->select('p.category_id')
                ->selectRaw('COUNT(*) as n, MAX(ri.id) as sample_id')
                ->groupBy('p.category_id')
                ->get()
                ->keyBy('category_id');
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        $pictures = [];
        $ids = $counts->pluck('sample_id')->filter()->all();
        if ($ids) {
            try {
                $presenter = app(MobileShops::PRODUCT_SHOPS[$shop]['presenter']);
                $pictures = $shops->catalogue()->whereIn('ri.id', $ids)->get()
                    ->mapWithKeys(fn ($r) => [(int) $r->id => $presenter->imageUrl($r->image_path ?? null)])
                    ->all();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ShopCatalog::categories($shop)
            ->filter(fn ($c) => isset($counts[$c->id]))
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'name' => $c->name,
                'count' => (int) $counts[$c->id]->n,
                'image' => $pictures[(int) $counts[$c->id]->sample_id] ?? null,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /** the buyer's catalogue without the page's own columns, ready for GROUP BY */
    private function groupable(ShopDiscovery $shops, array $context): Builder
    {
        $query = $shops->restrict($shops->catalogue(), $context)->reorder();
        $query->bindings['select'] = [];

        return $query;
    }

    private function search(Builder $query, string $term): void
    {
        $escaped = addcslashes($term, '%_\\');
        $query->where(function ($q) use ($escaped) {
            $q->where('p.name', 'like', "%{$escaped}%")
                ->orWhere('p.brand', 'like', "%{$escaped}%")
                ->orWhere('b.name', 'like', "%{$escaped}%");
        })->orderByRaw('(p.name LIKE ?) DESC', ["{$escaped}%"]);
    }

    /**
     * The item exists but this buyer can't order it (shop too far, cart locked to another shop,
     * sold out). Like the website: offer the same product from a premium shop near them.
     */
    private function unavailable(string $shop, ShopDiscovery $shops, array $context, int $id)
    {
        $base = null;
        try {
            $base = DB::connection(ShopCatalog::SHOPS[$shop]['connection'])
                ->table('retail_inventory')->where('id', $id)->first(['product_id', 'item_id']);
        } catch (\Throwable $e) {
            report($e);
        }

        $alternative = null;
        if ($base && ($context['shop'] || $context['location'])) {
            try {
                $alt = $shops->alternative((int) $base->product_id, (int) $base->item_id, $context);
                $alternative = $alt ? ['id' => (int) $alt->id, 'store' => $alt->business_name] : null;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $message = match (true) {
            !$base => 'This item is no longer available.',
            (bool) $context['shop'] => 'This item isn’t available from the shop your cart is from.',
            (bool) $context['location'] => 'This item isn’t available from shops that deliver to your location.',
            default => 'This item is no longer available.',
        };

        return $this->fail($message, 404, 'not_available', ['alternative' => $alternative]);
    }
}
