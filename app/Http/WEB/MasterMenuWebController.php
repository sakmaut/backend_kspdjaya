<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use App\Models\M_MasterMenu;
use App\Models\M_MasterUserAccessMenu;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterMenuWebController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $status = trim((string) $request->input('status', ''));

        $menus = M_MasterMenu::query()
            ->whereNull('deleted_at')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('menu_name', 'LIKE', "%{$search}%")
                        ->orWhere('route', 'LIKE', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByRaw('CAST(COALESCE(`order`, 9999) AS UNSIGNED) ASC')
            ->orderBy('menu_name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn ($m) => $m->toArray());

        $allParents = M_MasterMenu::whereNull('deleted_at')
            ->orderBy('menu_name')
            ->get(['id', 'menu_name', 'parent'])
            ->toArray();

        return Inertia::render('MasterMenus/Index', [
            'menus' => $menus,
            'parentOptions' => $allParents,
            'filters' => [
                'q' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $validated = $request->validate([
                'menu_name' => 'required|string|max:150|unique:master_menu,menu_name',
                'route' => 'required|string|max:255',
                'parent' => 'nullable|string|max:100',
                'order' => 'nullable|integer',
                'leading' => 'nullable|string|max:150',
                'action' => 'nullable|string|max:150',
                'ability' => 'nullable|string|max:150',
                'status' => 'required|string|max:50',
            ]);

            M_MasterMenu::create([
                'menu_name' => $validated['menu_name'],
                'route' => $validated['route'],
                'parent' => !empty($validated['parent']) ? $validated['parent'] : null,
                'order' => $validated['order'] ?? 0,
                'leading' => $validated['leading'] ?? null,
                'action' => $validated['action'] ?? null,
                'ability' => $validated['ability'] ?? null,
                'status' => $validated['status'],
                'created_by' => (string) $request->session()->get('web_auth_user', 'WEB_ADMIN'),
                'created_at' => Carbon::now('Asia/Jakarta'),
            ]);

            return back()->with('success', "Master menu '{$validated['menu_name']}' berhasil ditambahkan.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal menambah master menu: ' . $e->getMessage());
        }
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        try {
            $menu = M_MasterMenu::whereNull('deleted_at')->findOrFail($id);

            $validated = $request->validate([
                'menu_name' => 'required|string|max:150|unique:master_menu,menu_name,' . $menu->id . ',id',
                'route' => 'required|string|max:255',
                'parent' => 'nullable|string|max:100',
                'order' => 'nullable|integer',
                'leading' => 'nullable|string|max:150',
                'action' => 'nullable|string|max:150',
                'ability' => 'nullable|string|max:150',
                'status' => 'required|string|max:50',
            ]);

            $menu->update([
                'menu_name' => $validated['menu_name'],
                'route' => $validated['route'],
                'parent' => !empty($validated['parent']) ? $validated['parent'] : null,
                'order' => $validated['order'] ?? 0,
                'leading' => $validated['leading'] ?? null,
                'action' => $validated['action'] ?? null,
                'ability' => $validated['ability'] ?? null,
                'status' => $validated['status'],
                'updated_by' => (string) $request->session()->get('web_auth_user', 'WEB_ADMIN'),
                'updated_at' => Carbon::now('Asia/Jakarta'),
            ]);

            return back()->with('success', "Master menu '{$menu->menu_name}' berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update master menu: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        try {
            $menu = M_MasterMenu::whereNull('deleted_at')->findOrFail($id);
            $actor = (string) $request->session()->get('web_auth_user', 'WEB_ADMIN');
            $now = Carbon::now('Asia/Jakarta');

            $menu->update([
                'deleted_by' => $actor,
                'deleted_at' => $now,
            ]);

            M_MasterUserAccessMenu::where('master_menu_id', $menu->id)->delete();

            return back()->with('success', "Master menu '{$menu->menu_name}' berhasil dihapus.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal menghapus master menu: ' . $e->getMessage());
        }
    }
}
