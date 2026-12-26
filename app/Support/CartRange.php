<?php

namespace App\Support;

use App\Models\Customer\Cart;
use Illuminate\Support\Collection;

/**
 * How far a cart's shop may be from the buyer, per subdivision (stock type).
 *
 * Used when an item is added (CartController::addToCart) and again at checkout
 * (CheckoutController::calculateDistance): the buyer may have moved their delivery
 * location since the shop was chosen. Shops deliver up to max_radius_m (5 km).
 */
class CartRange
{
    /** subdivision name for a stock type (config/stockables.php keys) */
    public const LABELS = [
        'retail_inventory' => 'Home Market',
        'liquor_inventory' => 'Liquor Hub',
        'glam_inventory' => 'Glam Room',
        'farm_inventory' => 'Farm Market',
        'cooking_gas_stock' => 'Cooking Gas',
        'water_refill' => 'Water',
        'water_bottled' => 'Water',
        'water_truck' => 'Water',
    ];

    public static function label(string $typeKey): string
    {
        return self::LABELS[$typeKey] ?? 'these';
    }

    /** the service that knows this subdivision's shops (shopInRange), or null when there is no radius */
    public static function checker(string $typeKey): ?object
    {
        return match ($typeKey) {
            'retail_inventory' => app(\App\Services\HomeMarket\ShopDiscovery::class),
            'liquor_inventory' => app(\App\Services\LiquorHub\ShopDiscovery::class),
            'glam_inventory' => app(\App\Services\GlamRoom\ShopDiscovery::class),
            'farm_inventory' => app(\App\Services\FarmMarket\ShopDiscovery::class),
            'water_refill', 'water_bottled', 'water_truck' => app(\App\Services\Water\WaterCatalog::class),
            default => null,
        };
    }

    /** the maximum delivery distance for this subdivision, in metres */
    public static function radius(string $typeKey): int
    {
        $fallback = (int) config('homemarket.max_radius_m', 5000);

        return (int) match ($typeKey) {
            'liquor_inventory' => config('liquorhub.max_radius_m', $fallback),
            'glam_inventory' => config('glamroom.max_radius_m', $fallback),
            'farm_inventory' => config('farmmarket.max_radius_m', $fallback),
            'water_refill', 'water_bottled', 'water_truck' => config('water.max_radius_m', $fallback),
            default => $fallback,
        };
    }

    public static function inRange(string $typeKey, string $businessAccount, float $latitude, float $longitude): bool
    {
        $checker = self::checker($typeKey);

        return !$checker || $checker->shopInRange($businessAccount, $latitude, $longitude);
    }

    /**
     * Cart lines whose shop is now too far from the delivery location, one entry per shop:
     * [subdivision, shop, business_account, radius_km, cart_ids].
     *
     * @param  Collection<int, Cart>  $lines
     */
    public static function outOfRange(Collection $lines, array $location): array
    {
        return $lines
            ->filter(fn ($line) => $line->business_account && self::checker((string) $line->stockable_type))
            ->groupBy(fn ($line) => self::label((string) $line->stockable_type) . '|' . $line->business_account)
            ->reject(fn ($group) => self::inRange(
                (string) $group->first()->stockable_type,
                (string) $group->first()->business_account,
                (float) $location['latitude'],
                (float) $location['longitude'],
            ))
            ->map(function ($group) {
                $type = (string) $group->first()->stockable_type;
                $account = (string) $group->first()->business_account;
                $checker = self::checker($type);

                return [
                    'subdivision' => self::label($type),
                    'shop' => method_exists($checker, 'shopName') ? $checker->shopName($account) : null,
                    'business_account' => $account,
                    'radius_km' => round(self::radius($type) / 1000, 1),
                    'cart_ids' => $group->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /** "Your delivery location is more than 5 km from Naivas (Home Market). …" */
    public static function message(array $far): string
    {
        $first = $far[0];
        $shop = $first['shop'] ?: 'the shop';

        if (count($far) > 1) {
            return 'Your delivery location is too far from ' . count($far) . ' shops in your cart (they deliver up to '
                . $first['radius_km'] . ' km). Change your delivery location, or empty those items and shop from shops near you.';
        }

        return 'Your delivery location is more than ' . $first['radius_km'] . ' km from ' . $shop
            . ' (' . $first['subdivision'] . '). Change your delivery location, or empty your '
            . $first['subdivision'] . ' items and shop from shops near you.';
    }
}
