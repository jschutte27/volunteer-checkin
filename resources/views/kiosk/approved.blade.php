@extends('layouts.plain')
@section('title', 'Kiosk approved')

@section('content')
    <div class="card">
        <h1>Kiosk approved</h1>
        <p><strong>{{ $kiosk->name }}</strong> will switch to the check-in screen within a few seconds.</p>
        <p>You can rename or revoke kiosks under <a href="{{ url('/admin/kiosks') }}">Admin → Kiosks</a>.</p>
    </div>
@endsection
