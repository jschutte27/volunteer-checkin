<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', $branding->title())</title>
    <link rel="stylesheet" href="{{ asset('css/kiosk.css') }}?v=12">
    {{-- Theme colour from Admin → Branding (validated as #rrggbb). --}}
    <style>:root { {{ $branding->cssVariables() }} }</style>
</head>
<body>
<div class="kiosk">
    <header class="kiosk-header">
        @include('partials.brand')
    </header>
    <main class="kiosk-main">
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
