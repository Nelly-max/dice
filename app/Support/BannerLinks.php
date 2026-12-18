<?php

namespace App\Support;

/**
 * What a slider, leaflet or banner picture opens when tapped. The hub (Home → Banners) saves it in
 * the picture's folder as _links.json: {"01_offer.jpg": {"type": "category", "shop": "homemarket",
 * "id": 5, "name": "Flour"}, …}. Types:
 *   category     { shop, id, name }
 *   subcategory  { shop, category_id, id, name }   (name is "Category › Sub-category")
 *   url          { url, name }                      (a page on the site "/…" or "https://…")
 */
class BannerLinks
{
    public const FILE = '_links.json';

    /** [file name => link] of one folder ([] when it has none) */
    public static function read(string $dir): array
    {
        $raw = @file_get_contents(rtrim($dir, '/\\') . '/' . self::FILE);
        $data = $raw ? json_decode($raw, true) : null;
        if (!is_array($data)) return [];

        return array_filter($data, fn ($l) => is_array($l) && self::valid($l));
    }

    public static function valid(array $l): bool
    {
        return match ($l['type'] ?? null) {
            'category' => isset(ShopCatalog::SHOPS[$l['shop'] ?? '']) && (int) ($l['id'] ?? 0) > 0,
            'subcategory' => isset(ShopCatalog::SHOPS[$l['shop'] ?? '']) && (int) ($l['id'] ?? 0) > 0 && (int) ($l['category_id'] ?? 0) > 0,
            'url' => is_string($l['url'] ?? null) && preg_match('~^(/[^\s]*|https://[^\s]+)$~i', $l['url']),
            default => false,
        };
    }

    /** the website address the picture opens, or null */
    public static function href(?array $l): ?string
    {
        if (!$l || !self::valid($l)) return null;
        try {
            return match ($l['type']) {
                'category' => route(ShopCatalog::SHOPS[$l['shop']]['route'] . '.category', (int) $l['id']),
                'subcategory' => route(ShopCatalog::SHOPS[$l['shop']]['route'] . '.category', ['id' => (int) $l['category_id'], 'sub' => (int) $l['id']]),
                'url' => str_starts_with($l['url'], '/') ? url($l['url']) : $l['url'],
            };
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /** the same link for the mobile app, which opens it in its own screens */
    public static function forApp(?array $l): ?array
    {
        if (!$l || !self::valid($l)) return null;
        return match ($l['type']) {
            'category' => ['type' => 'category', 'shop' => $l['shop'], 'category' => (int) $l['id'], 'sub' => null, 'title' => (string) ($l['name'] ?? '')],
            'subcategory' => ['type' => 'category', 'shop' => $l['shop'], 'category' => (int) $l['category_id'], 'sub' => (int) $l['id'], 'title' => (string) ($l['name'] ?? '')],
            'url' => ['type' => 'url', 'url' => $l['url'], 'title' => (string) ($l['name'] ?? $l['url'])],
        };
    }
}
