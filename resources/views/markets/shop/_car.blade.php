{{-- Shop by car (markets with fitments, e.g. Auto Parts). Params: $m, $link, $car (or null), $cars (make => [models]).
     A GET form: ?car=Make|Model&year=YYYY; the choice stays for the visit (MarketFrontController::car). --}}
@php $yNow = (int) date('Y') + 1; @endphp
@if ($car)
    <section class="mk-car is-set">
        <span class="mk-car-icon"><i class="fa-solid fa-car-side" aria-hidden="true"></i></span>
        <div>
            <small>Showing parts for</small>
            <b>{{ $car['label'] }}</b>
        </div>
        <form method="GET" action="{{ url()->current() }}" class="mk-car-actions">
            <a href="#mkCarPick" class="mk-btn is-soft" data-mk-toggle="mkCarPick"><i class="fa-solid fa-pen" aria-hidden="true"></i> Change car</a>
            <button type="submit" name="car" value="" class="mk-btn is-soft"><i class="fa-solid fa-xmark" aria-hidden="true"></i> All parts</button>
        </form>
    </section>
@endif
<section @class(['mk-car', 'is-pick', 'is-hidden' => (bool) $car]) id="mkCarPick">
    <div class="mk-car-head">
        <span class="mk-car-icon"><i class="fa-solid fa-car-side" aria-hidden="true"></i></span>
        <div><b>Shop by car</b><small>Pick your car and year to see only the {{ $m['items'] }} that fit.</small></div>
    </div>
    @if ($cars->isEmpty())
        <p class="mk-muted">Shops haven't listed which cars their {{ $m['items'] }} fit yet.</p>
    @else
        <form method="GET" action="{{ url()->current() }}" class="mk-car-form">
            <label><span>Car</span>
                <select name="car" required>
                    <option value="">Make and model…</option>
                    @foreach ($cars as $make => $models)
                        <optgroup label="{{ $make }}">
                            @foreach ($models as $model)
                                <option value="{{ $make }}|{{ $model }}" @selected($car && $car['value'] === $make . '|' . $model)>{{ $make }} {{ $model }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label><span>Year</span>
                <select name="year">
                    <option value="">Any year</option>
                    @for ($y = $yNow; $y >= 1990; $y--)<option value="{{ $y }}" @selected($car && $car['year'] === $y)>{{ $y }}</option>@endfor
                </select>
            </label>
            <button type="submit" class="mk-btn"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Find parts</button>
        </form>
    @endif
</section>
