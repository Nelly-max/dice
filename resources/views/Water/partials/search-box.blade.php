{{-- Live search panel (same as Home Market's). resources/js/hmsearch.js fills .hm-sp-body from
     WaterController@index (JSON when asked by the panel; the full results page otherwise).
     When the box is empty: recent water searches, then the sizes and brands shops sell now. --}}
@php
    $wtPopular = \Illuminate\Support\Facades\Cache::remember('water.search.popular', 600, function () {
        try {
            $accounts = app(\App\Services\Water\WaterCatalog::class)->context()['shops']->pluck('account')->filter()->all();
            $rows = \App\Models\Water\Inventory::query()->whereIn('business_account', $accounts ?: [''])->with('container')->get();
            \App\Models\Water\Inventory::preloadPictures($rows->pluck('water_container_id'));
            $bottles = $rows->reject(fn ($r) => $r->isTruck());
            $litres = function ($size) {
                $size = mb_strtolower((string) $size);
                $n = (float) str_replace(',', '', $size);
                return str_contains($size, 'ml') ? $n / 1000 : $n;
            };

            return [
                'sizes' => $bottles->map(fn ($r) => $r->sizeLabel())->filter()->countBy()->sortDesc()->keys()
                    ->take(6)->sortBy($litres)->values()->all(),
                'brands' => $rows->map(fn ($r) => $r->picture()['brand'])->filter()->countBy()->sortDesc()->keys()
                    ->take(8)->values()->all(),
            ];
        } catch (\Throwable $e) {
            report($e);
            return ['sizes' => [], 'brands' => []];
        }
    });
@endphp
<form class="hm-sp" role="search" action="{{ route('water.index') }}" method="get" hidden
      data-endpoint="{{ route('water.index') }}">
    <div class="hm-sp-bar">
        <button type="button" class="hm-sp-back" aria-label="Close search"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
        <input type="search" name="q" class="hm-sp-input" placeholder="Size or brand, e.g. 20 L, Pure Fresh" autocomplete="off" enterkeyhint="search" aria-label="Search water">
        <button type="button" class="hm-sp-clear" aria-label="Clear search" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="hm-sp-body" aria-live="polite"></div>

    <template class="hm-sp-popular">
        @foreach ($wtPopular['sizes'] as $size)
            <a href="{{ route('water.index', ['q' => $size]) }}">{{ $size }}</a>
        @endforeach
        @foreach ($wtPopular['brands'] as $brand)
            <a href="{{ route('water.index', ['q' => $brand]) }}">{{ $brand }}</a>
        @endforeach
        @foreach (config('water.options', []) as $opt)
            <a href="{{ route($opt['route']) }}">{{ $opt['short'] }}</a>
        @endforeach
    </template>
</form>
<div class="hm-sp-scrim" hidden></div>
