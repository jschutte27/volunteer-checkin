@extends('layouts.plain')
@section('title', 'Approve kiosk')

@section('content')
    <div class="card">
        @if ($pairing->isPending())
            <h1>Approve a kiosk</h1>
            <p>Only approve this if you are standing at the kiosk that shows the QR code.</p>
            <p class="meta">
                Requested from {{ $pairing->requested_ip ?? 'unknown address' }}<br>
                {{ $pairing->requested_user_agent }}
            </p>

            <form method="POST" action="{{ route('kiosk-pairings.store', $pairing) }}">
                @csrf
                <label for="code">Code shown on the kiosk</label>
                <input id="code" name="code" value="{{ old('code') }}" required autocomplete="off" autocapitalize="characters" maxlength="8">
                @error('code')<p class="error">{{ $message }}</p>@enderror

                <label for="name">Kiosk name</label>
                <input id="name" name="name" value="{{ old('name', 'Front desk') }}" required maxlength="100">
                @error('name')<p class="error">{{ $message }}</p>@enderror

                <div class="actions">
                    <button type="submit" class="btn btn-primary">Approve kiosk</button>
                </div>
            </form>
        @else
            <h1>Request no longer valid</h1>
            <p>This pairing request has expired or was already used. Refresh the kiosk screen to get a new QR code.</p>
        @endif
        <p class="meta">Signed in as {{ auth()->user()->email }}</p>
    </div>
@endsection
