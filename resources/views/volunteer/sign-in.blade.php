@extends('layouts.plain')
@section('title', 'Volunteer sign-in')

@section('content')
    <div class="card">
        <h1>Check in from your phone</h1>
        <p>Sign in with the Google account that matches the email address on your volunteer record.</p>

        @if (session('volunteer_error'))
            <p class="error" role="alert">{{ session('volunteer_error') }}</p>
        @endif

        <div class="actions">
            <a class="btn btn-primary btn-lg" href="{{ route('auth.google.volunteer') }}">Sign in with Google</a>
        </div>
        <p class="meta">Not working? Ask a staff member to check the email address on your volunteer record, or use the kiosk.</p>
    </div>
@endsection
