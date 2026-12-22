<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use App\Http\WEB\Services\CrApplicationApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthWebController extends Controller
{
    public function __construct(
        private readonly CrApplicationApiClient $crApiClient
    ) {}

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
        $this->crApiClient->issueTokenForUser($request, $user);

        return redirect()->intended(route('web.dashboard'));
    }

    public function loginCrApi(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $result = $this->crApiClient->authenticateWithCredentials(
            $request,
            $validated['username'],
            $validated['password']
        );

        if (!$result['ok']) {
            return back()->withErrors([
                'cr_api' => $result['message'],
            ]);
        }

        return back()->with('success', 'CR_Application API berhasil terautentikasi.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $this->crApiClient->clearSessionToken($request, $user);

        Auth::logout();
        $request->session()->forget('web_auth_user');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login');
    }
}
