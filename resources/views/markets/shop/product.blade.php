@extends('markets.layouts.app')

{{-- One product / dish (MarketFrontController@product, /{link}/p/{token}): photos, options with prices,
     bulk prices, add-ons, specs, the cars a part fits (Auto Parts), the shop and how to order. --}}

@section('title', $p->name)

@section('content')
<div class="mk-detail">
    <section class="mk-gallery" data-mk-gallery>
        <div class="mk-gallery-main">
            @if ($photos->isNotEmpty())
                <img src="{{ $photos->first() }}" alt="{{ $p->name }}" data-mk-main data-mk-fallback>
            @endif
            <i class="{{ $m['icon'] }}" aria-hidden="true"></i>
            @if ($photos->count() > 1)<span class="mk-count" data-mk-count>1 / {{ $photos->count() }}</span>@endif
        </div>
        @if ($photos->count() > 1)
            <div class="mk-thumbs">
                @foreach ($photos as $i => $ph)
                    <button type="button" @class(['is-on' => $i === 0]) data-mk-thumb="{{ $ph }}" aria-label="Photo {{ $i + 1 }}"><img src="{{ $ph }}" alt="" loading="lazy"></button>
                @endforeach
            </div>
        @endif
    </section>

    <section class="mk-info">
        <p class="mk-muted"><a href="{{ route('markets.shop', [$link, $business->account]) }}"><i class="fa-solid fa-store" aria-hidden="true"></i> {{ $business->name }}</a>@if ($p->category) · {{ $p->category }}@endif</p>
        <h1>{{ $p->name }}</h1>
        <p class="mk-price is-big">{{ $p->price_label ?? '' }} @if ($p->was_label)<s>{{ $p->was_label }}</s>@endif</p>
        <div class="mk-tags">
            @if ($p->brand)<span>{{ $p->brand }}</span>@endif
            @if ($p->condition_label)<span>{{ $p->condition_label }}</span>@endif
            @if (!empty($p->prep_minutes))<span><i class="fa-regular fa-clock" aria-hidden="true"></i> {{ $p->prep_minutes }} min</span>@endif
            @foreach ($tags as $t)<span>{{ $t }}</span>@endforeach
            @if ($p->min_order > 1)<span>Min. {{ $p->min_order }} {{ \Illuminate\Support\Str::plural($p->sold_by, $p->min_order) }}</span>@endif
        </div>

        @unless ($live)
            <p class="mk-note">This {{ $m['item'] }} isn't available right now.</p>
        @endunless

        @if (!empty($m['fitments']))
            @if ($car && $fits->isNotEmpty())
                <p @class(['mk-fitcheck', 'is-ok' => $fitsCar])><i class="fa-solid {{ $fitsCar ? 'fa-circle-check' : 'fa-circle-exclamation' }}" aria-hidden="true"></i>
                    {{ $fitsCar ? 'Fits your ' . $car['label'] : 'Not listed for your ' . $car['label'] . '. Check with the shop.' }}</p>
            @elseif ($fits->isEmpty())
                <p class="mk-fitcheck"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Fits many cars. Tell the shop your car to be sure.</p>
            @endif
        @endif

        @if ($options->count())
            <h3>{{ $options->count() > 1 ? 'Choose' : 'Price' }}</h3>
            <div class="mk-options">
                @foreach ($options as $o)
                    @php $out = !$o->is_available || (property_exists($o, 'stock') && $o->stock !== null && $o->stock <= 0); @endphp
                    <div @class(['mk-option', 'is-out' => $out])>
                        <span><b>{{ $o->label }}</b>@if ($out)<small>Sold out</small>@elseif (property_exists($o, 'stock') && $o->stock !== null && $o->stock <= 3)<small>Only {{ $o->stock }} left</small>@endif</span>
                        <span class="mk-option-price">Ksh {{ number_format((float) $o->price) }}@if ($o->compare_price && $o->compare_price > $o->price) <s>Ksh {{ number_format((float) $o->compare_price) }}</s>@endif</span>
                        @if (($tiers[$o->id] ?? collect())->isNotEmpty())
                            <span class="mk-tiers">@foreach ($tiers[$o->id] as $t)<em>{{ $t->min_qty }}+ {{ \Illuminate\Support\Str::plural($p->sold_by) }}: Ksh {{ number_format((float) $t->price) }} each</em>@endforeach</span>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if ($addons->isNotEmpty())
            <h3>Add-ons <small>ask when you order</small></h3>
            <div class="mk-options">
                @foreach ($addons as $a)<div class="mk-option"><span><b>{{ $a->name }}</b></span><span class="mk-option-price">+ Ksh {{ number_format((float) $a->price) }}</span></div>@endforeach
            </div>
        @endif

        @if ($live)
            @include('markets.partials.contact', ['label' => 'Order on WhatsApp'])
        @endif

        @if ($p->description)<p class="mk-desc">{{ $p->description }}</p>@endif

        @if ($fits->isNotEmpty())
            <h3>Fits these cars</h3>
            <table class="mk-specs mk-fits">
                @foreach ($fits as $f)
                    @php $yrs = $f->year_from && $f->year_to ? ($f->year_from == $f->year_to ? $f->year_from : $f->year_from . '–' . $f->year_to) : ($f->year_from ? $f->year_from . '–on' : ($f->year_to ? 'to ' . $f->year_to : 'All years')); @endphp
                    <tr @class(['is-mine' => $car && $car['make'] === $f->make && $car['model'] === $f->model])>
                        <td><a href="{{ route('markets.home', [$link, 'car' => $f->make . '|' . $f->model]) }}">{{ $f->make }} {{ $f->model }}</a></td>
                        <td>{{ $yrs }}@if ($f->engine) · {{ $f->engine }}@endif @if ($f->note)<small>{{ $f->note }}</small>@endif</td>
                    </tr>
                @endforeach
            </table>
        @endif

        @foreach ($specs as $group => $list)
            <h3>{{ $group }}</h3>
            <table class="mk-specs">@foreach ($list as $s)<tr><td>{{ $s->name }}</td><td>{{ $s->value }}</td></tr>@endforeach</table>
        @endforeach
    </section>
</div>

@if ($more->isNotEmpty())
    <section class="mk-section">
        <h2>More from {{ $business->name }}</h2>
        <div class="mk-grid">@foreach ($more as $x)@include('markets.partials.card', ['p' => $x, 'showShop' => false])@endforeach</div>
    </section>
@endif
@endsection
