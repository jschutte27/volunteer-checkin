@inject('branding', 'App\Support\Branding')
@inject('checkInSettings', 'App\Support\CheckInSettings')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $branding->title() }}</title>
    <link rel="stylesheet" href="{{ asset('css/kiosk.css') }}?v=12">
    {{-- Theme colour from Admin → Branding (validated as #rrggbb). --}}
    <style>:root { {{ $branding->cssVariables() }} }</style>
    @livewireStyles
</head>
<body>
    {{ $slot }}

    @livewireScripts
    <script>window.kioskAudio = @json($checkInSettings->kioskAudio());</script>
    <script src="{{ asset('js/kiosk.js') }}?v=2"></script>
</body>
</html>
