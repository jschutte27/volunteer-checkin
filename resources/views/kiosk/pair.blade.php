@extends('layouts.plain')
@section('title', 'Pair this kiosk')

@section('content')
    <div class="pair">
        <div class="qr" aria-label="Pairing QR code">{!! $qrSvg !!}</div>
        <div>
            <h1>Set up this kiosk</h1>
            <p class="lead">An administrator needs to approve this device.</p>
            <ol>
                <li>Scan the QR code with your phone.</li>
                <li>Sign in with your Google account.</li>
                <li>Enter this code and give the kiosk a name:</li>
            </ol>
            <p class="code">{{ $pairing->code }}</p>
            <p class="meta">
                No phone handy? Open this link in a browser where you can sign in as an admin:<br>
                <a href="{{ $approveUrl }}" target="_blank" rel="noopener" class="pair-link">{{ $approveUrl }}</a>
            </p>
            <p class="meta">Volunteer wanting to check in on your phone? Go to <a href="{{ route('volunteer') }}" class="pair-link">{{ route('volunteer') }}</a>.</p>
            <p id="pair-status" class="hint">Waiting for approval… This code expires at {{ $pairing->expires_at->timezone(config('app.timezone'))->format('g:i A') }}.</p>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const statusEl = document.getElementById('pair-status');
    async function poll() {
        try {
            const res = await fetch(@js(route('kiosk.pair.status')), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            const data = await res.json();
            if (data.state === 'paired') { window.location = data.redirect; return; }
            if (data.state === 'expired' || data.state === 'missing') { window.location.reload(); return; }
        } catch (e) {
            statusEl.textContent = 'Connection problem, retrying…';
        }
        setTimeout(poll, 3000);
    }
    setTimeout(poll, 3000);
})();
</script>
@endpush
