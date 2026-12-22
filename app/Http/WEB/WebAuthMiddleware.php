<?php

namespace App\Http\WEB;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class WebAuthMiddleware
{
    public function handle(Request $request, Closure $next, ?string $menuRoute = null): Response
    {
        $user = Auth::user();

        if (!$user && $request->session()->has('web_auth_user')) {
            $user = User::where('username', $request->session()->get('web_auth_user'))
                ->whereNull('deleted_at')
                ->first();
            if ($user) {
                Auth::login($user);
            }
        }

        if (!$user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthorized'], 401)
                : redirect()->route('web.login');
        }

        if (strtolower((string) $user->status) !== 'active' || $user->deleted_at !== null) {
            Auth::logout();
            $request->session()->forget('web_auth_user');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Forbidden'], 403)
                : redirect()->route('web.login')->withErrors(['username' => 'Akun tidak aktif.']);
        }

        if (strtoupper((string) $user->position) === 'SUPERADMIN') {
            return $next($request);
        }

        if (!$user->web_access_enabled) {
            Auth::logout();
            $request->session()->forget('web_auth_user');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Forbidden'], 403)
                : redirect()->route('web.login')->withErrors(['username' => 'Akun Anda belum diizinkan mengakses panel web.']);
        }

        if ($menuRoute === 'SUPERADMIN') {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Forbidden: Hanya SUPERADMIN yang dapat mengakses halaman ini.'], 403);
            }
            abort(403, 'Hanya SUPERADMIN yang dapat mengakses halaman ini.');
        }

        if ($menuRoute === null || $menuRoute === '') {
            return $next($request);
        }

        $hasAccess = DB::table('master_users_access_menu as t1')
            ->join('master_menu as t2', 't2.id', '=', 't1.master_menu_id')
            ->where('t1.users_id', (string) $user->id)
            ->whereNull('t1.deleted_at')
            ->whereNull('t2.deleted_at')
            ->where('t2.type', 'web')
            ->where('t2.route', $menuRoute)
            ->exists();

        if (!$hasAccess) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Forbidden: Anda tidak memiliki akses ke menu ini.'], 403);
            }
            abort(403, 'Anda tidak memiliki hak akses ke menu ini.');
        }

        return $next($request);
    }
}
