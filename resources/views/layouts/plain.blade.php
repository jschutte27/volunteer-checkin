<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Volunteer Check-In')</title>
    <link rel="stylesheet" href="{{ asset('css/kiosk.css') }}?v=1">
</head>
<body>
<div class="kiosk">
    <header class="kiosk-header">
        <div class="brand">
            <span class="brand-title">Volunteer Check-In</span>
            <span class="brand-tagline">Love. Serve. Connect.</span>
        </div>
    </header>
    <main class="kiosk-main">
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
