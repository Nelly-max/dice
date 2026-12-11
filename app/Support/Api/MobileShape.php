<?php

namespace App\Support\Api;

use Illuminate\Support\Carbon;

/**
 * Turns the website's rows into the small, stable JSON the app reads. Field names here are
 * the app's contract (src/api/types.ts): add fields freely, never rename or remove one.
 */
class MobileShape
{
    /** a presented catalogue() row (App\Services\Shop\ProductPresenter::present) */
    public static function product(string $shop, object $p): array
    {
        $variant = trim(($p->variant_label ?? '') . (!empty($p->packaging_name) ? ' (' . mb_strtolower($p->packaging_name) . ')' : ''));

        return [
            'id' => (int) $p->id,
            'shop' => $shop,
            'type' => MobileShops::PRODUCT_SHOPS[$shop]['cart'],
            'product_id' => (int) ($p->product_id ?? 0),
            'item_id' => (int) ($p->item_id ?? 0),
            'name' => (string) ($p->product_name ?? ''),
            'variant' => $variant !== '' ? $variant : null,
            'brand' => $p->brand ?: null,
            'image' => $p->image_url ?? null,
            'price' => round((float) ($p->final_price ?? $p->retail_price ?? 0), 2),
            'was' => !empty($p->has_discount) ? round((float) $p->retail_price, 2) : null,
            'discount_pct' => !empty($p->has_discount) ? (int) $p->discount_percentage : null,
            'offer_ends' => !empty($p->has_discount) && !empty($p->discount_stop) ? Carbon::parse($p->discount_stop)->toIso8601String() : null,
            'stock' => isset($p->stock_available) ? max(0, (int) $p->stock_available) : null,
            'store' => [
                'account' => (string) ($p->business_account ?? ''),
                'name' => (string) ($p->business_name ?? ''),
            ],
            'distance_km' => isset($p->distance_km) ? (float) $p->distance_km : null,
            'labels' => array_values(array_filter([
                $p->abv_label ?? null,     // Liquor Hub
                $p->per_label ?? null,     // Farm Market
            ])),
        ];
    }

    /** ShopDiscovery::nearbyShops() row */
    public static function store(object $s): array
    {
        return [
            'account' => (string) ($s->account ?? ''),
            'id' => isset($s->id) ? (int) $s->id : null,
            'name' => (string) ($s->name ?? ''),
            'distance_km' => isset($s->distance_km) ? (float) $s->distance_km
                : (isset($s->distance_m) && $s->distance_m !== null ? round($s->distance_m / 1000, 2) : null),
            'eta_min' => isset($s->eta_min) ? (int) $s->eta_min : null,
        ];
    }

    public static function money($value): float
    {
        return round((float) $value, 2);
    }

    public static function date($value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return Carbon::parse($value)->toIso8601String();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
