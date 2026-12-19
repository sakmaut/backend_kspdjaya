<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";

    let {
        user,
        branch = null,
        branches = [],
        allMenus = [],
        assignedMenuIds = [],
        authUser = "",
        flash = { success: null, error: null },
    } = $props();

    let activeTab = $state("profile");
    let isEditingUser = $state(false);
    let savingUser = $state(false);
    let savingMenus = $state(false);

    let userForm = $state(untrack(() => ({
        fullname: user.fullname ?? "",
        username: user.username ?? "",
        employee_id: user.employee_id ?? "",
        email: user.email ?? "",
        branch_id: user.branch_id ?? "",
        position: user.position ?? "",
        status: user.status ?? "active",
        mobile_number: user.mobile_number ?? "",
        no_ktp: user.no_ktp ?? "",
        gender: user.gender ?? "",
        alamat: user.alamat ?? "",
        keterangan: user.keterangan ?? "",
        password: "",
    })));

    let selectedMenuIds = $state(untrack(() => new Set((assignedMenuIds ?? []).map(String))));

    function resetUserForm() {
        userForm = {
            fullname: user.fullname ?? "",
            username: user.username ?? "",
            employee_id: user.employee_id ?? "",
            email: user.email ?? "",
            branch_id: user.branch_id ?? "",
            position: user.position ?? "",
            status: user.status ?? "active",
            mobile_number: user.mobile_number ?? "",
            no_ktp: user.no_ktp ?? "",
            gender: user.gender ?? "",
            alamat: user.alamat ?? "",
            keterangan: user.keterangan ?? "",
            password: "",
        };
    }

    function saveUserProfile(e) {
        e.preventDefault();
        savingUser = true;
        router.put(`/web/users/${user.id}`, userForm, {
            preserveScroll: true,
            onSuccess: () => {
                isEditingUser = false;
                userForm.password = "";
            },
            onFinish: () => {
                savingUser = false;
            },
        });
    }

    function toggleMenu(menuId) {
        const next = new Set(selectedMenuIds);
        const key = String(menuId);
        if (next.has(key)) {
            next.delete(key);
        } else {
            next.add(key);
        }
        selectedMenuIds = next;
    }

    function selectAllMenus() {
        selectedMenuIds = new Set(allMenus.map((m) => String(m.id)));
    }

    function clearAllMenus() {
        selectedMenuIds = new Set();
    }

    function saveMenuAccess() {
        savingMenus = true;
        router.put(
            `/web/users/${user.id}/access-menus`,
            { menu_ids: Array.from(selectedMenuIds) },
            {
                preserveScroll: true,
                onFinish: () => {
                    savingMenus = false;
                },
            },
        );
    }

    const menuNameById = $derived(
        new Map(allMenus.map((m) => [String(m.id), m.menu_name])),
    );
    const branchEntries = $derived(
        Object.entries(branch ?? {}).filter(([k]) => !["id", "ID"].includes(k)),
    );
</script>

<SidebarLayout {authUser}>
    <div class="space-y-5">
        <!-- Back Button Outside Card -->
        <div>
            <button
                type="button"
                onclick={() => router.visit("/web/users")}
                class="inline-flex items-center gap-2 rounded-full border border-zinc-200/80 bg-white px-3.5 py-1.5 text-xs font-medium text-zinc-600 shadow-2xs transition-colors hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
                <span>Kembali ke Daftar User</span>
            </button>
        </div>

        <!-- Top Header Card -->
        <Card class="flex flex-wrap items-center justify-between gap-4 p-4">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-lg font-bold tracking-tight text-zinc-950">
                        {user.fullname || user.username}
                    </h1>
                    <Badge variant={user.status === "active" ? "success" : "danger"}>
                        {user.status || "-"}
                    </Badge>
                    <Badge variant="outline">{user.position || "-"}</Badge>
                </div>
                <p class="text-xs text-zinc-500">
                    @{user.username} · Cabang: {branch?.NAME ?? "-"} ({branch?.CODE_NUMBER ?? "-"})
                </p>
            </div>

            <div class="text-right text-xs text-zinc-500">
                <div>Menu Aktif: <span class="font-semibold text-emerald-700">{selectedMenuIds.size}</span> / {allMenus.length}</div>
            </div>
        </Card>

        {#if flash?.success}
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {flash.success}
            </div>
        {/if}

        {#if flash?.error}
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {flash.error}
            </div>
        {/if}

        <!-- Tabs -->
        <div class="flex w-fit flex-wrap gap-1 rounded-lg border border-zinc-200 bg-zinc-100/80 p-1">
            <button
                type="button"
                onclick={() => (activeTab = "profile")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab === 'profile'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Detail User
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "branch")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab === 'branch'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Cabang (Branch)
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "menus")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab === 'menus'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Menu Access ({selectedMenuIds.size})
            </button>
        </div>

        <!-- Tab 1: Detail User -->
        {#if activeTab === "profile"}
            <Card class="p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-950">Informasi User</h2>
                        <p class="text-xs text-zinc-500">Kelola profil, cabang, posisi, status, dan reset password.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        {#if !isEditingUser}
                            <Button
                                variant="outline"
                                size="sm"
                                onclick={() => {
                                    resetUserForm();
                                    isEditingUser = true;
                                }}
                            >
                                Edit User
                            </Button>
                        {:else}
                            <Button
                                variant="outline"
                                size="sm"
                                onclick={() => (isEditingUser = false)}
                                disabled={savingUser}
                            >
                                Batal
                            </Button>
                            <Button
                                variant="default"
                                size="sm"
                                onclick={saveUserProfile}
                                disabled={savingUser}
                                class="bg-emerald-700 hover:bg-emerald-800 text-white"
                            >
                                {savingUser ? "Menyimpan..." : "Simpan User"}
                            </Button>
                        {/if}
                    </div>
                </div>

                {#if !isEditingUser}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Nama Lengkap</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.fullname || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Username</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.username || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Employee ID</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.employee_id || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Cabang</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{branch?.NAME ?? "-"} ({branch?.CODE_NUMBER ?? "-"})</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Posisi</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.position || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Status</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.status || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Email</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.email || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">No. HP</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.mobile_number || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">No. KTP / Gender</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.no_ktp || "-"} · {user.gender || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2 sm:col-span-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Alamat</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.alamat || "-"}</div>
                        </div>
                        <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                            <div class="text-[11px] font-medium uppercase text-zinc-500">Keterangan</div>
                            <div class="mt-0.5 text-sm font-medium text-zinc-900">{user.keterangan || "-"}</div>
                        </div>
                    </div>
                {:else}
                    <form onsubmit={saveUserProfile} class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-fullname">Nama Lengkap</label>
                            <input id="u-fullname" type="text" bind:value={userForm.fullname} required class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-username">Username</label>
                            <input id="u-username" type="text" bind:value={userForm.username} required class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-emp">Employee ID</label>
                            <input id="u-emp" type="text" bind:value={userForm.employee_id} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-branch">Cabang</label>
                            <select id="u-branch" bind:value={userForm.branch_id} required class="mt-1 h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:border-emerald-600 focus:outline-none">
                                {#each branches as b (b.ID)}
                                    <option value={b.ID}>{b.NAME} ({b.CODE_NUMBER})</option>
                                {/each}
                            </select>
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-pos">Posisi</label>
                            <input id="u-pos" type="text" bind:value={userForm.position} required class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-status">Status</label>
                            <select id="u-status" bind:value={userForm.status} class="mt-1 h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:border-emerald-600 focus:outline-none">
                                <option value="active">active</option>
                                <option value="inactive">inactive</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-email">Email</label>
                            <input id="u-email" type="email" bind:value={userForm.email} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-hp">No. HP</label>
                            <input id="u-hp" type="text" bind:value={userForm.mobile_number} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-ktp">No. KTP</label>
                            <input id="u-ktp" type="text" bind:value={userForm.no_ktp} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-gender">Gender</label>
                            <input id="u-gender" type="text" bind:value={userForm.gender} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-alamat">Alamat</label>
                            <input id="u-alamat" type="text" bind:value={userForm.alamat} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-ket">Keterangan</label>
                            <input id="u-ket" type="text" bind:value={userForm.keterangan} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                        <div>
                            <label class="text-[11px] font-medium uppercase text-zinc-500" for="u-pass">Password Baru (opsional)</label>
                            <input id="u-pass" type="password" bind:value={userForm.password} placeholder="Kosongkan jika tidak diubah" class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                        </div>
                    </form>
                {/if}
            </Card>
        {/if}

        <!-- Tab 2: Branch Detail -->
        {#if activeTab === "branch"}
            <Card class="p-5">
                {#if !branch}
                    <p class="py-8 text-center text-sm text-zinc-500">Data cabang tidak ditemukan.</p>
                {:else}
                    <div class="mb-4 border-b border-zinc-200 pb-3">
                        <h2 class="text-sm font-semibold text-zinc-950">
                            Cabang: {branch.NAME || "-"} ({branch.CODE || "-"}-{branch.CODE_NUMBER || "-"})
                        </h2>
                        <p class="text-xs text-zinc-500">Detail informasi cabang dari tabel branch.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {#each branchEntries as [key, val]}
                            <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                                <div class="text-[11px] font-medium uppercase text-zinc-500">{key}</div>
                                <div class="mt-0.5 break-all text-sm font-medium text-zinc-900">
                                    {val === null || val === "" ? "-" : val}
                                </div>
                            </div>
                        {/each}
                    </div>
                {/if}
            </Card>
        {/if}

        <!-- Tab 3: Menu Access -->
        {#if activeTab === "menus"}
            <Card class="p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-950">
                            Hak Akses Menu ({selectedMenuIds.size} dipilih)
                        </h2>
                        <p class="text-xs text-zinc-500">
                            Centang menu dari Master Menu yang boleh diakses oleh user ini.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" onclick={selectAllMenus}>
                            Pilih Semua
                        </Button>
                        <Button variant="outline" size="sm" onclick={clearAllMenus}>
                            Kosongkan
                        </Button>
                        <Button
                            variant="default"
                            size="sm"
                            onclick={saveMenuAccess}
                            disabled={savingMenus}
                            class="bg-emerald-700 hover:bg-emerald-800 text-white"
                        >
                            {savingMenus ? "Menyimpan..." : "Simpan Menu Access"}
                        </Button>
                    </div>
                </div>

                {#if allMenus.length === 0}
                    <p class="py-8 text-center text-sm text-zinc-500">Belum ada data Master Menu.</p>
                {:else}
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        {#each allMenus as menu (menu.id)}
                            {@const checked = selectedMenuIds.has(String(menu.id))}
                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors {checked
                                    ? 'border-emerald-600 bg-emerald-50/70'
                                    : 'border-zinc-200 bg-white hover:bg-zinc-50'}"
                            >
                                <input
                                    type="checkbox"
                                    checked={checked}
                                    onchange={() => toggleMenu(menu.id)}
                                    class="mt-0.5 h-4 w-4 accent-emerald-700"
                                />
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="truncate text-sm font-semibold text-zinc-900">
                                            {menu.menu_name}
                                        </span>
                                        <Badge variant={menu.status === "active" || menu.status === "1" || menu.status === 1 ? "success" : "default"}>
                                            #{menu.order ?? 0}
                                        </Badge>
                                    </div>
                                    <div class="mt-0.5 truncate text-xs text-zinc-500">
                                        {menu.route || "-"}
                                    </div>
                                    {#if menu.parent}
                                        <div class="mt-1 text-[11px] text-emerald-700">
                                            Parent: {menuNameById.get(String(menu.parent)) ?? menu.parent}
                                        </div>
                                    {/if}
                                </div>
                            </label>
                        {/each}
                    </div>
                {/if}
            </Card>
        {/if}
    </div>
</SidebarLayout>
