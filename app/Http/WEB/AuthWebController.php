<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuthWebController extends Controller
{
    public function showLogin(Request $request): Response|RedirectResponse
    {
        if ($request->session()->has('web_auth_user')) {
            return redirect()->route('web.credits.index');
        }

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $expectedUser = (string) env('WEB_BASIC_USER', 'admin');
        $expectedPass = (string) env('WEB_BASIC_PASS', 'kspdjaya123');

        if (
            !hash_equals($expectedUser, $credentials['username']) ||
            !hash_equals($expectedPass, $credentials['password'])
        ) {
            return back()->withErrors([
                'username' => 'Username atau password salah.',
            ])->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('web_auth_user', $credentials['username']);

        return redirect()->intended(route('web.credits.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('web_auth_user');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login');
    }
}
