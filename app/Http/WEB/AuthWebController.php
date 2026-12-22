<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthWebController extends Controller
{
    public function showLogin(Request $request): Response|RedirectResponse
    {
        if (Auth::check() && $request->session()->has('web_auth_user')) {
            return redirect()->route('web.dashboard');
        }

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt($credentials)) {
            return back()->withErrors([
                'username' => 'Username atau password salah.',
            ])->onlyInput('username');
        }

        $user = Auth::user();

        if (strtolower((string) $user->status) !== 'active' || $user->deleted_at !== null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'username' => 'Akun tidak aktif atau sudah dihapus.',
            ])->onlyInput('username');
        }

        if (strtoupper((string) $user->position) !== 'SUPERADMIN' && !$user->web_access_enabled) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'username' => 'Akun Anda belum diizinkan mengakses panel web. Hubungi SUPERADMIN.',
            ])->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('web_auth_user', $user->username);

        return redirect()->intended(route('web.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->forget('web_auth_user');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login');
    }
}
