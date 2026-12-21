<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class LoginController extends Controller
{
    private function allowed(User $user): bool
    {
        return $user->active && in_array($user->role?->code, [
            'civilian', 'officer', 'responder', 'admin'
        ], true);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:254',
            'password' => 'required|string',
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        $key = 'login:'.hash('sha256', $data['email'].'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return to_route('login')->onlyInput('email')->withErrors([
                'email' => "Please try again in $seconds seconds."
            ]);
        }

        $ok = strlen($data['password']) <= 72
            && !str_contains($data['password'], "\0")
            && Auth::attemptWhen($data, fn ($user) => $this->allowed($user));

        if (!$ok) {
            RateLimiter::hit($key, 60);
            return to_route('login')->onlyInput('email')->withErrors([
                'email' => 'Unable to sign in. Check your email and password.'
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', ['role' => $request->user()->role->code]));
    }

    public function dashboard(Request $request, ?string $role = null)
    {
        $user = $request->user();

        if (!$this->allowed($user)) {
            return $this->logout($request);
        }

        $code = $user->role->code;

        if ($role === null) {
            return to_route('dashboard', ['role' => $code]);
        }

        abort_unless($role === $code, 403);

        if ($request->wantsJson()) {
            abort_unless($code === 'admin' && $user->hasVerifiedEmail(), 403);

            $data = $request->validate([
                'ids' => 'required|array|max:8',
                'ids.*' => 'required|integer|min:1',
            ]);

            $active = User::whereIn('id', $data['ids'])
                ->whereHas('role', fn ($q) => $q->whereIn('code', ['officer', 'responder']))
                ->where('active', true)
                ->whereNotNull('email_verified_at')
                ->pluck('id')->map(fn ($id) => (string) $id);

            return response()->json(['active' => $active])
                ->header('Cache-Control', 'no-store, private');
        }

        if ($code === 'admin' && $user->hasVerifiedEmail()) {
            $staff = User::with('role')
                ->whereHas('role', fn ($q) => $q->whereIn('code', ['officer', 'responder']))
                ->latest('id')->simplePaginate(8);

            return response()->view('admin', compact('user', 'staff'))
                ->header('Cache-Control', 'no-store, private');
        }

        return response()->view('dashboard', ['user' => $user])
            ->header('Cache-Control', 'no-store, private');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
