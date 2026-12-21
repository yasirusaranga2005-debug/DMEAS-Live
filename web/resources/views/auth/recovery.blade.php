@extends('auth.layout')

@section('title', 'Reset password')

@section('content')

    <h1>
        {{ isset($token)
            ? 'Choose a new password'
            : 'Forgot password?' }}
    </h1>

    @if (session('notice'))
        <p role="status">
            {{ session('notice') }}
        </p>
    @endif

    @if ($errors->any())
        <div role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST"
          action="{{ route(isset($token)
              ? 'password.update'
              : 'password.email') }}">

        @csrf

        <label for="email">
            Email address
        </label>

        <input
            id="email"
            type="email"
            name="email"
            autocomplete="email"
            value="{{ request()->string('email') }}"
            required
        >

        @isset($token)

            <input
                type="hidden"
                name="token"
                value="{{ $token }}"
            >

            <label for="new">
                New password (at least 15 characters)
            </label>

            <input
                id="new"
                type="password"
                name="password"
                autocomplete="new-password"
                minlength="15"
                required
            >

            <label for="confirm">
                Confirm password
            </label>

            <input
                id="confirm"
                type="password"
                name="password_confirmation"
                autocomplete="new-password"
                required
            >

        @endisset

        <button type="submit">
            {{ isset($token)
                ? 'Change password'
                : 'Email reset link' }}
        </button>

    </form>

    <p>
        <a href="{{ route('login') }}">
            Back to sign in
        </a>
    </p>

@endsection