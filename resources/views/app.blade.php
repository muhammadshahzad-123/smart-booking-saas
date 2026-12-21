<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @production
        <meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
        @endproduction

        <title inertia>{{ config('app.name', 'SmartBooking') }}</title>
        <meta name="description" content="Appointment booking for service businesses: branded booking pages, staff scheduling and real-time availability.">
        <meta name="theme-color" content="#4f46e5">

        <!-- Icons -->
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        <!-- Social sharing -->
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ config('app.name', 'SmartBooking') }}">
        <meta property="og:title" content="{{ config('app.name', 'SmartBooking') }} - Appointment booking for modern service businesses">
        <meta property="og:description" content="Branded booking pages, staff scheduling and real-time availability in one platform.">
        <meta property="og:image" content="{{ asset('images/og-image.png') }}">
        <meta name="twitter:card" content="summary_large_image">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,600&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
