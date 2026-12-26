{{-- With a car picked: parts not listed for any particular car. Params: $general, $m, $link --}}
@if (($general ?? collect())->isNotEmpty())
    <section class="mk-section">
        <h2>Fit most cars <small>oils, batteries and other {{ $m['items'] }} not listed for one car: check with the shop</small></h2>
        <div class="mk-grid">
            @foreach ($general as $p)@include('markets.partials.card', ['p' => $p])@endforeach
        </div>
    </section>
@endif
