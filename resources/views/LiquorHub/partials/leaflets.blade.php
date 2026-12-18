{{-- Sliding leaflets. JS hooks: .carousel-container, .carousel, .card, and the two <i> arrows (#left / #right) --}}
@if (count($images))
    <section class="carousel-container" aria-label="Leaflets">
        <i id="left" class="fa-solid fa-angle-left" role="button" aria-label="Previous"></i>
        <ul class="carousel">
            @foreach ($images as $image)
                <li class="card">
                    <div class="img">
                        @if (!empty($image['href']))<a href="{{ $image['href'] }}" class="bn-link" style="display: contents" aria-label="{{ $image['link']['name'] ?? 'Open offer' }}" draggable="false">@endif
                        <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" draggable="false" loading="lazy">
                        @if (!empty($image['href']))</a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
        <i id="right" class="fa-solid fa-angle-right" role="button" aria-label="Next"></i>
    </section>
@endif
