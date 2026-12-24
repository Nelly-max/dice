<?php

namespace App\Support;

use App\Models\Subdivision;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Subdivision categories (set in the hub: Home > Smart Market > Subdivision categories):
 * the groups the customer website and app show the subdivisions in ("Shopping", "Utilities"…).
 *
 * sections() gives them shaped like the major divisions (->id, ->name, ->subDivisions), so the
 * pages that listed major divisions work unchanged: the active categories first, at the very
 * top, in the order set in the hub (the first category shows first), then every active
 * subdivision that is in no category yet, under its old major division (in the category of the
 * same name when there is one). It gives null while no category is active
 * (or the tables are not there yet); the callers then use the major divisions as before.
 */
class SubdivisionCategories
{
    /** how long the grouping is kept before reading the hub again (seconds) */
    public const CACHE_SECONDS = 120;

    public static function sections(): ?Collection
    {
        try {
            $rows = Cache::remember('subdivision.categories.v1', self::CACHE_SECONDS, function () {
                $db = DB::connection('hub');
                if (!Schema::connection('hub')->hasTable('subdivision_categories')) {
                    return [];
                }
                $categories = $db->table('subdivision_categories')->where('status', 'active')
                    ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
                if ($categories->isEmpty()) {
                    return []; // none active: the major divisions are used
                }
                $items = $db->table('subdivision_category_items')->whereIn('subdivision_category_id', $categories->pluck('id'))
                    ->orderBy('sort_order')->orderBy('id')->get(['subdivision_category_id', 'sub_division_id']);

                return $categories->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'subs' => $items->where('subdivision_category_id', $c->id)->pluck('sub_division_id')->values()->all(),
                ])->all();
            });
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (!$rows) {
            return null;
        }

        // the subdivisions themselves (active only), read fresh so a status change shows at once
        $ids = collect($rows)->flatMap(fn ($r) => $r['subs'])->unique()->values();
        $subs = Subdivision::whereIn('id', $ids)->where('status', 'active')->get()->keyBy('id');

        $sections = collect($rows)
            ->map(function ($r) use ($subs) {
                $list = collect($r['subs'])->map(fn ($id) => $subs->get($id))->filter()->values();

                return (object) ['id' => 'c' . $r['id'], 'name' => $r['name'], 'subDivisions' => $list];
            })
            ->values();

        // subdivisions in no category yet: shown in their old major division, after the categories
        $placed = $subs->keys();
        $old = collect();
        $rest = \App\Models\MajorDivision::with(['subDivisions' => fn ($q) => $q->where('status', 'active')])->get();
        foreach ($rest as $major) {
            $left = $major->subDivisions->reject(fn ($sub) => $placed->contains($sub->id))->values();
            if ($left->isEmpty()) {
                continue;
            }
            // a category with the division's name takes them (no two sections with one name)
            $same = $sections->first(fn ($s) => strcasecmp(trim($s->name), trim((string) $major->name)) === 0);
            if ($same) {
                $same->subDivisions = $same->subDivisions->concat($left)->values();
            } else {
                $old->push((object) ['id' => 'd' . $major->id, 'name' => $major->name, 'subDivisions' => $left]);
            }
        }

        // the new categories first (in the hub's order), then the old divisions
        $sections = $sections->concat($old)->filter(fn ($s) => $s->subDivisions->isNotEmpty())->values();

        return $sections->isEmpty() ? null : $sections;
    }
}
