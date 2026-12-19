<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Card from "../../Components/Card.svelte";
    import Input from "../../Components/Input.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";

    let {
        menus = [],
        parentOptions = [],
        filters = { q: "", status: "" },
        authUser = "",
        flash = { success: null, error: null },
    } = $props();

    let q = $state(untrack(() => filters.q ?? ""));
    let status = $state(untrack(() => filters.status ?? ""));
    let debounceTimer = null;

    let menuModal = $state(null); // null | { mode: 'create'|'edit', id?: string, form: {...} }
    let saving = $state(false);

    const parentMap = $derived(
        new Map(parentOptions.map((p) => [String(p.id), p.menu_name])),
    );

    function applyFilters() {
        router.get(
            "/web/master-menus",
            {
                q: q || undefined,
                status: status || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function onSearchInput() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => applyFilters(), 300);
    }

    function openCreateModal() {
        menuModal = {
            mode: "create",
            form: {
                menu_name: "",
                route: "",
                parent: "",
                order: 0,
                leading: "",
                action: "",
                ability: "",
                status: "active",
            },
        };
    }

    function openEditModal(menu) {
        menuModal = {
            mode: "edit",
            id: menu.id,
            form: {
                menu_name: menu.menu_name ?? "",
                route: menu.route ?? "",
                parent: menu.parent ?? "",
                order: menu.order ?? 0,
                leading: menu.leading ?? "",
                action: menu.action ?? "",
                ability: menu.ability ?? "",
                status: menu.status ?? "active",
            },
        };
    }

    function submitMenu(e) {
        e.preventDefault();
        if (!menuModal) return;
        saving = true;

        if (menuModal.mode === "create") {
            router.post("/web/master-menus", menuModal.form, {
                preserveScroll: true,
                onSuccess: () => (menuModal = null),
                onFinish: () => (saving = false),
            });
        } else {
            router.put(`/web/master-menus/${menuModal.id}`, menuModal.form, {
                preserveScroll: true,
                onSuccess: () => (menuModal = null),
                onFinish: () => (saving = false),
            });
        }
    }

    function deleteMenu(menu) {
        if (confirm(`Hapus master menu "${menu.menu_name}"?`)) {
            router.delete(`/web/master-menus/${menu.id}`, {
                preserveScroll: true,
            });
        }
    }
</script>

<SidebarLayout {authUser}>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-zinc-950">
                    Master Menu
                </h1>
                <p class="text-xs text-zinc-500">
                    Kelola daftar menu aplikasi yang digunakan untuk User Menu Access.
                </p>
            </div>
            <Button
                variant="default"
                size="sm"
                onclick={openCreateModal}
                class="bg-emerald-700 hover:bg-emerald-800 text-white"
            >
                + Tambah Menu
            </Button>
        </div>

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

        <Card>
            <!-- Toolbar -->
            <div class="flex flex-col gap-3 border-b border-zinc-200 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative flex-1 sm:max-w-sm">
                    <Input
                        type="text"
                        bind:value={q}
                        oninput={onSearchInput}
                        placeholder="Cari nama menu atau route..."
                    />
                </div>
                <div class="flex items-center gap-2">
                    <select
                        bind:value={status}
                        onchange={applyFilters}
                        class="h-9 rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-700 focus:border-emerald-600 focus:outline-none"
                    >
                        <option value="">Semua Status</option>
                        <option value="active">active</option>
                        <option value="inactive">inactive</option>
                    </select>
                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500">
                        <tr>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Nama Menu</th>
                            <th class="px-4 py-3">Route</th>
                            <th class="px-4 py-3">Parent</th>
                            <th class="px-4 py-3">Leading / Ability</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        {#if menus.length === 0}
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center text-sm text-zinc-500">
                                    Belum ada data master menu.
                                </td>
                            </tr>
                        {:else}
                            {#each menus as row (row.id)}
                                <tr class="hover:bg-zinc-50/70">
                                    <td class="px-4 py-3 text-xs font-semibold tabular-nums text-zinc-600">
                                        {row.order ?? 0}
                                    </td>
                                    <td class="px-4 py-3 font-medium text-zinc-950">
                                        {row.menu_name}
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-zinc-600">
                                        {row.route || "-"}
                                    </td>
                                    <td class="px-4 py-3 text-xs text-zinc-600">
                                        {row.parent ? (parentMap.get(String(row.parent)) ?? row.parent) : "-"}
                                    </td>
                                    <td class="px-4 py-3 text-xs text-zinc-500">
                                        <div>{row.leading || "-"}</div>
                                        {#if row.ability}
                                            <div class="text-[11px] text-zinc-400">{row.ability}</div>
                                        {/if}
                                    </td>
                                    <td class="px-4 py-3">
                                        <Badge variant={row.status === "active" || row.status === "1" || row.status === 1 ? "success" : "default"}>
                                            {row.status || "-"}
                                        </Badge>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <Button variant="outline" size="sm" onclick={() => openEditModal(row)}>
                                                Edit
                                            </Button>
                                            <Button variant="destructive" size="sm" onclick={() => deleteMenu(row)}>
                                                Hapus
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            {/each}
                        {/if}
                    </tbody>
                </table>
            </div>
        </Card>
    </div>
</SidebarLayout>

<!-- Modal Create / Edit Master Menu -->
{#if menuModal}
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-4">
        <Card class="w-full max-w-xl overflow-hidden">
            <div class="flex items-center justify-between border-b border-zinc-200 px-6 py-4">
                <h2 class="text-base font-semibold text-zinc-950">
                    {menuModal.mode === "create" ? "Tambah Master Menu" : "Edit Master Menu"}
                </h2>
                <Button variant="outline" size="sm" onclick={() => (menuModal = null)} disabled={saving}>
                    ✕
                </Button>
            </div>

            <form onsubmit={submitMenu} class="space-y-4 p-6">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-name">Nama Menu</label>
                        <input id="m-name" type="text" bind:value={menuModal.form.menu_name} required class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-route">Route</label>
                        <input id="m-route" type="text" bind:value={menuModal.form.route} required class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-parent">Parent Menu</label>
                        <select id="m-parent" bind:value={menuModal.form.parent} class="mt-1 h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:border-emerald-600 focus:outline-none">
                            <option value="">-- Root (Tanpa Parent) --</option>
                            {#each parentOptions as p (p.id)}
                                {#if p.id !== menuModal.id}
                                    <option value={p.id}>{p.menu_name}</option>
                                {/if}
                            {/each}
                        </select>
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-order">Order</label>
                        <input id="m-order" type="number" bind:value={menuModal.form.order} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-leading">Leading (Icon)</label>
                        <input id="m-leading" type="text" bind:value={menuModal.form.leading} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-status">Status</label>
                        <select id="m-status" bind:value={menuModal.form.status} class="mt-1 h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:border-emerald-600 focus:outline-none">
                            <option value="active">active</option>
                            <option value="inactive">inactive</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-action">Action</label>
                        <input id="m-action" type="text" bind:value={menuModal.form.action} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                    </div>
                    <div>
                        <label class="text-[11px] font-medium uppercase text-zinc-500" for="m-ability">Ability</label>
                        <input id="m-ability" type="text" bind:value={menuModal.form.ability} class="mt-1 h-9 w-full rounded-md border border-zinc-200 px-3 text-sm focus:border-emerald-600 focus:outline-none" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4">
                    <Button variant="outline" onclick={() => (menuModal = null)} disabled={saving}>
                        Batal
                    </Button>
                    <Button type="submit" variant="default" disabled={saving} class="bg-emerald-700 hover:bg-emerald-800 text-white">
                        {saving ? "Menyimpan..." : "Simpan Menu"}
                    </Button>
                </div>
            </form>
        </Card>
    </div>
{/if}
