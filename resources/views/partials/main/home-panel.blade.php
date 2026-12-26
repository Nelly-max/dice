{{-- One division on the home page: its name and its sections as tiles (home.blade.php, like the app's SectionPanel). --}}
<section class="ah-panel" id="division-{{ $division->id }}">
    <header class="ah-panel-head">
        <h2>{{ $division->name }}</h2>
        @if ($division->subDivisions->count() > 4)
            <small>{{ $division->subDivisions->count() }}</small>
        @endif
    </header>

    <div class="ah-tiles">
        @foreach ($division->subDivisions as $sub)
            @php [$tint, $accent] = $tintFor($sub); @endphp
            <a href="{{ route('subdivision.route', $sub->weblink) }}" class="ah-tile">
                <span class="ah-mark" style="--tint: {{ $tint }}; --mark: {{ $accent }}">
                    @if (!empty($sub->logo))
                        <img src="{{ $mediaBase . '/' . ltrim($sub->logo, '/') }}" alt="" loading="lazy">
                    @else
                        <b>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($sub->name, 0, 1)) }}</b>
                    @endif
                </span>
                <span class="ah-tile-name">{{ $sub->name }}</span>
            </a>
        @endforeach
    </div>
</section>
