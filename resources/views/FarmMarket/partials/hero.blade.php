{{-- Full-width auto-sliding hero. JS hooks: .slider .list .item #prev #next .dots li
     Images come from {MEDIA_ROOT}/img/farmMarket/Sliders, or the built-in slides in
     public/img/farmMarket/Sliders until that folder has images (FarmMarket\MediaGallery). --}}
@if (count($slides))
    <div class="slider" role="region" aria-roledescription="carousel" aria-label="Offers">
        <div class="list">
            @foreach ($slides as $slide)
                <div class="item">
                    {{-- tapping a slide opens what the hub linked it to (a category, a sub-category or a page) --}}
                    @if (!empty($slide['href']))<a href="{{ $slide['href'] }}" class="bn-link" style="display: contents" aria-label="{{ $slide['link']['name'] ?? 'Open offer' }}">@endif
                    <img src="{{ $slide['url'] }}" alt="{{ $slide['alt'] }}" @unless ($loop->first) loading="lazy" @endunless>
                    @if (!empty($slide['href']))</a>@endif
                </div>
            @endforeach
        </div>

        @if (count($slides) > 1)
            <div class="buttons">
                <button type="button" id="prev" aria-label="Previous slide"><i class="fa-solid fa-angle-left"></i></button>
                <button type="button" id="next" aria-label="Next slide"><i class="fa-solid fa-angle-right"></i></button>
            </div>

            <ul class="dots">
                @foreach ($slides as $slide)
                    <li @class(['active' => $loop->first])></li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
