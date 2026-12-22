<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use App\Models\M_Branch;
use App\Models\M_MasterMenu;
use App\Models\M_MasterUserAccessMenu;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Ramsey\Uuid\Uuid;

class UserWebController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $branchId = trim((string) $request->input('branch_id', ''));
        $position = trim((string) $request->input('position', ''));
        $hasStatusParam = $request->has('status');
        $status = $hasStatusParam
            ? trim((string) $request->input('status', ''))
            : ($search === '' ? 'active' : 'all');

        $query = User::query()
            ->select([
                'id',
                'username',
                'fullname',
                'email',
                'position',
                'status',
                'web_access_enabled',
                'mobile_number',
                'branch_id',
            ])
            ->with(['branch:ID,CODE,CODE_NUMBER,NAME'])
            ->whereNull('deleted_at')
            ->when($search !== '', fn ($q) => $q->where('username', '=', $search))
            ->when($branchId !== '', fn ($q) => $q->where('branch_id', $branchId))
            ->when($position !== '', fn ($q) => $q->where('position', $position))
            ->when($status !== '' && strtolower($status) !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy('fullname', 'asc');

        $users = $query->paginate(10)->withQueryString()->through(fn ($u) => [
            'id' => $u->id,
            'username' => $u->username,
            'fullname' => $u->fullname,
            'employee_id' => $u->employee_id,
            'email' => $u->email,
            'position' => $u->position,
            'status' => $u->status,
            'web_access_enabled' => (bool) $u->web_access_enabled,
            'is_superadmin' => strtoupper((string) $u->position) === 'SUPERADMIN',
            'mobile_number' => $u->mobile_number,
            'branch_id' => $u->branch_id,
            'branch_name' => $u->branch->NAME ?? '-',
            'branch_code' => $u->branch ? ($u->branch->CODE . '-' . $u->branch->CODE_NUMBER) : '-',
        ]);

        $branches = M_Branch::whereNull('DELETED_AT')
            ->orderBy('NAME')
            ->get(['ID', 'CODE', 'CODE_NUMBER', 'NAME'])
            ->toArray();

        $positions = User::whereNull('deleted_at')
            ->whereNotNull('position')
            ->where('position', '!=', '')
            ->distinct()
            ->orderBy('position')
            ->pluck('position')
            ->values()
            ->all();

        $stats = Cache::remember('web:users:stats:v1', 60, function () {
            $row = DB::table('users')
                ->whereNull('deleted_at')
                ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active")
                ->first();

            $total = (int) ($row->total ?? 0);
            $active = (int) ($row->active ?? 0);

            return [
                'total' => $total,
                'active' => $active,
                'inactive' => max(0, $total - $active),
            ];
        });

        return Inertia::render('Users/Index', [
            'users' => $users,
            'branches' => $branches,
            'positions' => $positions,
            'stats' => $stats,
            'filters' => [
                'q' => $search,
                'branch_id' => $branchId,
                'position' => $position,
                'status' => $status,
            ],
        ]);
    }

    public function show(string $id): Response
    {
        $user = User::with(['branch'])
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $branches = M_Branch::whereNull('DELETED_AT')
            ->orderBy('NAME')
            ->get(['ID', 'CODE', 'CODE_NUMBER', 'NAME'])
            ->toArray();

        $allMenus = M_MasterMenu::whereNull('deleted_at')
            ->where('type', 'web')
            ->orderByRaw('CAST(COALESCE(`order`, 9999) AS UNSIGNED) ASC')
            ->orderBy('menu_name')
            ->get()
            ->toArray();

        $assignedMenuIds = M_MasterUserAccessMenu::where('users_id', $user->id)
            ->whereNull('deleted_at')
            ->pluck('master_menu_id')
            ->values()
            ->all();

        return Inertia::render('Users/Show', [
            'user' => $user->toArray(),
            'branch' => $user->branch?->toArray(),
            'branches' => $branches,
            'allMenus' => $allMenus,
            'assignedMenuIds' => $assignedMenuIds,
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        try {
            $user = User::whereNull('deleted_at')->findOrFail($id);

            $validated = $request->validate([
                'fullname' => 'required|string|max:255',
                'username' => 'required|string|max:100|unique:users,username,' . $user->id,
                'employee_id' => 'nullable|string|max:100',
                'email' => 'nullable|email|max:255',
                'branch_id' => 'required|string',
                'position' => 'required|string|max:100',
                'status' => 'required|string|max:50',
                'mobile_number' => 'nullable|string|max:50',
                'no_ktp' => 'nullable|string|max:50',
                'gender' => 'nullable|string|max:30',
                'alamat' => 'nullable|string|max:500',
                'keterangan' => 'nullable|string|max:500',
                'password' => 'nullable|string|min:6',
            ]);

            $payload = [
                'fullname' => $validated['fullname'],
                'username' => $validated['username'],
                'employee_id' => $validated['employee_id'] ?? null,
                'email' => $validated['email'] ?? null,
                'branch_id' => $validated['branch_id'],
                'position' => $validated['position'],
                'status' => $validated['status'],
                'mobile_number' => $validated['mobile_number'] ?? null,
                'no_ktp' => $validated['no_ktp'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'alamat' => $validated['alamat'] ?? null,
                'keterangan' => $validated['keterangan'] ?? null,
                'updated_at' => Carbon::now('Asia/Jakarta'),
            ];

            if (!empty($validated['password'])) {
                $payload['password'] = $validated['password'];
            }

            $user->update($payload);

            return back()->with('success', "Data user {$user->fullname} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update user: ' . $e->getMessage());
        }
    }

    public function updateAccessMenus(Request $request, string $id): RedirectResponse
    {
        try {
            $user = User::whereNull('deleted_at')->findOrFail($id);
            $menuIds = collect($request->input('menu_ids', []))
                ->filter()
                ->map(fn ($v) => (string) $v)
                ->unique()
                ->values()
                ->all();

            $validMenuIds = M_MasterMenu::whereNull('deleted_at')
                ->whereIn('id', $menuIds)
                ->pluck('id')
                ->all();

            $now = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');
            $actor = (string) $request->session()->get('web_auth_user', 'WEB_ADMIN');

            DB::transaction(function () use ($user, $validMenuIds, $now, $actor) {
                M_MasterUserAccessMenu::where('users_id', $user->id)->delete();

                $rows = [];
                foreach ($validMenuIds as $menuId) {
                    $rows[] = [
                        'id' => Uuid::uuid7()->toString(),
                        'master_menu_id' => $menuId,
                        'users_id' => $user->id,
                        'created_at' => $now,
                        'created_by' => $actor,
                    ];
                }

                if (!empty($rows)) {
                    M_MasterUserAccessMenu::insert($rows);
                }
            });

            return back()->with('success', 'Menu access untuk ' . $user->fullname . ' berhasil disimpan (' . count($validMenuIds) . ' menu).');
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update menu access: ' . $e->getMessage());
        }
    }

    public function toggleWebAccess(Request $request, string $id): RedirectResponse
    {
        $user = User::whereNull('deleted_at')->findOrFail($id);

        if (strtoupper((string) $user->position) === 'SUPERADMIN') {
            return back()->with('success', 'User SUPERADMIN otomatis memiliki akses login web.');
        }

        $next = !(bool) $user->web_access_enabled;
        $user->update([
            'web_access_enabled' => $next,
            'updated_at' => Carbon::now('Asia/Jakarta'),
        ]);

        $label = $next ? 'diizinkan' : 'dinonaktifkan';

        return back()->with('success', "Akses login web untuk {$user->username} berhasil {$label}.");
    }
}
