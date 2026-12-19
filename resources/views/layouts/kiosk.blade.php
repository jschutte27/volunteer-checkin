<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Volunteer Check-In' }}</title>
    <link rel="stylesheet" href="{{ asset('css/kiosk.css') }}?v=1">
    @livewireStyles
</head>
<body>
    {{ $slot }}

    @livewireScripts
    <script src="{{ asset('js/kiosk.js') }}?v=1"></script>
</body>
</html>
