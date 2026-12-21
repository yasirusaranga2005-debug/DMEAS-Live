@extends('auth.layout')

@section('title', 'Sign in')

@section('content')

    <h1>Sign in</h1>
    @if (session('notice'))
    <p role="status">
        {{ session('notice') }}
    </p>
    @endif

    <p>
        Use your DMEAS email address and password.
    </p>

    <!-- Login Error Messages -->

    @if ($errors->any())

        <div role="alert">

            {{ $errors->first() }}

        </div>

    @endif

    <!-- Login Form -->

    <form method="POST"
          action="{{ route('login.store') }}">

        @csrf

        <!-- Email Address -->

        <label for="email">
            Email address
        </label>

        <input
            type="email"
            id="email"
            name="email"
            maxlength="254"
            value="{{ is_string(old('email')) ? old('email') : '' }}"
            autocomplete="username"
            required
        >

        <!-- Password -->

        <label for="password">
            Password
        </label>

        <input
            type="password"
            id="password"
            name="password"
            autocomplete="current-password"
            required
        >

        <!-- Show Password -->

        <label>

            <input type="checkbox" id="show">

            Show password

        </label>

        <!-- Login Button -->

        <button type="submit">

            Sign in

        </button>

    </form>
    <p>
        <a href="{{ route('password.request') }}">
        Forgot password?
        </a>
    </p>

    <!-- Registration Link -->

    <p>
        New to DMEAS?

        <a href="{{ route('register') }}">
            Create a civilian account
        </a>
    </p>

    <!-- Show and Hide Password -->

    <script>

        document.getElementById('show').onchange =
            function () {

                document.getElementById('password').type =
                    this.checked ? 'text' : 'password';

            };

    </script>

@endsection