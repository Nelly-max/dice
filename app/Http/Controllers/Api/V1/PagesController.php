<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Api\PageBlocks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The website's Settings page and its information pages, for the app's Settings tab.
 *
 *   GET /settings       what resources/views/setting.blade.php shows: the information pages
 *                       (config/smartmarket.php "pages"), the social links, company and share link
 *   GET /pages/{slug}   one information page (about, help, contact, terms, privacy-policy) as blocks,
 *                       made from the same blade file the website shows at /{slug}
 */
class PagesController extends ApiController
{
    public function settings()
    {
        $pages = (array) config('smartmarket.pages', []);

        return $this->ok([
            'pages' => collect($pages)->map(fn ($p, $slug) => [
                'slug' => $slug,
                'title' => $p['title'],
                'menu' => $p['menu'] ?? $p['title'],
                'icon' => $p['icon'] ?? null,
                'summary' => $p['summary'] ?? null,
            ])->values(),
            'socials' => collect(array_filter((array) config('smartmarket.socials', [])))
                ->map(fn ($url, $key) => ['key' => $key, 'url' => $url])->values(),
            'company' => config('smartmarket.company'),
            'tagline' => config('smartmarket.tagline'),
            'share_url' => route('home'),
            'contact' => config('smartmarket.contact'),
        ]);
    }

    public function show(string $slug)
    {
        $pages = (array) config('smartmarket.pages', []);
        if (!isset($pages[$slug]) || !view()->exists("pages.{$slug}")) {
            return $this->fail('That page does not exist.', 404, 'not_found');
        }
        $meta = $pages[$slug];

        try {
            // keyed on the page's date so an edit with a new "updated" date shows at once
            $blocks = Cache::remember("mobile.page.{$slug}." . ($meta['updated'] ?? ''), 600,
                fn () => PageBlocks::fromHtml(view("pages.{$slug}")->render()));
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('This page could not be opened. Please try again.', 503, 'unavailable');
        }

        return $this->ok([
            'slug' => $slug,
            'title' => $meta['title'],
            'icon' => $meta['icon'] ?? null,
            'summary' => $meta['summary'] ?? null,
            'updated' => isset($meta['updated']) ? Carbon::parse($meta['updated'])->format('j F Y') : null,
            'url' => route('page', $slug),
            'blocks' => $blocks,
        ]);
    }
}
