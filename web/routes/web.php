<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LoginController;

Route::get('/', function () {
    return view('welcome');
});
Route::view('/register', 'auth.register')
    ->name('register');

Route::post('/register', [
    \App\Http\Controllers\CivilianRegistrationController::class,
    'store'
])->middleware('throttle:10,1')
  ->name('register.store');

// Guest User Routes

Route::middleware('guest')->group(function () {

    Route::view('/login', 'auth.login')
        ->name('login');

    Route::post('/login', [
        LoginController::class,
        'store'
    ])->name('login.store');

});

// Authenticated User Routes

Route::middleware(['auth', 'auth.session'])->group(function () {

    Route::get('/dashboard/{role?}', [
        LoginController::class,
        'dashboard'
    ])->name('dashboard');

    Route::post('/logout', [
        LoginController::class,
        'logout'
    ])->name('logout');

});
Route::middleware(['auth', 'auth.session'])->group(function () {

    Route::get('/email/verify/{id}/{hash}', function (
        \Illuminate\Foundation\Auth\EmailVerificationRequest $request
    ) {
        abort_unless($request->user()->active, 403);

        $request->fulfill();

        return to_route('dashboard');

    })->middleware('signed')->name('verification.verify');


    Route::post('/email/resend', function () {

        $user = request()->user();

        abort_unless($user->active, 403);

        if (!$user->hasVerifiedEmail()) {

            \Illuminate\Support\defer(function () use ($user) {
                $user->sendEmailVerificationNotification();
            });

        }

        return back()->with(
            'notice',
            'Check your inbox and spam folder.'
        );

    })->middleware('throttle:3,1,resend')
      ->name('verification.send');

});
require __DIR__.'/passwords.php';

Route::middleware([
    'auth',
    'auth.session',
    'throttle:12,1,staff'
])->group(function () {

    Route::post('/admin/staff', [
        \App\Http\Controllers\StaffController::class,
        'store'
    ])->name('staff.store');

    Route::patch('/admin/staff/{id}', [
        \App\Http\Controllers\StaffController::class,
        'update'
    ])->whereNumber('id')->name('staff.update');

});

Route::get('/reports/create', [
    \App\Http\Controllers\IncidentController::class,
    'create'
])
    ->middleware(['auth', 'auth.session'])
    ->name('reports.create');
Route::post('/reports', [
    \App\Http\Controllers\IncidentController::class,
    'store'
])->middleware(['auth', 'auth.session', 'throttle:10,1,reports'])
  ->name('reports.store');

  Route::middleware(['auth', 'auth.session'])
    ->controller(\App\Http\Controllers\MyReportsController::class)
    ->group(function () {

        Route::get('/my-reports', 'index')
            ->name('my-reports.index');

        Route::get('/my-reports/status', 'status')
            ->name('my-reports.status');

        Route::get('/my-reports/{reference}/evidence/{media}', 'evidence')
            ->whereNumber('media')
            ->name('my-reports.evidence');

    });