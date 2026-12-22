<?php

namespace App\Http\WEB;

use App\Http\WEB\Services\CrApplicationApiClient;
use App\Models\M_MasterMenu;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'web';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = Auth::user();
        if (!$user && $request->session()->has('web_auth_user')) {
            $user = User::where('username', $request->session()->get('web_auth_user'))
                ->whereNull('deleted_at')
                ->first();
        }

        $isSuperadmin = $user && strtoupper((string) $user->position) === 'SUPERADMIN';
        $allowedWebRoutes = [];

        if ($user) {
            if ($isSuperadmin) {
                $allowedWebRoutes = M_MasterMenu::whereNull('deleted_at')
                    ->where('type', 'web')
                    ->pluck('route')
                    ->values()
                    ->all();
            } else {
                $allowedWebRoutes = DB::table('master_users_access_menu as t1')
                    ->join('master_menu as t2', 't2.id', '=', 't1.master_menu_id')
                    ->where('t1.users_id', (string) $user->id)
                    ->whereNull('t1.deleted_at')
                    ->whereNull('t2.deleted_at')
                    ->where('t2.type', 'web')
                    ->pluck('t2.route')
                    ->values()
                    ->all();
            }
        }

        return array_merge(parent::share($request), [
            'authUser' => $user?->username ?? $request->session()->get('web_auth_user'),
            'authPosition' => $user?->position,
            'isSuperadmin' => $isSuperadmin,
            'allowedWebRoutes' => $allowedWebRoutes,
            'crApiStatus' => $user ? app(CrApplicationApiClient::class)->getSafeStatus($request) : ['connected' => false, 'expires_at' => null],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }
}
