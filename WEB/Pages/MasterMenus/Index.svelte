<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";
    import Select from "../../Components/Select.svelte";
    import DataTable from "../../Components/DataTable.svelte";

    let {
        menus = { data: [], links: [], from: 0, to: 0, total: 0, last_page: 1 },
        parentOptions = [],
        filters = { q: "", status: "" },
        authUser = "",
        flash = { success: null, error: null },
    } = $props();

    let q = $state(untrack(() => filters.q ?? ""));
    let status = $state(untrack(() => filters.status ?? ""));
    let debounceTimer = null;

    const columns = [
        { key: "no", label: "No", class: "w-12" },
        { key: "order", label: "Order" },
        { key: "menu_name", label: "Nama Menu" },
        { key: "route", label: "Route" },
        { key: "parent", label: "Parent" },
        { key: "leading", label: "Leading / Ability" },
        { key: "status", label: "Status" },
        { key: "action", label: "Aksi", align: "right" },
    ];

    let menuModal = $state(null); // null | { mode: 'create'|'edit', id?: string, form: {...} }
    let saving = $state(false);

    const parentMap = $derived(
        new Map(parentOptions.map((p) => [String(p.id), p.menu_name])),
    );

    function applyFilters(page = 1) {
        router.get(
            "/web/master-menus",
            {
                q: q || undefined,
                status: status || undefined,
                page: page > 1 ? page : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function goToUrl(url) {
        if (!url) return;
        router.visit(url, { preserveState: true, preserveScroll: true });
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

        <DataTable
            {columns}
            items={menus.data || []}
            emptyText="Belum ada data master menu."
        >
            {#snippet toolbar()}
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative flex-1 sm:max-w-sm">
                        <input
                            type="text"
                            bind:value={q}
                            oninput={onSearchInput}
                            placeholder="Cari nama menu atau route..."
                            class="w-full h-9 rounded-full border border-zinc-200 bg-white px-4 text-xs text-zinc-800 placeholder:text-zinc-400 focus:outline-none focus:border-emerald-600"
                        />
                    </div>
                    <div class="flex items-center gap-2">
                        <Select
                            bind:value={status}
                            onchange={() => applyFilters(1)}
                        >
                            <option value="">Semua Status</option>
                            <option value="active">active</option>
                            <option value="inactive">inactive</option>
                        </Select>
                    </div>
                </div>
            {/snippet}

            {#snippet mobileRow(item)}
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-sm font-semibold text-zinc-900">{item.menu_name}</div>
                            <div class="font-mono text-[11px] text-zinc-500">{item.route || "-"}</div>
                        </div>
                        <Badge variant={item.status === "active" || item.status === "1" || item.status === 1 ? "success" : "default"}>
                            {item.status || "-"}
                        </Badge>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-zinc-100 text-xs">
                        <span class="text-zinc-500">Order: {item.order ?? 0} · Parent: {item.parent ? (parentMap.get(String(item.parent)) ?? item.parent) : "-"}</span>
                        <div class="inline-flex items-center gap-1.5">
                            <Button variant="outline" size="icon" title="Edit Menu" onclick={() => openEditModal(item)}>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </Button>
                            <Button variant="destructive" size="icon" title="Hapus Menu" onclick={() => deleteMenu(item)}>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </Button>
                        </div>
                    </div>
                </div>
            {/snippet}

            {#snippet row(item, i)}
                <td class="px-4 py-3.5 font-medium tabular-nums text-zinc-500">
                    {(menus.from ?? 1) + i}
                </td>
                <td class="px-4 py-3.5 text-xs font-semibold tabular-nums text-zinc-600">
                    {item.order ?? 0}
                </td>
                <td class="px-4 py-3.5 font-semibold text-zinc-900">
                    {item.menu_name}
                </td>
                <td class="px-4 py-3.5 font-mono text-xs text-zinc-600">
                    {item.route || "-"}
                </td>
                <td class="px-4 py-3.5 text-xs text-zinc-600">
                    {item.parent ? (parentMap.get(String(item.parent)) ?? item.parent) : "-"}
                </td>
                <td class="px-4 py-3.5 text-xs text-zinc-500">
                    <div>{item.leading || "-"}</div>
                    {#if item.ability}
                        <div class="text-[11px] text-zinc-400">{item.ability}</div>
                    {/if}
                </td>
                <td class="px-4 py-3.5">
                    <Badge variant={item.status === "active" || item.status === "1" || item.status === 1 ? "success" : "default"}>
                        {item.status || "-"}
                    </Badge>
                </td>
                <td class="px-4 py-3.5 text-right">
                    <div class="inline-flex items-center gap-1.5">
                        <Button variant="outline" size="icon" title="Edit Menu" onclick={() => openEditModal(item)}>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </Button>
                        <Button variant="destructive" size="icon" title="Hapus Menu" onclick={() => deleteMenu(item)}>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </Button>
                    </div>
                </td>
            {/snippet}

            {#snippet footer()}
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div>
                        Menampilkan <span class="font-medium text-zinc-800">{menus.from ?? 0}</span>–<span class="font-medium text-zinc-800">{menus.to ?? 0}</span> dari <span class="font-medium text-zinc-800">{menus.total ?? 0}</span> menu
                    </div>
                    {#if (menus.last_page ?? 1) > 1}
                        <div class="flex flex-wrap items-center gap-1">
                            {#each menus.links || [] as link}
                                <Button
                                    variant={link.active ? "default" : "outline"}
                                    size="sm"
                                    disabled={!link.url}
                                    onclick={() => goToUrl(link.url)}
                                    class="min-w-8"
                                >
                                    {@html link.label}
                                </Button>
                            {/each}
                        </div>
                    {/if}
                </div>
            {/snippet}
        </DataTable>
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
                        <Select id="m-parent" bind:value={menuModal.form.parent} wrapperClass="w-full mt-1" class="rounded-md text-sm">
                            <option value="">-- Root (Tanpa Parent) --</option>
                            {#each parentOptions as p (p.id)}
                                {#if p.id !== menuModal.id}
                                    <option value={p.id}>{p.menu_name}</option>
                                {/if}
                            {/each}
                        </Select>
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
                        <Select id="m-status" bind:value={menuModal.form.status} wrapperClass="w-full mt-1" class="rounded-md text-sm">
                            <option value="active">active</option>
                            <option value="inactive">inactive</option>
                        </Select>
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
