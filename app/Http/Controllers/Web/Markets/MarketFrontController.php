<?php

namespace App\Http\Controllers\Web\Markets;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public pages of the new markets (config/newmarkets.php). Open to everyone, no login.
 *
 *   shop markets (Foods … Auto Parts)   home · category · shop · product (/p/{token})
 *   Auto Parts: shop by car (?car=Make|Model&year=2016, kept for the visit): only parts that fit
 *   fleet markets (Car Hire, Heavy Machines)   home · shop · unit (/u/{token})
 *
 * Only what open shops list is shown: products.status = active (shop) or fleet units that
 * are not hidden (fleet), of businesses whose shop_status is open. Customers contact the
 * shop by phone or WhatsApp to order / hire.
 */
class MarketFrontController extends Controller
{
    /* ================================================================== */
    /*  Market home                                                        */
    /* ================================================================== */

    public function home(Request $request, string $link)
    {
        $m = $this->market($link);
        if (!$this->ready($m)) {
            return view('markets.notReady', compact('m', 'link'));
        }
        $q = trim((string) $request->query('q', ''));

        if ($m['kind'] === 'fleet') {
            $units = $this->fleetUnits($m)->when($q !== '', fn ($c) => $c->filter(fn ($u) => Str::contains(Str::lower($u->title . ' ' . $u->type), Str::lower($q))))->values();
            $types = $units->groupBy('type')->map->count()->sortDesc();
            $type = (string) $request->query('type', '');
            $shown = $type !== '' ? $units->where('type', $type)->values() : $units;

            return view('markets.fleet.home', compact('m', 'link', 'units', 'shown', 'types', 'type', 'q') + ['shops' => $this->shops($m)]);
        }

        $db = DB::connection($m['connection']);
        $car = $this->car($request, $m);
        $products = $this->shopProducts($m, fn ($qb) => $this->fits($qb, $car)->when($q !== '', fn ($w) => $w->where('p.name', 'like', "%{$q}%"))->limit(60));
        // with a car picked: parts listed for no particular car (oils, batteries …) as well
        $general = $car ? $this->shopProducts($m, fn ($qb) => $qb->whereNotExists(fn ($x) => $x->selectRaw('1')->from('product_fitments as f')->whereColumn('f.product_id', 'p.id'))
            ->when($q !== '', fn ($w) => $w->where('p.name', 'like', "%{$q}%"))->limit(24)) : collect();
        $counts = $this->fits($this->visible($m), $car)->selectRaw('p.category_id, count(*) as n')->groupBy('p.category_id')->pluck('n', 'category_id');
        $categories = $db->table('categories')->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->each(fn ($c) => $c->count = (int) ($counts[$c->id] ?? 0));

        return view('markets.shop.home', compact('m', 'link', 'products', 'general', 'categories', 'q', 'car') + ['shops' => $this->shops($m), 'cars' => $this->cars($m)]);
    }

    public function category(Request $request, string $link, string $slug)
    {
        $m = $this->market($link, 'shop');
        abort_unless($this->ready($m), 404);
        $db = DB::connection($m['connection']);
        $category = $db->table('categories')->where('slug', $slug)->where('is_active', true)->first() ?? abort(404);
        $ids = $db->table('categories')->where('parent_id', $category->id)->pluck('id')->push($category->id)->all();
        $car = $this->car($request, $m);
        $products = $this->shopProducts($m, fn ($qb) => $this->fits($qb, $car)->whereIn('p.category_id', $ids)->limit(120));
        $general = $car ? $this->shopProducts($m, fn ($qb) => $qb->whereIn('p.category_id', $ids)
            ->whereNotExists(fn ($x) => $x->selectRaw('1')->from('product_fitments as f')->whereColumn('f.product_id', 'p.id'))->limit(24)) : collect();
        $categories = $db->table('categories')->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('markets.shop.category', compact('m', 'link', 'category', 'products', 'general', 'categories', 'car') + ['cars' => $this->cars($m)]);
    }

    /* ================================================================== */
    /*  One shop (business)                                                */
    /* ================================================================== */

    public function shop(string $link, string $account)
    {
        $m = $this->market($link);
        abort_unless($this->ready($m), 404);
        $db = DB::connection($m['connection']);
        $business = $db->table('business')->where('account', $account)->first() ?? abort(404);
        $contact = $this->contact($business);
        $open = ($business->shop_status ?? 'closed') === 'open';

        if ($m['kind'] === 'fleet') {
            $units = $open ? $this->fleetUnits($m, $account) : collect();
            return view('markets.fleet.shop', compact('m', 'link', 'business', 'contact', 'open', 'units'));
        }

        $products = $open ? $this->shopProducts($m, fn ($qb) => $qb, $account) : collect();
        $menu = $m['menu'] && Schema::connection($m['connection'])->hasTable('menu_pages')
            ? $db->table('menu_pages')->where('business_account', $account)->orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => $this->url($p->path))->filter()->values()
            : collect();
        $grouped = $products->groupBy(fn ($p) => $p->category ?: 'Other');

        return view('markets.shop.shop', compact('m', 'link', 'business', 'contact', 'open', 'products', 'grouped', 'menu'));
    }

    /* ================================================================== */
    /*  One product (shop markets): /{link}/p/{token}                      */
    /* ================================================================== */

    public function product(Request $request, string $link, string $token)
    {
        $m = $this->market($link, 'shop');
        abort_unless($this->ready($m), 404);
        $db = DB::connection($m['connection']);
        $p = $db->table('products')->where('share_token', $token)->first() ?? abort(404);
        $business = $db->table('business')->where('account', $p->business_account)->first() ?? abort(404);
        $live = $p->status === 'active' && ($business->shop_status ?? 'closed') === 'open';

        $this->describe($m, collect([$p]));
        $options = $db->table('product_options')->where('product_id', $p->id)->orderBy('sort_order')->orderBy('id')->get();
        $tiers = $m['tiers'] ? $db->table('product_price_tiers')->whereIn('product_option_id', $options->pluck('id'))->orderBy('min_qty')->get()->groupBy('product_option_id') : collect();
        $addons = $m['addons'] ? $db->table('product_addons')->where('product_id', $p->id)->where('is_available', true)->orderBy('sort_order')->get() : collect();
        $photos = $db->table('product_images')->where('product_id', $p->id)->orderByDesc('is_cover')->orderBy('sort_order')->pluck('path')->map(fn ($x) => $this->url($x))->filter()->values();
        if ($photos->isEmpty() && $p->photo) $photos = collect([$p->photo]);

        $fields = $db->table('spec_fields')->where('is_active', true)->orderBy('sort_order')->get()->keyBy('id');
        $specs = $db->table('product_specs')->where('product_id', $p->id)->get()
            ->filter(fn ($s) => isset($fields[$s->spec_field_id]))
            ->map(fn ($s) => (object) ['group' => $fields[$s->spec_field_id]->group_name ?: 'Details', 'name' => $fields[$s->spec_field_id]->name,
                'value' => $s->value . ($fields[$s->spec_field_id]->unit && $fields[$s->spec_field_id]->value_type === 'number' ? ' ' . $fields[$s->spec_field_id]->unit : ''),
                'sort' => $fields[$s->spec_field_id]->sort_order])
            ->sortBy('sort')->groupBy('group');
        $more = $live ? $this->shopProducts($m, fn ($qb) => $qb->where('p.id', '!=', $p->id)->limit(8), $p->business_account) : collect();

        // Auto Parts: the cars it fits, and whether it fits the car the customer picked
        $fits = !empty($m['fitments']) ? $db->table('product_fitments')->where('product_id', $p->id)->orderBy('make')->orderBy('model')->orderBy('year_from')->get() : collect();
        $car = !empty($m['fitments']) ? $this->car($request, $m) : null;
        $fitsCar = $car && $fits->contains(fn ($f) => $f->make === $car['make'] && $f->model === $car['model']
            && (!$car['year'] || ((!$f->year_from || $f->year_from <= $car['year']) && (!$f->year_to || $f->year_to >= $car['year']))));

        return view('markets.shop.product', [
            'fits' => $fits, 'car' => $car, 'fitsCar' => $fitsCar,
            'm' => $m, 'link' => $link, 'p' => $p, 'business' => $business, 'contact' => $this->contact($business, $p->name),
            'live' => $live, 'options' => $options, 'tiers' => $tiers, 'addons' => $addons, 'photos' => $photos, 'specs' => $specs, 'more' => $more,
            'tags' => (array) json_decode($p->diet_tags ?? '[]', true),
        ]);
    }

    /* ================================================================== */
    /*  One unit (fleet markets): /{link}/u/{token}                        */
    /* ================================================================== */

    public function unit(string $link, string $token)
    {
        $m = $this->market($link, 'fleet');
        abort_unless($this->ready($m), 404);
        $db = DB::connection($m['connection']);
        $u = $db->table('fleet_units')->where('share_token', $token)->first() ?? abort(404);
        $business = $db->table('business')->where('account', $u->business_account)->first() ?? abort(404);
        $live = $u->status !== 'hidden' && ($business->shop_status ?? 'closed') === 'open';
        $this->describeFleet($m, collect([$u]));

        $cat = DB::connection($m['catalog_db']);
        $photos = $db->table('fleet_unit_images')->where('fleet_unit_id', $u->id)->orderByDesc('is_cover')->orderBy('sort_order')->pluck('path');
        if ($photos->isEmpty()) {
            $photos = $cat->table('catalog_images')->where('vehicle_model_id', $u->vehicle_model_id)->orderBy('sort_order')->pluck('path');
        }
        $photos = $photos->map(fn ($x) => $this->url($x))->filter()->values();

        $rates = $db->table('fleet_unit_rates as r')->join('charge_options as c', 'c.id', '=', 'r.charge_option_id')
            ->where('r.fleet_unit_id', $u->id)->orderBy('c.sort_order')->select('r.amount', 'r.min_qty', 'c.name', 'c.unit', 'c.kind')->get()->groupBy('kind');

        // factory spec of the variant + this unit's own extras
        $features = $cat->table('features as f')->leftJoin('feature_groups as g', 'g.id', '=', 'f.feature_group_id')
            ->where('f.status', 'active')->select('f.id', 'f.name', 'f.unit', 'f.value_type', 'g.name as grp', 'g.sort_order as gs', 'f.sort_order as fs')->get()->keyBy('id');
        $values = $u->model_variant_id ? $cat->table('variant_features')->where('model_variant_id', $u->model_variant_id)->pluck('value', 'feature_id')->all() : [];
        foreach ($db->table('fleet_unit_features')->where('fleet_unit_id', $u->id)->pluck('value', 'feature_id') as $fid => $v) $values[$fid] = $v;
        $specs = collect($values)->filter(fn ($v, $fid) => isset($features[$fid]))
            ->map(fn ($v, $fid) => (object) ['group' => $features[$fid]->grp ?: 'Details', 'name' => $features[$fid]->name, 'gs' => $features[$fid]->gs, 'fs' => $features[$fid]->fs,
                'value' => $v . ($features[$fid]->unit && $features[$fid]->value_type === 'number' ? ' ' . $features[$fid]->unit : '')])
            ->sortBy(['gs', 'fs'])->groupBy('group');
        $more = $live ? $this->fleetUnits($m, $u->business_account)->where('id', '!=', $u->id)->take(6)->values() : collect();

        return view('markets.fleet.unit', [
            'm' => $m, 'link' => $link, 'u' => $u, 'business' => $business, 'contact' => $this->contact($business, $u->title),
            'live' => $live, 'photos' => $photos, 'rates' => $rates, 'specs' => $specs, 'more' => $more,
        ]);
    }

    /* ================================================================== */
    /*  Helpers                                                            */
    /* ================================================================== */

    private function market(string $link, ?string $kind = null): array
    {
        $m = config("newmarkets.markets.$link") ?? abort(404);
        abort_if($kind && $m['kind'] !== $kind, 404);
        return $m + ['link' => $link];
    }

    private function ready(array $m): bool
    {
        return (bool) rescue(fn () => Schema::connection($m['connection'])->hasTable($m['kind'] === 'fleet' ? 'fleet_units' : 'products'), false, false);
    }

    private function url(?string $path): ?string
    {
        return $path ? rtrim((string) config('app.media_url'), '/') . '/' . ltrim($path, '/') : null;
    }

    /** open shops of the market with how many items they show */
    private function shops(array $m): Collection
    {
        $db = DB::connection($m['connection']);
        $table = $m['kind'] === 'fleet' ? 'fleet_units' : 'products';
        $rows = $db->table('business as b')->where('b.shop_status', 'open')
            ->join($table . ' as x', 'x.business_account', '=', 'b.account')
            ->when($m['kind'] === 'fleet', fn ($q) => $q->where('x.status', '!=', 'hidden'), fn ($q) => $q->where('x.status', 'active'))
            ->groupBy('b.id', 'b.account', 'b.name', 'b.logo')
            ->select('b.id', 'b.account', 'b.name', 'b.logo')->selectRaw('count(*) as items')
            ->orderByDesc('items')->limit(12)->get();
        return $rows->each(fn ($b) => $b->logo_url = $this->url($b->logo));
    }

    /* ---------------- shop by car (markets with fitments) ---------------- */

    /**
     * The car the customer picked: ?car=Toyota|Axio&year=2016 (kept in the session for this
     * market while they browse; ?car= with nothing clears it). Null when none or no fitments.
     */
    private function car(Request $request, array $m): ?array
    {
        if (empty($m['fitments'])) return null;
        $key = 'markets.car.' . $m['link'];
        if ($request->has('car')) {
            $raw = trim((string) $request->query('car', ''));
            $year = (int) $request->query('year', 0);
            if ($raw === '' || !str_contains($raw, '|')) {
                $request->session()->forget($key);
                return null;
            }
            [$make, $model] = array_map('trim', explode('|', $raw, 2));
            $request->session()->put($key, ['make' => Str::limit($make, 60, ''), 'model' => Str::limit($model, 80, ''),
                'year' => $year >= 1950 && $year <= (int) date('Y') + 1 ? $year : null]);
        }
        $car = $request->session()->get($key);
        if (!$car || empty($car['make']) || empty($car['model'])) return null;
        $car['label'] = $car['make'] . ' ' . $car['model'] . ($car['year'] ? ' ' . $car['year'] : '');
        $car['value'] = $car['make'] . '|' . $car['model'];

        return $car;
    }

    /** only the parts listed for the car (and its year) */
    private function fits($qb, ?array $car)
    {
        if (!$car) return $qb;

        return $qb->whereExists(fn ($x) => $x->selectRaw('1')->from('product_fitments as f')->whereColumn('f.product_id', 'p.id')
            ->where('f.make', $car['make'])->where('f.model', $car['model'])
            ->when($car['year'], fn ($w) => $w->where(fn ($y) => $y->whereNull('f.year_from')->orWhere('f.year_from', '<=', $car['year']))
                ->where(fn ($y) => $y->whereNull('f.year_to')->orWhere('f.year_to', '>=', $car['year']))));
    }

    /** make => [models] that open shops list parts for (the "Shop by car" picker) */
    private function cars(array $m): Collection
    {
        if (empty($m['fitments'])) return collect();

        return rescue(fn () => $this->visible($m)->join('product_fitments as f', 'f.product_id', '=', 'p.id')
            ->select('f.make', 'f.model')->distinct()->orderBy('f.make')->orderBy('f.model')->get()
            ->groupBy('make')->map(fn ($g) => $g->pluck('model')->values()), collect(), false);
    }

    /** active products of open shops (optionally one shop) */
    private function visible(array $m, ?string $account = null)
    {
        return DB::connection($m['connection'])->table('products as p')
            ->join('business as b', 'b.account', '=', 'p.business_account')
            ->where('p.status', 'active')->where('b.shop_status', 'open')
            ->when($account, fn ($q) => $q->where('p.business_account', $account));
    }

    private function shopProducts(array $m, callable $scope, ?string $account = null): Collection
    {
        $rows = $scope($this->visible($m, $account)->select('p.*', 'b.name as shop', 'b.account as shop_account')
            ->orderByDesc('p.is_featured')->orderByDesc('p.updated_at'))->get();
        return $this->describe($m, $rows);
    }

    /** category, brand, photo (own cover, else catalogue), price label, sold out, card specs */
    private function describe(array $m, Collection $products): Collection
    {
        if ($products->isEmpty()) return $products;
        $db = DB::connection($m['connection']);
        $ids = $products->pluck('id');
        $cats = $db->table('categories')->pluck('name', 'id');
        $brands = $db->table('brands')->pluck('name', 'id');
        $opts = $db->table('product_options')->whereIn('product_id', $ids)->get()->groupBy('product_id');
        $imgs = $db->table('product_images')->whereIn('product_id', $ids)->orderByDesc('is_cover')->orderBy('sort_order')->get()->groupBy('product_id');
        $items = $m['catalog'] ? $db->table('catalog_items')->whereIn('id', $products->pluck('catalog_item_id')->filter())->pluck('images', 'id') : collect();
        $card = $db->table('spec_fields')->where('show_on_card', true)->where('is_active', true)->get()->keyBy('id');
        $specs = $card->isNotEmpty() ? $db->table('product_specs')->whereIn('product_id', $ids)->whereIn('spec_field_id', $card->keys())->get()->groupBy('product_id') : collect();
        $conds = (array) config('newmarkets.conditions');

        return $products->each(function ($p) use ($cats, $brands, $opts, $imgs, $items, $card, $specs, $conds) {
            $p->category = $cats[$p->category_id] ?? null;
            $p->brand = $brands[$p->brand_id] ?? null;
            $o = $opts[$p->id] ?? collect();
            $live = $o->where('is_available', true)->filter(fn ($x) => !property_exists($x, 'stock') || $x->stock === null || $x->stock > 0);
            $p->sold_out = $live->isEmpty();
            $min = ($live->isNotEmpty() ? $live : $o)->min('price');
            $p->price = $min;
            $p->price_label = $min !== null ? (($o->unique('price')->count() > 1 ? 'From ' : '') . 'Ksh ' . number_format((float) $min) . ($p->sold_by && !in_array($p->sold_by, ['piece', 'plate'], true) ? ' / ' . $p->sold_by : '')) : null;
            $was = $o->where('price', $min)->max('compare_price');
            $p->was_label = $was && $was > $min ? 'Ksh ' . number_format((float) $was) : null;
            $own = $imgs[$p->id] ?? collect();
            $catalogPhoto = $p->catalog_item_id && isset($items[$p->catalog_item_id]) ? (((array) json_decode($items[$p->catalog_item_id] ?? '[]', true))[0] ?? null) : null;
            $p->photo = $this->url($own->first()->path ?? $catalogPhoto);
            $p->condition_label = isset($p->condition) && $p->condition !== 'new' ? ($conds[$p->condition] ?? null) : null;
            $p->on_card = ($specs[$p->id] ?? collect())->map(fn ($s) => $s->value . ($card[$s->spec_field_id]->unit && $card[$s->spec_field_id]->value_type === 'number' ? ' ' . $card[$s->spec_field_id]->unit : ''))->values()->all();
        });
    }

    /** units that customers see (not hidden) of open shops */
    private function fleetUnits(array $m, ?string $account = null): Collection
    {
        $rows = DB::connection($m['connection'])->table('fleet_units as u')
            ->join('business as b', 'b.account', '=', 'u.business_account')
            ->where('u.status', '!=', 'hidden')->where('b.shop_status', 'open')
            ->when($account, fn ($q) => $q->where('u.business_account', $account))
            ->select('u.*', 'b.name as shop', 'b.account as shop_account')
            ->orderByRaw("u.status = 'available' desc")->orderByDesc('u.updated_at')->limit(120)->get();
        return $this->describeFleet($m, $rows);
    }

    private function describeFleet(array $m, Collection $units): Collection
    {
        if ($units->isEmpty()) return $units;
        $db = DB::connection($m['connection']);
        $cat = DB::connection($m['catalog_db']);
        $models = $cat->table('vehicle_models as v')->join('makes as k', 'k.id', '=', 'v.make_id')->whereIn('v.id', $units->pluck('vehicle_model_id'))->get(['v.id', 'v.name', 'k.name as make'])->keyBy('id');
        $variants = $cat->table('model_variants')->whereIn('id', $units->pluck('model_variant_id')->filter())->pluck('name', 'id');
        $types = $cat->table('vehicle_types')->pluck('name', 'id');
        $own = $db->table('fleet_unit_images')->whereIn('fleet_unit_id', $units->pluck('id'))->orderByDesc('is_cover')->orderBy('sort_order')->get()->groupBy('fleet_unit_id');
        $pics = $cat->table('catalog_images')->whereIn('vehicle_model_id', $units->pluck('vehicle_model_id'))->orderBy('sort_order')->get()->groupBy('vehicle_model_id');
        $rates = $db->table('fleet_unit_rates as r')->join('charge_options as c', 'c.id', '=', 'r.charge_option_id')
            ->whereIn('r.fleet_unit_id', $units->pluck('id'))->where('c.kind', 'rate')->orderBy('c.sort_order')->get(['r.fleet_unit_id', 'r.amount', 'c.unit'])->groupBy('fleet_unit_id');
        $per = ['hour' => 'hour', 'day' => 'day', 'week' => 'week', 'month' => 'month', 'km' => 'km', 'trip' => 'trip', 'once' => 'hire'];

        return $units->each(function ($u) use ($models, $variants, $types, $own, $pics, $rates, $per) {
            $mo = $models[$u->vehicle_model_id] ?? null;
            $u->title = $mo ? $mo->make . ' ' . $mo->name : 'Unit';
            $u->variant = $variants[$u->model_variant_id] ?? null;
            $u->type = $types[$u->vehicle_type_id] ?? 'Other';
            $path = ($own[$u->id] ?? collect())->first()->path ?? (($pics[$u->vehicle_model_id] ?? collect())->first()->path ?? null);
            $u->photo = $this->url($path);
            $r = ($rates[$u->id] ?? collect())->first();
            $u->price_label = $r ? 'Ksh ' . number_format((float) $r->amount) . ' / ' . ($per[$r->unit] ?? $r->unit) : null;
            $u->busy = in_array($u->status, ['on_hire', 'maintenance'], true);
        });
    }

    /** tel: and WhatsApp links for a shop */
    private function contact(object $business, ?string $about = null): object
    {
        $digits = preg_replace('/\D+/', '', (string) ($business->phone ?? ''));
        if (Str::startsWith($digits, '0')) $digits = '254' . substr($digits, 1);
        $text = 'Hello ' . $business->name . ($about ? ', I saw "' . $about . '" on Smart Market.' : ', I found you on Smart Market.');

        return (object) [
            'phone' => $business->phone ?? null,
            'tel' => $digits ? 'tel:+' . $digits : null,
            'whatsapp' => $digits ? 'https://wa.me/' . $digits . '?text=' . rawurlencode($text) : null,
        ];
    }
}
