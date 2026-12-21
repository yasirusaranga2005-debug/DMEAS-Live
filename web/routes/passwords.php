<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::middleware('guest')->group(function () {

    // Display forgot password page
    Route::view('/forgot-password', 'auth.recovery')
        ->name('password.request');

    // Send password reset email
    Route::post('/forgot-password', function (Request $request) {

        $data = $request->validate([
            'email' => 'required|string|email|max:254',
        ]);

        $email = mb_strtolower(trim($data['email']));

        \Illuminate\Support\defer(fn () =>
            Password::sendResetLink([
                'email' => $email,
                'active' => true,
            ])
        );

        return back()->with(
            'notice',
            'If you have an active account, check your inbox and spam folder.'
        );

    })->middleware('throttle:3,1,forgot')
      ->name('password.email');


    // Display reset password page
    Route::get('/reset-password/{token}', function (string $token) {

        return response()->view('auth.recovery', compact('token'))
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');

    })->name('password.reset');


    // Update the password
    Route::post('/reset-password', function (Request $request) {

        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|string|email|max:254',
            'password' => 'required|string|min:15|confirmed',
        ]);

        if (
            strlen($data['password']) > 72 ||
            str_contains($data['password'], "\0")
        ) {
            return back()->withErrors([
                'password' => 'Use up to 72 bytes and no null characters.'
            ]);
        }

        $data['email'] = mb_strtolower(trim($data['email']));
        $data['active'] = true;

        $status = Password::reset(
            $data,
            function ($user, $password) {

                $user->password = $password;
                if (in_array(
                    $user->role?->code,
                    ['officer', 'responder'],
                    true
            )) {
                    $user->email_verified_at ??= now();
            }

                $user->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PasswordReset) {

            return back()->withErrors([
                'email' => 'Invalid or expired reset link.'
            ]);
        }

        return to_route('login')->with(
            'notice',
            'Password changed. Please sign in.'
        );

    })->middleware('throttle:5,1,reset')
      ->name('password.update');

});