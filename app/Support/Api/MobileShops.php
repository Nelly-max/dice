<?php

namespace App\Support\Api;

use App\Support\ShopCatalog;

/**
 * The subdivisions the mobile app sells from, and how each maps onto the website's code.
 *
 * Product shops (Home Market, Liquor Hub, Glam Room, Farm Market) share one structure
 * (App\Services\Shop\ShopDiscovery / ProductPresenter); Cooking Gas and Water have their own.
 * 'cart' is the cart stockable type (config/stockables.php) and 'code' the cart's
 * subdivision_code, both exactly as the website sends them.
 */
class MobileShops
{
    public const PRODUCT_SHOPS = [
        'homemarket' => [
            'discovery' => \App\Services\HomeMarket\ShopDiscovery::class,
            'presenter' => \App\Services\HomeMarket\ProductPresenter::class,
            'media' => \App\Services\HomeMarket\MediaGallery::class,
            'cart' => 'retail_inventory',
            'code' => 'home_market',
            'color' => '#ea580c',
            'icon' => 'basket',
            'tagline' => 'Groceries & household',
        ],
        'liquorhub' => [
            'discovery' => \App\Services\LiquorHub\ShopDiscovery::class,
            'presenter' => \App\Services\LiquorHub\ProductPresenter::class,
            'media' => \App\Services\LiquorHub\MediaGallery::class,
            'cart' => 'liquor_inventory',
            'code' => 'liquor_hub',
            'color' => '#7e22ce',
            'icon' => 'wine',
            'tagline' => 'Drinks, 18+ only',
            'adults_only' => true,
        ],
        'glamroom' => [
            'discovery' => \App\Services\GlamRoom\ShopDiscovery::class,
            'presenter' => \App\Services\GlamRoom\ProductPresenter::class,
            'media' => \App\Services\GlamRoom\MediaGallery::class,
            'cart' => 'glam_inventory',
            'code' => 'glam_room',
            'color' => '#db2777',
            'icon' => 'sparkles',
            'tagline' => 'Beauty & self-care',
        ],
        'farmmarket' => [
            'discovery' => \App\Services\FarmMarket\ShopDiscovery::class,
            'presenter' => \App\Services\FarmMarket\ProductPresenter::class,
            'media' => \App\Services\FarmMarket\MediaGallery::class,
            'cart' => 'farm_inventory',
            'code' => 'farm_market',
            'color' => '#16a34a',
            'icon' => 'leaf',
            'tagline' => 'Fresh produce',
        ],
    ];

    /** cart stockable type => cart subdivision_code (as the website's pages send it) */
    public const CART_CODES = [
        'retail_inventory' => 'home_market',
        'liquor_inventory' => 'liquor_hub',
        'glam_inventory' => 'glam_room',
        'farm_inventory' => 'farm_market',
        'cooking_gas_stock' => 'cooking_gas',
        'water_refill' => 'water',
        'water_bottled' => 'water',
        'water_truck' => 'water',
    ];

    public static function isProductShop(string $shop): bool
    {
        return isset(self::PRODUCT_SHOPS[$shop]);
    }

    public static function name(string $shop): string
    {
        return match ($shop) {
            'gas' => 'Cooking Gas',
            'water' => 'Water',
            default => ShopCatalog::SHOPS[$shop]['name'] ?? ucfirst($shop),
        };
    }

    /** the services the app's home screen lists, in order */
    public static function services(): array
    {
        $out = [];
        foreach (self::PRODUCT_SHOPS as $key => $s) {
            $out[] = [
                'key' => $key,
                'name' => self::name($key),
                'tagline' => $s['tagline'],
                'color' => $s['color'],
                'icon' => $s['icon'],
                'kind' => 'products',
                'adults_only' => (bool) ($s['adults_only'] ?? false),
            ];
            if ($key === 'homemarket') {
                $out[] = ['key' => 'gas', 'name' => 'Cooking Gas', 'tagline' => 'Refills delivered', 'color' => '#dc2626', 'icon' => 'flame', 'kind' => 'gas', 'adults_only' => false];
                $out[] = ['key' => 'water', 'name' => 'Water', 'tagline' => 'Refills, bottled & trucks', 'color' => '#0891b2', 'icon' => 'water', 'kind' => 'water', 'adults_only' => false];
            }
        }

        return $out;
    }
}
