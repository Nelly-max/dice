<div class="mk-subnav-inner">
    <a href="{{ route('markets.home', $link) }}" @class(['active' => request()->routeIs('markets.home') && !request()->filled('q')])>All</a>
    @foreach ($categories as $c)
        @if (($c->count ?? 1) > 0)
            <a href="{{ route('markets.category', [$link, $c->slug]) }}" @class(['active' => isset($category) && $category->id === $c->id])>@if ($c->icon && !str_starts_with($c->icon, 'fa')){{ $c->icon }} @endif{{ $c->name }}</a>
        @endif
    @endforeach
</div>
