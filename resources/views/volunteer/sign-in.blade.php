@extends('layouts.plain')
@section('title', 'Volunteer sign-in')

@section('content')
    @php($emailCodes = app(\App\Services\EmailCodeSignIn::class)->available())
    <div class="card">
        <h1>Volunteer sign-in</h1>
        <p>Sign in with the email address on your volunteer record to check in or out.</p>

        @if (session('volunteer_error'))
            <p class="error" role="alert">{{ session('volunteer_error') }}</p>
        @endif

        <div class="actions">
            <a class="btn btn-primary btn-lg" href="{{ route('auth.google.volunteer') }}">Sign in with Google</a>
        </div>

        @if ($emailCodes)
            <p class="divider"><span>or</span></p>
            <form method="POST" action="{{ route('volunteer.code.send') }}" class="code-form">
                @csrf
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}" placeholder="you@example.org">
                @error('email')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror
                <div class="actions">
                    <button type="submit" class="btn btn-primary btn-lg">Sign in with email code</button>
                </div>
                <p class="meta">We'll email you a one-time code to enter on the next screen.</p>
            </form>
        @endif

        <p class="meta">Not working? Ask a staff member to check the email address on your volunteer record, or use the kiosk.</p>
    </div>
@endsection
