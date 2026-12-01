<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\ShopCatalog;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Sitemaps for Google Search Console (and other search engines).
 *
 *   /sitemap.xml                    the index: lists the sitemaps below (submit this one)
 *   /sitemaps/pages.xml             home, information pages, every section and its sub-pages,
 *                                   shop categories
 *   /sitemaps/products-{shop}.xml   items of the four product shops (homemarket, liquorhub,
 *                                   glamroom, farmmarket) in stock at an open shop, and those shops' pages
 *   /sitemaps/gas.xml               Cooking Gas: each refill (brand + size) and each gas shop
 *   /sitemaps/water.xml             Water: each product and each water shop
 *   /sitemaps/home-city.xml         Home City listings and lister profiles
 *   /sitemaps/airbnb.xml            Airbnb stays
 *   /sitemaps/pros.xml              professionals' public profiles
 *
 * Only public pages (no account, cart, checkout, Hub or rider pages; those are also in
 * robots.txt). Each sitemap is built from the same rules the pages use, so it only lists
 * what a visitor can open, and is cached for SITEMAP_CACHE_MINUTES (360 = 6 hours).
 * A section that fails to load is left empty instead of breaking the whole sitemap.
 * Note: public/sitemap.xml (a fixed file) must not exist, or the web server serves it instead.
 */
class SitemapController extends Controller
{
    private const CACHE_MINUTES = 360;
    private const MAX_URLS = 45000;   // Google's limit is 50,000 per sitemap

    /** product shops: ShopCatalog key => discovery class (same catalogue as the shop pages) */
    private const PRODUCT_SHOPS = [
        'homemarket' => \App\Services\HomeMarket\ShopDiscovery::class,
        'liquorhub' => \App\Services\LiquorHub\ShopDiscovery::class,
        'glamroom' => \App\Services\GlamRoom\ShopDiscovery::class,
        'farmmarket' => \App\Services\FarmMarket\ShopDiscovery::class,
    ];

    public function index(): Response
    {
        $xml = $this->cached('index', function () {
            $maps = ['pages', 'gas', 'water', 'home-city', 'airbnb', 'pros'];
            foreach (array_keys(self::PRODUCT_SHOPS) as $shop) {
                $maps[] = 'products-' . $shop;
            }

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($maps as $name) {
                $out .= "  <sitemap>\n    <loc>" . $this->e($this->abs(url("/sitemaps/{$name}.xml"))) . "</loc>\n"
                    . '    <lastmod>' . now()->toAtomString() . "</lastmod>\n  </sitemap>\n";
            }

            return $out . "</sitemapindex>\n";
        });

        return $this->xml($xml);
    }

    public function show(string $name): Response
    {
        $build = match (true) {
            $name === 'pages' => fn () => $this->pages(),
            $name === 'gas' => fn () => $this->gas(),
            $name === 'water' => fn () => $this->water(),
            $name === 'home-city' => fn () => $this->homeCity(),
            $name === 'airbnb' => fn () => $this->airbnb(),
            $name === 'pros' => fn () => $this->pros(),
            str_starts_with($name, 'products-') && isset(self::PRODUCT_SHOPS[substr($name, 9)]) => fn () => $this->products(substr($name, 9)),
            default => null,
        };
        abort_unless($build, 404);

        return $this->xml($this->cached($name, fn () => $this->urlset($build())));
    }

    /* ---------------------------------------------------------------- the lists */

    /** home, information pages, sections and their sub-pages, shop categories */
    private function pages(): array
    {
        $urls = [];
        $add = function (string $routeOrPath, array $params = [], string $freq = 'weekly', float $priority = 0.7, $lastmod = null) use (&$urls) {
            if (str_starts_with($routeOrPath, '/')) {
                $urls[] = [url($routeOrPath), $lastmod, $freq, $priority];
            } elseif (Route::has($routeOrPath)) {
                $urls[] = [route($routeOrPath, $params), $lastmod, $freq, $priority];
            }
        };

        $add('/', [], 'daily', 1.0);
        $add('products', [], 'weekly', 0.8);   // every subdivision on one page

        // the shop sections and what's inside them
        foreach (['/home-market', '/liquor-hub', '/glam-room', '/farm-market', '/gas', '/water', '/home-city', '/airbnb'] as $section) {
            $add($section, [], 'daily', 0.9);
        }
        foreach (['homemarket', 'glamroom', 'farmmarket', 'liquorhub'] as $shop) {
            foreach (['deals', 'exclusives', 'shops'] as $page) {
                $add("{$shop}.{$page}", [], 'daily', 0.7);
            }
        }
        foreach (['/gas/cylinders', '/gas/brands', '/gas/shops'] as $p) {
            $add($p, [], 'weekly', 0.7);
        }
        foreach (['water.refill', 'water.bottled', 'water.clean', 'water.shops'] as $r) {
            $add($r, [], 'weekly', 0.7);
        }
        $add('homecity.listers', [], 'weekly', 0.6);
        $add('pros.index', [], 'daily', 0.8);

        // categories of the product shops (where the shop has category pages)
        foreach (array_keys(self::PRODUCT_SHOPS) as $shop) {
            $route = ShopCatalog::SHOPS[$shop]['route'] . '.category';
            if (!Route::has($route)) {
                continue;
            }
            foreach ($this->safe(fn () => ShopCatalog::categories($shop), collect()) as $c) {
                $add($route, ['id' => $c->id], 'weekly', 0.6);
            }
        }

        // information pages (config/smartmarket.php 'pages'), with their own "updated" date
        foreach (config('smartmarket.pages', []) as $slug => $page) {
            $add('/' . $slug, [], 'monthly', 0.4, $page['updated'] ?? null);
        }

        return $urls;
    }

    /** a product shop's items: in stock, priced, at an open shop with online selling */
    private function products(string $shop): array
    {
        $route = ShopCatalog::SHOPS[$shop]['item'] ?? null;
        if (!$route || !Route::has($route)) {
            return [];
        }

        $rows = $this->safe(function () use ($shop) {
            $q = app(self::PRODUCT_SHOPS[$shop])->catalogue();
            // just the ids: drop the page's own column list
            $q->columns = null;
            $q->bindings['select'] = [];

            return $q->select(['ri.id', 'ri.business_account'])->orderBy('ri.id')->limit(self::MAX_URLS)->get();
        }, collect());

        $urls = $rows->unique('id')->map(fn ($r) => [route($route, $r->id), null, 'daily', 0.6])->values()->all();

        // each shop's own page (/home-market/shops/{account}) for the shops that have items
        $shopRoute = ShopCatalog::SHOPS[$shop]['route'] . '.shop';
        if (Route::has($shopRoute)) {
            foreach ($rows->pluck('business_account')->filter()->unique() as $account) {
                if (preg_match('/^[A-Za-z0-9_-]+$/', (string) $account)) {
                    $urls[] = [route($shopRoute, $account), null, 'daily', 0.6];
                }
            }
        }

        return $urls;
    }

    /**
     * Cooking Gas: each refill page (/gas/view-gas?cylinder=&quantity=) and each shop page.
     * Shops: subscribed with e-commerce and open (GasCatalog rules 1-2, the same for every
     * visitor); refills: in stock at one of those shops. The visitor's own location / cart
     * (rules 3-4) are left out on purpose, so the list is the same whoever builds it.
     */
    private function gas(): array
    {
        $shops = $this->safe(fn () => app(\App\Services\CookingGas\GasCatalog::class)->context()['shops'], collect());
        $ids = $shops->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (!$ids) {
            return [];
        }

        $urls = [];
        if (Route::has('gas.cylinder.view')) {
            $refills = $this->safe(fn () => \App\Models\CookingGas\BusinessGasInventory::query()
                ->whereIn('business_id', $ids)
                ->where('filled_cylinders', '>', 0)
                ->distinct()
                ->orderBy('gas_cylinder_id')->orderBy('gas_quantity_id')
                ->limit(self::MAX_URLS)
                ->get(['gas_cylinder_id', 'gas_quantity_id']), collect());
            foreach ($refills as $r) {
                $urls[] = [route('gas.cylinder.view', ['cylinder' => $r->gas_cylinder_id, 'quantity' => $r->gas_quantity_id]), null, 'daily', 0.7];
            }
        }
        if (Route::has('gas.shop')) {
            foreach ($ids as $id) {
                $urls[] = [route('gas.shop', $id), null, 'daily', 0.6];
            }
        }

        return $urls;
    }

    /** Water: each product page and each shop page (WaterCatalog rules 1-2, as for gas) */
    private function water(): array
    {
        $shops = $this->safe(fn () => app(\App\Services\Water\WaterCatalog::class)->context()['shops'], collect());
        $accounts = $shops->pluck('account')->filter()->map(fn ($a) => (string) $a)->values()->all();
        if (!$accounts) {
            return [];
        }

        $urls = [];
        if (Route::has('water.product')) {
            $ids = $this->safe(fn () => \App\Models\Water\Inventory::query()
                ->whereIn('business_account', $accounts)
                ->orderBy('id')
                ->limit(self::MAX_URLS)
                ->pluck('id'), collect());
            foreach ($ids as $id) {
                $urls[] = [route('water.product', $id), null, 'daily', 0.7];
            }
        }
        if (Route::has('water.shop')) {
            foreach ($shops as $s) {
                $urls[] = [route('water.shop', $s->id), null, 'daily', 0.6];
            }
        }

        return $urls;
    }

    /** Home City: each listing (one page per listing) and each lister's profile */
    private function homeCity(): array
    {
        $cards = $this->safe(fn () => collect($this->callPrivate(\App\Http\Controllers\Web\HomeCity\PropertyController::class, 'cards')), collect());

        $urls = [];
        if (Route::has('homecity.listing.view')) {
            foreach ($cards->unique('listing_id') as $c) {
                $c = (object) $c;
                $urls[] = [route('homecity.listing.view', $c->listing_id), null, 'daily', 0.7];
            }
        }
        if (Route::has('homecity.lister')) {
            foreach ($cards->pluck('lister_id')->filter()->unique() as $account) {
                $urls[] = [route('homecity.lister', $account), null, 'weekly', 0.5];
            }
        }

        return $urls;
    }

    /** Airbnb: each stay that is listed */
    private function airbnb(): array
    {
        if (!Route::has('airbnb.stay')) {
            return [];
        }
        // stays() returns [stays, true when they are the config samples]: samples are not listed
        [$stays, $sample] = $this->safe(fn () => $this->callPrivate(\App\Http\Controllers\Web\Airbnb\StayController::class, 'stays', [null]), [collect(), true]);
        if ($sample) {
            return [];
        }

        return collect($stays)->map(fn ($s) => [route('airbnb.stay', ((object) $s)->id), null, 'daily', 0.7])->values()->all();
    }

    /** Pros: active professionals' profiles */
    private function pros(): array
    {
        if (!Route::has('pros.show')) {
            return [];
        }
        $rows = $this->safe(fn () => \App\Support\Professionals::db()->table('professionals')
            ->where('account_status', 'active')
            ->whereNotNull('account')
            ->orderBy('id')
            ->limit(self::MAX_URLS)
            ->pluck('account'), collect());

        return $rows->filter(fn ($a) => preg_match('/^PRO[0-9]+$/', (string) $a))
            ->map(fn ($a) => [route('pros.show', $a), null, 'weekly', 0.6])
            ->values()->all();
    }

    /* ---------------------------------------------------------------- helpers */

    /** <urlset> from [loc, lastmod|null, changefreq, priority] rows (duplicates dropped) */
    private function urlset(array $urls): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $seen = [];
        foreach (array_slice($urls, 0, self::MAX_URLS) as [$loc, $lastmod, $freq, $priority]) {
            if (isset($seen[$loc])) {
                continue;
            }
            $seen[$loc] = true;
            $out .= "  <url>\n    <loc>" . $this->e($this->abs($loc)) . "</loc>\n";
            if ($date = $this->date($lastmod)) {
                $out .= "    <lastmod>{$date}</lastmod>\n";
            }
            $out .= "    <changefreq>{$freq}</changefreq>\n"
                . '    <priority>' . number_format($priority, 1) . "</priority>\n  </url>\n";
        }

        return $out . "</urlset>\n";
    }

    private function cached(string $key, \Closure $build): string
    {
        $minutes = (int) env('SITEMAP_CACHE_MINUTES', self::CACHE_MINUTES);

        return Cache::remember('sitemap.' . $key, now()->addMinutes(max(1, $minutes)), $build);
    }

    private function xml(string $body): Response
    {
        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',   // the sitemap itself is not a search result
        ]);
    }

    /** the site's own address (APP_URL), so every link is https even behind a proxy */
    private function abs(string $url): string
    {
        $root = rtrim((string) config('app.url'), '/');
        if ($root === '' || !preg_match('#^https?://#', $root)) {
            return $url;
        }
        $path = preg_replace('#^https?://[^/]+#', '', $url);

        return $root . ($path === '' ? '/' : $path);
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function date($value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** run a list builder; on a database / code error report it and return the fallback */
    private function safe(\Closure $fn, $fallback)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            report($e);

            return $fallback;
        }
    }

    /** reuse a listing page's own (private) list builder, so the sitemap follows the same rules */
    private function callPrivate(string $class, string $method, array $args = [])
    {
        $instance = app($class);

        return (fn () => $this->{$method}(...$args))->call($instance);
    }
}
