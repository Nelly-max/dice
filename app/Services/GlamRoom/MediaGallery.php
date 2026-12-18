<?php

namespace App\Services\GlamRoom;

use Illuminate\Support\Facades\Cache;

/**
 * Lists the images the marketing team drops into
 * {MEDIA_ROOT}/img/glamRoom/<folder> (hero sliders, leaflets, banners).
 * The folder is read from disk at most once per cache period instead of on
 * every page view. Falls back to the built-in images in public/img/glamRoom/<folder>.
 */
class MediaGallery
{
    /**
     * @return array<int, array{url: string, alt: string, link: ?array, href: ?string}>
     */
    public function images(string $folder): array
    {
        return Cache::remember(
            // the folder's modified time is part of the key, so pictures added from the hub show at once
            "glamroom.gallery.{$folder}." . (int) @filemtime(rtrim(config('app.media_root'), '/\\') . "/img/glamRoom/{$folder}"),
            now()->addSeconds(config('glamroom.gallery_cache_seconds')),
            function () use ($folder) {
                $dir = rtrim(config('app.media_root'), '/\\') . "/img/glamRoom/{$folder}";
                $base = rtrim(config('app.media_url'), '/') . "/img/glamRoom/{$folder}/";

                $files = glob($dir . '/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [];

                // Nothing uploaded yet: use the built-in images shipped in public/img/glamRoom/<folder>
                // (hero slides, leaflets, banners), so the page slides like Home Market's.
                if (!$files) {
                    $files = glob(public_path("img/glamRoom/{$folder}") . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
                    $base = asset("img/glamRoom/{$folder}") . '/';
                }

                natsort($files);

                // what each picture opens when tapped (set in the hub: Home → Banners)
                $links = \App\Support\BannerLinks::read($dir);

                return array_values(array_map(fn ($file) => [
                    'url' => $base . rawurlencode(basename($file)),
                    'alt' => pathinfo($file, PATHINFO_FILENAME),
                    'link' => $links[basename($file)] ?? null,
                    'href' => \App\Support\BannerLinks::href($links[basename($file)] ?? null),
                ], $files));
            }
        );
    }

    public function categoryIcon(string $file): string
    {
        return rtrim(config('app.media_url'), '/') . '/img/glamRoom/Category_icons/' . $file;
    }
}
