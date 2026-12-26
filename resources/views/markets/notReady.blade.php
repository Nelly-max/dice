@extends('markets.layouts.app')

@section('content')
<div class="mk-empty">
    <i class="{{ $m['icon'] }}" aria-hidden="true"></i>
    <h1>{{ $m['label'] }} is coming soon</h1>
    <p>Shops are getting ready. Please check back shortly.</p>
    <a href="{{ url('/') }}" class="mk-btn">See other markets</a>
</div>
@endsection
