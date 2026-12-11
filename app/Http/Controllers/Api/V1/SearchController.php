<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\CookingGas\GasPagesController;
use App\Http\Controllers\Web\Water\WaterController as WebWater;
use App\Services\DeliveryLocationService;
use App\Support\Api\MobileShape;
use App\Support\Api\MobileShops;
use App\Support\Api\Reuse;
use Illuminate\Http\Request;

/**
 * GET /search?q=milk[&shop=homemarket]
 * One search across every subdivision the buyer can order from (same rules as each shop's own
 * pages), grouped by subdivision, best matches first. A section that fails is left out.
 */
class SearchController extends ApiController
{
    public function __invoke(Request $request, DeliveryLocationService $location)
    {
        $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:60'],
            'shop' => ['nullable', 'string', 'max:20'],
        ]);

        $term = trim((string) $request->query('q'));
        $only = $request->query('shop');
        $escaped = addcslashes($term, '%_\\');
        $sections = [];

        foreach (MobileShops::PRODUCT_SHOPS as $key => $cfg) {
            if ($only && $only !== $key) {
                continue;
            }
            try {
                $shops = app($cfg['discovery']);
                $presenter = app($cfg['presenter']);
                $context = $shops->context($request);
                $rows = $shops->restrict($shops->catalogue(), $context)
                    ->where(function ($q) use ($escaped) {
                        $q->where('p.name', 'like', "%{$escaped}%")
                            ->orWhere('p.brand', 'like', "%{$escaped}%")
                            ->orWhere('b.name', 'like', "%{$escaped}%");
                    })
                    ->orderByRaw('(p.name LIKE ?) DESC', ["{$escaped}%"])
                    ->latest('ri.updated_at')
                    ->limit($only ? 40 : 8)
                    ->get();
                if ($rows->isNotEmpty()) {
                    $sections[] = [
                        'shop' => $key,
                        'name' => MobileShops::name($key),
                        'items' => $rows->map(fn ($r) => MobileShape::product($key, $presenter->present($r)))->values(),
                    ];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (!$only || $only === 'gas') {
            try {
                $loc = $location->get($request);
                $pages = app(GasPagesController::class);
                $needle = mb_strtolower($term);
                $rows = Reuse::call($pages, 'withDistance', Reuse::call($pages, 'stock')->get(), $loc)
                    ->filter(fn ($r) => str_contains(mb_strtolower(($r->cylinder->brand_name ?? '') . ' ' . ($r->quantity->quantity ?? '') . 'kg ' . ($r->business->name ?? '') . ' gas'), $needle)
                        || str_contains(mb_strtolower(($r->cylinder->brand_name ?? '') . ' ' . ($r->quantity->quantity ?? '') . ' kg'), $needle));
                $rows = Reuse::call($pages, 'withImages', Reuse::call($pages, 'sorted', $rows, $loc ? 'near' : 'price')->values())->take($only ? 40 : 8);
                if ($rows->isNotEmpty()) {
                    $gas = app(GasController::class);
                    $sections[] = [
                        'shop' => 'gas',
                        'name' => 'Cooking Gas',
                        'items' => $rows->map(fn ($r) => Reuse::call($gas, 'refill', $r))->values(),
                    ];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (!$only || $only === 'water') {
            try {
                $web = app(WebWater::class);
                $loc = $location->get($request);
                $offers = Reuse::call($web, 'offers', $loc)->filter(fn ($o) => Reuse::call($web, 'matches', $o, $term));
                $offers = Reuse::call($web, 'sorted', $offers, $loc ? 'near' : 'price')->values()->take($only ? 40 : 8);
                if ($offers->isNotEmpty()) {
                    $water = app(WaterController::class);
                    $sections[] = [
                        'shop' => 'water',
                        'name' => 'Water',
                        'items' => $offers->map(fn ($o) => Reuse::call($water, 'offer', $o))->values(),
                    ];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $this->ok($sections, ['q' => $term]);
    }
}
