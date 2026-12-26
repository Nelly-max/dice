<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * How a section (subdivision) tile looks on the home and Products pages: its soft tint and
 * accent (the same colours as the app, smartmarket-app src/lib/theme.js PALETTES), its logo
 * URL and its initial when there is no logo. Used by partials/main/home-panel.blade.php.
 */
class SectionLook
{
    private const TINTS = [
        'homemarket' => ['#ffe3cc', '#e8590c'],
        'liquorhub' => ['#ffe4e9', '#9f1239'],
        'glamroom' => ['#fce7f3', '#db2777'],
        'farmmarket' => ['#ecfccb', '#4d7c0f'],
        'cookinggas' => ['#e6efff', '#1d63d8'],
        'gas' => ['#e6efff', '#1d63d8'],
        'water' => ['#dff4fa', '#0891b2'],
        'homecity' => ['#eef0ff', '#4f46e5'],
        'airbnb' => ['#efe8fd', '#7c3aed'],
    ];

    /** [tint, accent] for a section, Smart Market green when it has no colour of its own */
    public static function tint(object $sub): array
    {
        $key = preg_replace('/[^a-z]/', '', Str::lower($sub->weblink ?: $sub->name));

        return self::TINTS[$key] ?? ['#e8f7ee', '#16a34a'];
    }

    public static function logo(object $sub): ?string
    {
        return empty($sub->logo) ? null : rtrim(config('app.media_url'), '/') . '/' . ltrim($sub->logo, '/');
    }

    public static function initial(object $sub): string
    {
        return Str::upper(Str::substr(trim((string) $sub->name), 0, 1));
    }
}
