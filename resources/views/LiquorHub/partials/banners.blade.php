@if (count($images))
    <section class="static-banners {{ $class }}">
        @foreach ($images as $image)
            <div class="static-banner">
                @if (!empty($image['href']))<a href="{{ $image['href'] }}" class="bn-link" style="display: contents" aria-label="{{ $image['link']['name'] ?? 'Open offer' }}">@endif
                <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" loading="lazy">
                @if (!empty($image['href']))</a>@endif
            </div>
        @endforeach
    </section>
@endif
