<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UserAccessSettingController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->with(['branch:ID,NAME'])
            ->whereNull('deleted_at')
            ->orderBy('username')
            ->get(['id', 'username', 'fullname', 'position', 'status', 'branch_id', 'web_access_enabled'])
            ->map(fn ($u) => [
                'id' => $u->id,
                'username' => $u->username,
                'fullname' => $u->fullname,
                'position' => $u->position,
                'status' => $u->status,
                'branch_name' => $u->branch->NAME ?? '-',
                'web_access_enabled' => (bool) $u->web_access_enabled,
                'is_superadmin' => strtoupper((string) $u->position) === 'SUPERADMIN',
            ])
            ->values()
            ->all();

        return Inertia::render('Users/AccessSetting', [
            'users' => $users,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'allowed_user_ids' => ['nullable', 'array'],
            'allowed_user_ids.*' => ['integer'],
        ]);

        $allowedIds = array_map('intval', $validated['allowed_user_ids'] ?? []);
        $now = Carbon::now('Asia/Jakarta');

        DB::transaction(function () use ($allowedIds, $now) {
            User::query()
                ->whereNull('deleted_at')
                ->whereRaw('UPPER(COALESCE(position, "")) != ?', ['SUPERADMIN'])
                ->update([
                    'web_access_enabled' => false,
                    'updated_at' => $now,
                ]);

            if (!empty($allowedIds)) {
                User::query()
                    ->whereNull('deleted_at')
                    ->whereIn('id', $allowedIds)
                    ->update([
                        'web_access_enabled' => true,
                        'updated_at' => $now,
                    ]);
            }

            User::query()
                ->whereNull('deleted_at')
                ->whereRaw('UPPER(COALESCE(position, "")) = ?', ['SUPERADMIN'])
                ->update([
                    'web_access_enabled' => true,
                    'updated_at' => $now,
                ]);
        });

        return back()->with('success', 'User Access Setting berhasil disimpan.');
    }
}
