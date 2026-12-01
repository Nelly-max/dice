<?php

namespace App\Console\Commands;

use App\Models\HomeCity\Listing;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

/**
 * php artisan sitemap:generate
 *
 * Writes the sitemaps Google Search Console reads:
 *   public/sitemap.xml              index: one entry per section below
 *   public/sitemaps/pages.xml       home, products, about/help/contact/terms/privacy, every market's main pages
 *   public/sitemaps/<market>.xml    shops, categories and products that customers can open right now
 *   (a section over 40,000 links is split: <market>-2.xml, <market>-3.xml ...)
 *
 * Only public pages that open for a visitor with no account and no location: products in stock in
 * open shops with e-commerce on their plan (the same rules the shop pages use), active listings and
 * stays, approved professionals. Cart, checkout, account, hub, payment and search pages are never listed.
 *
 * Runs every night (routes/console.php). Links use SITEMAP_URL (default https://smartmarket.co.ke),
 * not APP_URL, so a run on a local or tunnel copy still writes the real domain.
 */
class GenerateSitemap extends Command
{
    protected $signature = 'sitemap:generate {--url= : Site address to write into the links (default SITEMAP_URL)}';

    protected $description = 'Build public/sitemap.xml and public/sitemaps/*.xml for Google Search Console';

    private const PER_FILE = 40000;          // Google's limit is 50,000 links per file

    private string $base;

    private array $written = [];             // [file name => lastmod]

    public function handle(): int
    {
        $this->base = rtrim((string) ($this->option('url') ?: config('smartmarket.sitemap_url', env('SITEMAP_URL', 'https://smartmarket.co.ke'))), '/');
        URL::forceRootUrl($this->base);
        URL::forceScheme(parse_url($this->base, PHP_URL_SCHEME) ?: 'https');

        File::ensureDirectoryExists(public_path('sitemaps'));
        foreach (File::glob(public_path('sitemaps/*.xml')) as $old) {
            File::delete($old);
        }

        $this->section('pages', fn () => $this->pages());

        foreach ([
            'home-market' => ['homemarket', \App\Services\HomeMarket\ShopDiscovery::class],
            'liquor-hub'  => ['liquorhub', \App\Services\LiquorHub\ShopDiscovery::class],
            'glam-room'   => ['glamroom', \App\Services\GlamRoom\ShopDiscovery::class],
            'farm-market' => ['farmmarket', \App\Services\FarmMarket\ShopDiscovery::class],
        ] as $file => [$shop, $discovery]) {
            $this->section($file, fn () => $this->productShop($shop, $discovery));
        }

        $this->section('water', fn () => $this->water());
        $this->section('gas', fn () => $this->gas());
        $this->section('home-city', fn () => $this->homeCity());
        $this->section('airbnb', fn () => $this->airbnb());
        $this->section('pros', fn () => $this->pros());

        $this->writeIndex();

        $this->info('Sitemap written: ' . $this->base . '/sitemap.xml (' . count($this->written) . ' files)');

        return self::SUCCESS;
    }

    /* ------------------------------------------------------------------ */
    /* sections: each yields [url, lastmod|null, changefreq, priority]     */
    /* ------------------------------------------------------------------ */

    private function pages(): iterable
    {
        $today = now()->toDateString();

        yield [route('home'), $today, 'daily', '1.0'];
        yield [route('products'), $today, 'weekly', '0.8'];

        foreach (config('smartmarket.pages', []) as $slug => $page) {
            yield [route('page', $slug), $page['updated'] ?? null, 'monthly', '0.4'];
        }

        // every market's own pages
        $named = [
            'homemarket.home' => '0.9', 'homemarket.deals' => '0.7', 'homemarket.exclusives' => '0.6', 'homemarket.shops' => '0.7',
            'liquorhub.home'  => '0.9', 'liquorhub.deals' => '0.7', 'liquorhub.exclusives' => '0.6', 'liquorhub.shops' => '0.7',
            'glamroom.home'   => '0.9', 'glamroom.deals' => '0.7', 'glamroom.exclusives' => '0.6', 'glamroom.shops' => '0.7',
            'farmmarket.home' => '0.9', 'farmmarket.deals' => '0.7', 'farmmarket.exclusives' => '0.6', 'farmmarket.shops' => '0.7',
            'water.index' => '0.9', 'water.refill' => '0.7', 'water.bottled' => '0.7', 'water.clean' => '0.7', 'water.shops' => '0.7',
            'gas.products.index' => '0.9', 'gas.cylinders' => '0.7', 'gas.brands' => '0.6', 'gas.shops' => '0.7',
            'homecity.index' => '0.9', 'homecity.listers' => '0.6',
            'airbnb.index' => '0.9',
            'pros.index' => '0.8',
        ];
        foreach ($named as $name => $priority) {
            if (Route::has($name)) {
                yield [route($name), $today, 'daily', $priority];
            }
        }
    }

    /** Home Market, Liquor Hub, Glam Room, Farm Market: shops, categories, products */
    private function productShop(string $shop, string $discoveryClass): iterable
    {
        $rows = app($discoveryClass)->catalogue()
            ->reorder()
            ->select(['ri.id as inventory_id', 'ri.updated_at', 'b.account as business_account', 'p.category_id'])
            ->orderBy('ri.id')
            ->get();

        $shops = [];
        $categories = [];

        foreach ($rows as $r) {
            $when = $r->updated_at ? Carbon::parse($r->updated_at)->toDateString() : null;
            $shops[$r->business_account] = max($shops[$r->business_account] ?? '', (string) $when);
            if ($r->category_id) {
                $categories[$r->category_id] = max($categories[$r->category_id] ?? '', (string) $when);
            }
        }

        foreach ($shops as $account => $when) {
            yield [route("$shop.shop", $account), $when ?: null, 'daily', '0.7'];
        }
        foreach ($categories as $id => $when) {
            yield [route("$shop.category", $id), $when ?: null, 'daily', '0.7'];
        }
        foreach ($rows as $r) {
            yield [$this->productUrl($shop, $r->inventory_id), $r->updated_at ? Carbon::parse($r->updated_at)->toDateString() : null, 'weekly', '0.6'];
        }
    }

    private function productUrl(string $shop, $inventoryId): string
    {
        $prefix = ['homemarket' => 'home-market', 'liquorhub' => 'liquor-hub', 'glamroom' => 'glam-room', 'farmmarket' => 'farm-market'][$shop];

        return $this->base . '/' . $prefix . '/product/viewItem/' . $inventoryId;
    }

    private function water(): iterable
    {
        $shops = (fn () => $this->eligibleShops())->call(app(\App\Services\Water\WaterCatalog::class));
        $accounts = $shops->pluck('account')->all();

        foreach ($shops as $s) {
            yield [route('water.shop', $s->id), null, 'daily', '0.7'];
        }

        if ($accounts) {
            $items = DB::connection('water')->table('inventory')
                ->whereIn('business_account', $accounts)
                ->where(fn ($q) => $q->whereNotNull('refill_price')->orWhereNotNull('sale_price'))
                ->orderBy('id')
                ->get(['id', 'updated_at']);

            foreach ($items as $i) {
                yield [route('water.product', $i->id), $i->updated_at ? Carbon::parse($i->updated_at)->toDateString() : null, 'weekly', '0.6'];
            }
        }
    }

    private function gas(): iterable
    {
        $shops = (fn () => $this->eligibleShops())->call(app(\App\Services\CookingGas\GasCatalog::class));

        foreach ($shops as $s) {
            yield [route('gas.shop', $s->id), null, 'daily', '0.7'];
        }
    }

    private function homeCity(): iterable
    {
        $accounts = (fn () => $this->listableAccounts())->call(app(\App\Http\Controllers\Web\HomeCity\PropertyController::class));
        if (!$accounts) {
            return;
        }

        $listings = Listing::on('homecity')
            ->where('status', 'active')
            ->whereIn('lister_id', array_keys($accounts))
            ->orderBy('id')
            ->get(['id', 'updated_at']);

        foreach ($listings as $l) {
            yield [route('homecity.listing.view', $l->id), optional($l->updated_at)->toDateString(), 'weekly', '0.7'];
        }
    }

    private function airbnb(): iterable
    {
        $stays = (fn () => $this->fromDatabase())->call(app(\App\Http\Controllers\Web\Airbnb\StayController::class));

        foreach ($stays as $s) {
            yield [route('airbnb.stay', (string) $s->id), null, 'weekly', '0.7'];
        }
    }

    private function pros(): iterable
    {
        if (!\App\Support\Professionals::ready() || !Route::has('pros.show')) {
            return;
        }

        $pros = \App\Support\Professionals::db()->table('professionals')
            ->where('status', 'active')
            ->orderBy('id')
            ->get(['account', 'updated_at']);

        foreach ($pros as $p) {
            yield [route('pros.show', $p->account), $p->updated_at ? Carbon::parse($p->updated_at)->toDateString() : null, 'weekly', '0.6'];
        }
    }

    /* ------------------------------------------------------------------ */
    /* writing                                                            */
    /* ------------------------------------------------------------------ */

    /** run one section; a failing section is skipped (and reported), the rest still get written */
    private function section(string $name, callable $source): void
    {
        try {
            $urls = [];
            $seen = [];
            foreach ($source() as $u) {
                if (!isset($seen[$u[0]])) {
                    $seen[$u[0]] = true;
                    $urls[] = $u;
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $this->warn("Skipped {$name}: " . $e->getMessage());
            return;
        }

        if (!$urls) {
            $this->line("  {$name}: nothing to list");
            return;
        }

        foreach (array_chunk($urls, self::PER_FILE) as $i => $chunk) {
            $file = $name . ($i ? '-' . ($i + 1) : '') . '.xml';
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            $last = null;
            foreach ($chunk as [$loc, $lastmod, $freq, $priority]) {
                $xml .= "  <url>\n    <loc>" . $this->esc($loc) . "</loc>\n";
                if ($lastmod) {
                    $xml .= "    <lastmod>{$lastmod}</lastmod>\n";
                    $last = max((string) $last, $lastmod);
                }
                $xml .= "    <changefreq>{$freq}</changefreq>\n    <priority>{$priority}</priority>\n  </url>\n";
            }
            $xml .= "</urlset>\n";

            File::put(public_path('sitemaps/' . $file), $xml);
            $this->written[$file] = $last ?: now()->toDateString();
            $this->line("  {$file}: " . count($chunk) . ' links');
        }
    }

    private function writeIndex(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($this->written as $file => $lastmod) {
            $xml .= "  <sitemap>\n    <loc>" . $this->esc($this->base . '/sitemaps/' . $file) . "</loc>\n    <lastmod>{$lastmod}</lastmod>\n  </sitemap>\n";
        }
        $xml .= "</sitemapindex>\n";

        File::put(public_path('sitemap.xml'), $xml);
    }

    private function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
