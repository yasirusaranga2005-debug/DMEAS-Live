<?php

use Illuminate\Support\Facades\Route;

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