<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#15803d">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Smart Market · @yield('title', 'Delivery')</title>

    {{-- the rider's delivery map (Hub/deliveryMap): its own full-screen page, no Hub sidebar --}}
    @vite([
        'resources/css/delivery-nav.css',
        'resources/js/delivery-nav.js',
    ])

    <link rel="icon" href="{{ asset('img/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>
<body class="dn-body">
    @php $skipRiderRequest = true; @endphp {{-- no new delivery requests while on a delivery --}}
    @include('partials.theme-init')

    @yield('content')

    {{-- Google may load before delivery-nav.js; the script picks the map up either way --}}
    <script>window.initDeliveryNav = window.initDeliveryNav || function () {};</script>
    <script
        src="https://maps.googleapis.com/maps/api/js?key={{ config('services.google_maps.api_key') }}&libraries=geometry&v=weekly&callback=initDeliveryNav"
        async defer></script>
</body>
</html>
