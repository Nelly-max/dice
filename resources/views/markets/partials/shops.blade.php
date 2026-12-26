{{-- Open shops of the market. Params: $shops, $link, $m --}}
@if ($shops->isNotEmpty())
    <section class="mk-section">
        <h2>Shops</h2>
        <div class="mk-shops">
            @foreach ($shops as $s)
                <a href="{{ route('markets.shop', [$link, $s->account]) }}" class="mk-shop">
                    <span class="mk-shop-logo">@if ($s->logo_url)<img src="{{ $s->logo_url }}" alt="" loading="lazy" data-mk-fallback>@endif<i class="fa-solid fa-store" aria-hidden="true"></i></span>
                    <b>{{ $s->name }}</b>
                    <small>{{ $s->items }} {{ \Illuminate\Support\Str::plural($m['item'], $s->items) }}</small>
                </a>
            @endforeach
        </div>
    </section>
@endif
