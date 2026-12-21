<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CivilianRegistrationController extends Controller
{
    public function store(Request $request)
    {
        // Convert email to lowercase
        if (is_string($request->email)) {
            $request->merge([
                'email' => mb_strtolower(trim($request->email))
            ]);
        }

        // Validate registration details
        $data = $request->validate([
            'name' => 'required|string|max:120',

            'email' => 'bail|required|string|email|max:254|unique:users,email',

            'phone' => [
                'nullable',
                'string',
                'max:25',
                'regex:/^\+?(?:[0-9][ -]?){6,14}[0-9]$/'
            ],

            'password' => 'required|string|min:8',

            'password_confirmation' => 'required|string|same:password',

            'role' => 'missing',
            'role_id' => 'missing',
            'active' => 'missing',
        ]);

        // Check password length for bcrypt
        if (strlen($data['password']) > 72 ||
            str_contains($data['password'], "\0")) {

            throw ValidationException::withMessages([
                'password' => 'Use up to 72 bytes without null characters.',
            ]);
        }

        // Find the civilian role
        $role = Role::where('code', 'civilian')->first();

        if (!$role) {
            throw ValidationException::withMessages([
                'registration' => 'Registration is temporarily unavailable.',
            ]);
        }

        // Create the civilian account
        try {
            $user = $role->users()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);

        } catch (UniqueConstraintViolationException $e) {

            throw ValidationException::withMessages([
                'email' => 'This email is already registered.',
            ]);
        }
        \Illuminate\Support\defer(function () use ($user) {
            event(new \Illuminate\Auth\Events\Registered($user));
            });
        // Return success message
        return redirect()->route('register')
            ->with('civilian_registered', true);
    }
}