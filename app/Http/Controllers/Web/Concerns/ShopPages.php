<?php

namespace App\Http\Controllers\Web\Concerns;

use App\Support\ShopCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Category, Hot sales, Online exclusives, Shops near you and one-shop pages, and the category
 * tiles / rows on the home page, shared by the four product shops. The controller using it has $this->shops
 * (ShopDiscovery) and $this->presenter (ProductPresenter) and says which shop it is.
 *
 *   Hot sales          discounts running now, best sellers first (customer.order_items, last 60 days)
 *   Online exclusives  every discount running now in shops with an active subscription that
 *                      includes e-commerce (catalogue() already requires that), biggest first
 *
 * Both follow the home page's rules (cart shop / delivery radius) so every item opens and can
 * be added to the cart; with no location set they cover every such shop.
 */
trait ShopPages
{
    /** 'homemarket' | 'liquorhub' | 'glamroom' | 'farmmarket' */
    abstract protected function shopKey(): string;

    /**
     * A restricted catalogue() query for GROUP BY counts: its select list is replaced, so the
     * bindings of restrict()'s "distance AS distance_meters" column have to go too.
     */
    /**
     * The item page when the buyer can't order this item (ViewItem found nothing for them),
     * typically: they opened it without a location, then set one the shop is too far from.
     *
     *  - a shop with a premium listing that they can order from has the same product (same
     *    size first, then the nearest): go to it there, with a short note
     *  - otherwise: back to the shop's home page, with a short note
     */
    protected function itemElsewhere($inventoryId, array $context)
    {
        $meta = ShopCatalog::meta($this->shopKey());
        $base = \Illuminate\Support\Facades\DB::connection($meta['connection'])
            ->table('retail_inventory')->where('id', $inventoryId)->first(['product_id', 'item_id']);

        if ($base && ($context['shop'] || $context['location'])) {
            try {
                $alt = $this->shops->alternative((int) $base->product_id, (int) $base->item_id, $context);
            } catch (\Throwable $e) {
                report($e);
                $alt = null;
            }
            if ($alt) {
                $sameSize = (int) $alt->item_id === (int) $base->item_id;
                $why = $context['shop'] ? 'the shop your cart is from' : 'a shop that delivers to you';

                return redirect()->route($meta['item'], $alt->id)->with('info',
                    ($sameSize ? 'This item is' : 'This item, in another size, is') . " available from {$alt->business_name}, {$why}.");
            }
        }

        $why = match (true) {
            !$base => 'That item is no longer available.',
            (bool) $context['shop'] => 'That item isn’t available from the shop your cart is from.',
            (bool) $context['location'] => 'That item isn’t available from shops that deliver to your location. Here’s what is.',
            default => 'That item is no longer available.',
        };

        return redirect()->route($meta['route'] . '.home')->with('info', $why);
    }

    private function groupable(array $context)
    {
        $query = $this->shops->restrict($this->shops->catalogue(), $context)->reorder();
        $query->bindings['select'] = [];

        return $query;
    }

    /** /<shop>/category/{id}?sub=&brand=&sort=&offers=1 */
    public function category(Request $request, int $id)
    {
        $meta = ShopCatalog::meta($this->shopKey());
        $category = ShopCatalog::category($this->shopKey(), $id);
        abort_unless($category, 404);

        $context = $this->shops->context($request);
        $query = $this->shops->restrict($this->shops->catalogue(), $context)->where('p.category_id', $id);

        $subs = ShopCatalog::subCategories($this->shopKey(), $id);
        $sub = (int) $request->query('sub');
        if ($sub && $subs->contains('id', $sub)) {
            $query->where('p.subcategory_id', $sub);
        }
        if ($request->boolean('offers')) {
            ShopCatalog::onOffer($query);
        }

        // brands in this category for this buyer (sidebar filter)
        $brands = collect();
        try {
            $brands = $this->groupable($context)->where('p.category_id', $id)
                ->whereNotNull('p.brand')->where('p.brand', '!=', '')
                ->select('p.brand')->selectRaw('COUNT(*) as n')->groupBy('p.brand')
                ->orderByDesc('n')->limit(20)->pluck('n', 'p.brand');
        } catch (\Throwable $e) {
            report($e);
        }
        $brand = (string) $request->query('brand', '');
        if ($brand !== '' && $brands->has($brand)) {
            $query->where('p.brand', $brand);
        } else {
            $brand = '';
        }

        // sub-categories with something for this buyer only
        try {
            $subCounts = $this->groupable($context)->where('p.category_id', $id)
                ->select('p.subcategory_id')->selectRaw('COUNT(*) as n')->groupBy('p.subcategory_id')
                ->pluck('n', 'p.subcategory_id');
            $subs = $subs->map(fn ($s) => (object) ['id' => $s->id, 'name' => $s->name, 'count' => (int) ($subCounts[$s->id] ?? 0)])
                ->filter(fn ($s) => $s->count > 0 || $s->id === $sub)->values();
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->listing($request, $query, $context, [
            'kind'     => 'category',
            'title'    => $category->name,
            'icon'     => ShopCatalog::icon($category->name),
            'category' => $category,
            'subs'     => $subs,
            'sub'      => $sub,
            'brands'   => $brands,
            'brand'    => $brand,
        ]);
    }

    /** /<shop>/deals — Hot sales near the buyer. */
    public function deals(Request $request)
    {
        $context = $this->shops->context($request);
        $query = ShopCatalog::onOffer($this->shops->restrict($this->shops->catalogue(), $context));

        return $this->listing($request, $query, $context, [
            'kind'  => 'deals',
            'title' => 'Hot sales',
            'icon'  => 'fa-solid fa-fire',
            'intro' => 'Best-selling offers running now in shops that deliver to you.',
        ], 'popular');
    }

    /** /<shop>/online-exclusives — every discount from shops selling online (e-commerce subscription). */
    public function exclusives(Request $request)
    {
        $context = $this->shops->context($request);
        $query = ShopCatalog::onOffer($this->shops->restrict($this->shops->catalogue(), $context));

        return $this->listing($request, $query, $context, [
            'kind'  => 'exclusives',
            'title' => 'Online exclusives',
            'icon'  => 'fa-solid fa-bolt',
            'intro' => 'Discounts you only get when you order online on Smart Market.',
        ], 'discount');
    }

    /**
     * /<shop>/shops — shops that deliver to the buyer, nearest first (without a delivery
     * location: every open shop selling online, A–Z). Same rules as the home page's
     * "Shops near you": subscribed with e-commerce, open, with stock.
     */
    public function shops(Request $request)
    {
        $meta = ShopCatalog::meta($this->shopKey());
        $context = $this->shops->context($request);
        $max = (int) config($this->shopKey() . '.max_radius_m', config('homemarket.max_radius_m', 3000));

        // items each shop has for sale
        $counts = collect();
        try {
            $q = $this->shops->catalogue()->reorder();
            $q->bindings['select'] = [];
            $counts = $q->select('ri.business_account')->selectRaw('COUNT(*) as n')
                ->groupBy('ri.business_account')->pluck('n', 'ri.business_account');
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if ($context['location']) {
                $shops = $this->shops->nearbyShops($context['location'], $max, 60);
            } else {
                $q = $this->shops->catalogue()->reorder();
                $q->bindings['select'] = [];
                $names = $counts->isEmpty() ? collect() : $q->select('b.account', 'b.name')->distinct()->pluck('b.name', 'b.account');
                $shops = $names->map(fn ($name, $account) => (object) [
                    'account' => $account,
                    'name' => $name,
                    'distance_m' => null,
                    'distance_km' => null,
                    'eta_min' => null,
                    'initial' => mb_strtoupper(mb_substr(trim((string) $name) ?: 'S', 0, 1)),
                ])->sortBy('name')->values();
            }
        } catch (\Throwable $e) {
            report($e);
            $shops = collect();
        }

        $shops = $shops->map(function ($s) use ($counts, $meta, $context) {
            $s->items = (int) ($counts[$s->account] ?? 0);
            $s->url = route($meta['route'] . '.shop', $s->account);
            $s->in_cart = $context['shop'] === $s->account;
            return $s;
        });

        return view('shop.shops', [
            'meta' => $meta,
            'shops' => $shops,
            'hasLocation' => (bool) $context['location'],
            'radiusKm' => round($max / 1000, 1),
            'cartShopName' => $this->shops->shopName($context['shop']),
        ]);
    }

    /**
     * /<shop>/shops/{account} — everything one shop sells (?category= ?sort=). Only an open,
     * subscribed shop with e-commerce, inside the delivery radius when a location is set.
     * Adding from another shop than the cart's offers to switch shops (CartController).
     */
    public function shop(Request $request, string $account)
    {
        $meta = ShopCatalog::meta($this->shopKey());
        $context = $this->shops->context($request);
        $loc = $context['location'];

        if ($loc && !$this->shops->shopInRange($account, $loc['latitude'], $loc['longitude'])) {
            abort(404);
        }

        $query = $this->shops->catalogue()->where('ri.business_account', $account);
        try {
            abort_unless((clone $query)->exists(), 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            abort(404);
        }

        $name = $this->shops->shopName($account) ?? 'Shop';

        // this shop's categories (filter)
        $shopCats = collect();
        try {
            $q = $this->shops->catalogue()->reorder()->where('ri.business_account', $account);
            $q->bindings['select'] = [];
            $n = $q->select('p.category_id')->selectRaw('COUNT(*) as n')->groupBy('p.category_id')->pluck('n', 'p.category_id');
            $shopCats = ShopCatalog::categories($this->shopKey())
                ->filter(fn ($c) => isset($n[$c->id]))
                ->map(fn ($c) => (object) ['id' => $c->id, 'name' => $c->name, 'count' => (int) $n[$c->id]])
                ->values();
        } catch (\Throwable $e) {
            report($e);
        }
        $cat = (int) $request->query('category');
        if ($cat && $shopCats->contains('id', $cat)) {
            $query->where('p.category_id', $cat);
        } else {
            $cat = 0;
        }

        // distance from the delivery location
        $intro = 'Everything ' . $name . ' sells on Smart Market.';
        if ($loc) {
            $near = $this->shops->nearbyShops($loc, (int) config($this->shopKey() . '.max_radius_m', config('homemarket.max_radius_m', 3000)), 100)
                ->firstWhere('account', $account);
            if ($near) {
                $intro = ($near->distance_km < 0.1 ? 'Under 100 m' : $near->distance_km . ' km') . ' from your delivery location · about ' . $near->eta_min . ' min to deliver.';
            }
        }
        if ($context['shop'] && $context['shop'] !== $account) {
            $intro .= ' Your cart is from ' . ($this->shops->shopName($context['shop']) ?? 'another shop') . '; adding from here lets you switch shops.';
        }

        return $this->listing($request, $query, $context, [
            'kind'      => 'shop',
            'title'     => $name,
            'icon'      => 'fa-solid fa-store',
            'intro'     => $intro,
            'shopCats'  => $shopCats,
            'shopCat'   => $cat,
            'account'   => $account,
        ]);
    }

    /** One listing page: sort, page of 40, plus the earliest end date of the offers on it. */
    private function listing(Request $request, $query, array $context, array $page, string $defaultSort = 'new')
    {
        $meta = ShopCatalog::meta($this->shopKey());
        $sort = array_key_exists($request->query('sort'), ShopCatalog::sorts()) ? $request->query('sort') : $defaultSort;

        $products = ShopCatalog::applySort($query, $sort, $this->shopKey())
            ->simplePaginate(40)
            ->withQueryString()
            ->through(fn ($row) => $this->presenter->present($row));

        $endsAt = collect($products->items())
            ->filter(fn ($p) => $p->has_discount && !empty($p->discount_stop))
            ->map(fn ($p) => \Carbon\Carbon::parse($p->discount_stop))
            ->filter(fn ($d) => $d->isFuture() && $d->lte(now()->addDays(7)))
            ->min();

        return view('shop.listing', array_merge($page, [
            'meta'         => $meta,
            'products'     => $products,
            'sort'         => $sort,
            'sorts'        => ShopCatalog::sorts(),
            'endsAt'       => $endsAt,
            'categories'   => ShopCatalog::categories($this->shopKey()),
            'subs'         => $page['subs'] ?? collect(),
            'sub'          => $page['sub'] ?? 0,
            'brands'       => $page['brands'] ?? collect(),
            'brand'        => $page['brand'] ?? '',
            'hasLocation'  => !is_null($context['location']),
            'cartShopName' => $this->shops->shopName($context['shop']),
            'shopCats'     => $page['shopCats'] ?? collect(),
            'shopCat'      => $page['shopCat'] ?? 0,
        ]));
    }

    /**
     * For the home page: category tiles (sales tiles first, then the categories with products
     * listed for this buyer, biggest first, each with a picture), and a row of products for the biggest
     * categories. Drawn by shop/category-icons.blade.php.
     */
    protected function shopHome(array $context, Collection $products): array
    {
        $shop = $this->shopKey();
        $meta = ShopCatalog::meta($shop);
        $categories = ShopCatalog::categories($shop);

        // items per category for this buyer + one item id per category for its picture
        $counts = collect();
        try {
            $now = now();
            $counts = $this->groupable($context)
                ->select('p.category_id')
                ->selectRaw('COUNT(*) as n, MAX(ri.id) as sample_id')
                ->selectRaw('SUM(CASE WHEN ri.discount > 0 AND (ri.discount_start IS NULL OR ri.discount_start <= ?) AND (ri.discount_stop IS NULL OR ri.discount_stop >= ?) THEN 1 ELSE 0 END) as offers', [$now, $now])
                ->groupBy('p.category_id')
                ->get()
                ->keyBy('category_id');
        } catch (\Throwable $e) {
            report($e);
        }

        $pictures = [];
        $sampleIds = $counts->pluck('sample_id')->filter()->all();
        if ($sampleIds) {
            try {
                $pictures = $this->shops->catalogue()->whereIn('ri.id', $sampleIds)->get()
                    ->mapWithKeys(fn ($row) => [$row->category_id => $this->presenter->present($row)->image_url])
                    ->all();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // a picture from config/<shop>.php category_tiles wins when its label matches
        $icons = collect(config($shop . '.category_tiles', []))
            ->filter(fn ($t) => !empty($t['file']))
            ->mapWithKeys(fn ($t) => [mb_strtolower($t['label']) => $t['file']]);
        $mediaClass = '\\App\\Services\\' . $meta['views'] . '\\MediaGallery';

        // the shop's real categories, only those with products listed by shops this buyer can
        // order from (a category with nothing listed is not shown), biggest first
        $tiles = $categories
            ->values()
            ->filter(fn ($c) => ($counts[$c->id]->n ?? 0) > 0)
            ->sortBy(fn ($c, $i) => [-($counts[$c->id]->n ?? 0), $i])
            ->map(fn ($c) => (object) [
                'id'    => $c->id,
                'name'  => $c->name,
                'count' => (int) ($counts[$c->id]->n ?? 0),
                'offers'=> (int) ($counts[$c->id]->offers ?? 0),
                'url'   => route($meta['route'] . '.category', $c->id),
                'image' => isset($icons[mb_strtolower($c->name)])
                    ? app($mediaClass)->categoryIcon($icons[mb_strtolower($c->name)])
                    : ($pictures[$c->id] ?? null),
                'icon'  => ShopCatalog::icon($c->name),
            ])
            ->values();

        // offers: near the buyer (from the home page's items) and in any online shop
        $dealsCount = $products->where('has_discount', true)->count();
        $dealsTop = (int) $products->where('has_discount', true)->max('discount_percentage');
        // every running discount this buyer can order (same rules as the page it opens)
        try {
            $exclusives = ShopCatalog::onOffer($this->shops->restrict($this->shops->catalogue(), $context))->count();
        } catch (\Throwable $e) {
            report($e);
            $exclusives = 0;
        }

        // the shop's own pictures for the two offer tiles (config/<shop>.php category_tiles)
        $offerPics = [];
        foreach (config($shop . '.category_tiles', []) as $t) {
            $label = mb_strtolower($t['label'] ?? '');
            if (!empty($t['file']) && (str_contains($label, 'hot') || str_contains($label, 'exclusive'))) {
                $offerPics[str_contains($label, 'hot') ? 'hot' : 'excl'] = $t['file'];
            }
        }

        $endsAt = $products->where('has_discount', true)
            ->pluck('discount_stop')->filter()
            ->map(fn ($d) => \Carbon\Carbon::parse($d))
            ->filter(fn ($d) => $d->isFuture() && $d->lte(now()->addDays(7)))
            ->min();

        $size = (int) config($shop . '.row_size', 20);

        // a product row for every category with items for this buyer (biggest first, the same
        // order as the tiles; the products in each row are random), each loaded on its own so no category is left out because the
        // home page's sample of recent items missed it. config/<shop>.php home_category_rows caps it.
        $categoryRows = $tiles
            ->take((int) config($shop . '.home_category_rows', 16))
            ->map(function ($t) use ($context, $size) {
                try {
                    // a random pick of the category's items, in random order, new on every visit
                    $items = $this->shops->restrict($this->shops->catalogue(), $context)
                        ->where('p.category_id', $t->id)
                        ->reorder()
                        ->inRandomOrder()
                        ->limit($size * 2)
                        ->get()
                        ->map(fn ($row) => $this->presenter->present($row))
                        ->unique('product_id')
                        ->take($size)
                        ->values();
                } catch (\Throwable $e) {
                    report($e);
                    $items = collect();
                }

                return (object) ['title' => $t->name, 'url' => $t->url, 'products' => $items];
            })
            ->filter(fn ($row) => $row->products->isNotEmpty())
            ->values();

        // the discounted row: every running offer this buyer can order, biggest discount first
        try {
            $discounted = ShopCatalog::onOffer($this->shops->restrict($this->shops->catalogue(), $context))
                ->latest('ri.updated_at')
                ->limit($size * 3)
                ->get()
                ->map(fn ($row) => $this->presenter->present($row))
                ->where('has_discount', true)
                ->unique('product_id')
                ->sortByDesc('discount_percentage')
                ->take($size)
                ->values();
        } catch (\Throwable $e) {
            report($e);
            $discounted = collect();
        }
        if ($discounted->isEmpty()) {
            $discounted = $products->where('has_discount', true)->sortByDesc('discount_percentage')->take($size)->values();
        }

        return [
            'meta'          => $meta,
            'tiles'         => $tiles,
            'hasCategories' => $categories->isNotEmpty(),
            'deals'         => max($dealsCount, 0),
            'dealsTop'      => $dealsTop,
            'dealsUrl'      => route($meta['route'] . '.deals'),
            'exclusives'    => (int) $exclusives,
            'exclusivesUrl' => route($meta['route'] . '.exclusives'),
            'hotPic'        => isset($offerPics['hot']) ? app($mediaClass)->categoryIcon($offerPics['hot']) : null,
            'exclPic'       => isset($offerPics['excl']) ? app($mediaClass)->categoryIcon($offerPics['excl']) : null,
            'endsAt'        => $endsAt,
            'categoryRows'  => $categoryRows,
            'discounted'    => $discounted,
        ];
    }
}
