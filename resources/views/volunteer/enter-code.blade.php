@extends('layouts.plain')
@section('title', 'Enter your code')

@section('content')
    <div class="card">
        <h1>Check your email</h1>
        <p>If <strong>{{ $email }}</strong> is on a volunteer record, we've sent it a {{ $digits }}-digit code. It expires in {{ $minutes }} minutes.</p>

        <form method="POST" action="{{ route('volunteer.code.verify') }}" class="code-form">
            @csrf
            <label for="code">Code</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
                   pattern="[0-9 ]*" maxlength="20" required autofocus class="code-input">
            @error('code')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror
            <div class="actions">
                <button type="submit" class="btn btn-primary btn-lg">Sign in</button>
            </div>
        </form>

        <form method="POST" action="{{ route('volunteer.code.send') }}">
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">
            <p class="meta">
                No email? Check your spam folder, or
                <button type="submit" class="link-button">send a new code</button>.
                <a href="{{ route('volunteer.sign-in') }}">Use a different email</a>.
            </p>
        </form>
    </div>
@endsection
