{{--
    One division as a panel: its name and its sections as tiles, like the app's SectionPanel.
    Used by home.blade.php and products.blade.php (pass 'attrs' for extra attributes, e.g. data-cat).
    Colours and logos: App\Support\SectionLook.
--}}
<section class="ah-panel" id="division-{{ $division->id }}" {!! $attrs ?? '' !!}>
    <header class="ah-panel-head">
        <h2>{{ $division->name }}</h2>
        @if (!empty($count) || $division->subDivisions->count() > 4)
            <small>{{ $division->subDivisions->count() }}</small>
        @endif
    </header>

    <div class="ah-tiles">
        @foreach ($division->subDivisions as $sub)
            @php [$tint, $accent] = \App\Support\SectionLook::tint($sub); $logo = \App\Support\SectionLook::logo($sub); @endphp
            <a href="{{ route('subdivision.route', $sub->weblink) }}" class="ah-tile">
                <span class="ah-mark" style="--tint: {{ $tint }}; --mark: {{ $accent }}">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="" loading="lazy">
                    @else
                        <b>{{ \App\Support\SectionLook::initial($sub) }}</b>
                    @endif
                </span>
                <span class="ah-tile-name">{{ $sub->name }}</span>
            </a>
        @endforeach
    </div>
</section>
