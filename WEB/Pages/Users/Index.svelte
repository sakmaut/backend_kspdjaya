<script>
    import { page, router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";
    import Select from "../../Components/Select.svelte";
    import DataTable from "../../Components/DataTable.svelte";

    let {
        users,
        branches = [],
        positions = [],
        stats = { total: 0, active: 0, inactive: 0 },
        filters = { q: "", branch_id: "", position: "", status: "" },
        authUser = "",
    } = $props();

    let isSuperadmin = $derived(Boolean(page.props.isSuperadmin));
    let flash = $derived(page.props.flash ?? {});

    let q = $state(untrack(() => filters.q ?? ""));
    let branchId = $state(untrack(() => filters.branch_id ?? ""));
    let position = $state(untrack(() => filters.position ?? ""));
    let status = $state(untrack(() => filters.status || "active"));
    let debounceTimer = null;

    const columns = [
        { key: "no", label: "No", class: "w-12" },
        { key: "user", label: "Nama / Username" },
        { key: "employee_id", label: "Employee ID" },
        { key: "branch", label: "Cabang" },
        { key: "position", label: "Posisi" },
        { key: "contact", label: "No. HP / Email" },
        { key: "web_access", label: "Akses Web" },
        { key: "status", label: "Status" },
        { key: "action", label: "Aksi", align: "right" },
    ];

    function toggleWebAccess(item, e) {
        e?.stopPropagation();
        if (!isSuperadmin || item.is_superadmin) return;
        router.post(`/web/users/${item.id}/web-access`, {}, { preserveScroll: true });
    }

    function applyFilters(page = 1) {
        router.get(
            "/web/users",
            {
                q: q || undefined,
                branch_id: branchId || undefined,
                position: position || undefined,
                status: status || undefined,
                page: page > 1 ? page : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    }

    function onSearchInput() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => applyFilters(1), 300);
    }

    function resetFilters() {
        q = "";
        branchId = "";
        position = "";
        status = "active";
        applyFilters(1);
    }

    function goToUrl(url) {
        if (!url) return;
        router.visit(url, { preserveState: true, preserveScroll: true });
    }
</script>

<SidebarLayout {authUser}>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-zinc-950">
                    Manajemen User
                </h1>
                <p class="text-xs text-zinc-500 mt-0.5">
                    Daftar user, penempatan cabang, posisi, dan hak akses menu.
                </p>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">Total User</p>
                <p class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums text-zinc-950">
                    {stats.total.toLocaleString("id-ID")}
                </p>
            </Card>
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">User Aktif</p>
                <p class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums text-emerald-600">
                    {stats.active.toLocaleString("id-ID")}
                </p>
            </Card>
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">Non-Aktif</p>
                <p class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums text-zinc-700">
                    {stats.inactive.toLocaleString("id-ID")}
                </p>
            </Card>
        </div>

        <!-- Unified DataTable -->
        <DataTable
            {columns}
            items={users.data || []}
            emptyText="Tidak ada data user ditemukan."
            onRowClick={(row) => router.visit(`/web/users/${row.id}`)}
        >
            {#snippet toolbar()}
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="relative flex-1 lg:max-w-sm">
                        <input
                            type="text"
                            bind:value={q}
                            oninput={onSearchInput}
                            placeholder="Cari username (persis)..."
                            class="w-full h-9 rounded-full border border-zinc-200 bg-white px-4 text-xs text-zinc-800 placeholder:text-zinc-400 focus:outline-none focus:border-emerald-600"
                        />
                    </div>

                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
                        <Select
                            bind:value={branchId}
                            onchange={() => applyFilters(1)}
                            wrapperClass="col-span-2 sm:w-auto"
                        >
                            <option value="">Semua Cabang</option>
                            {#each branches as b (b.ID)}
                                <option value={b.ID}>{b.NAME} ({b.CODE_NUMBER})</option>
                            {/each}
                        </Select>

                        <Select
                            bind:value={position}
                            onchange={() => applyFilters(1)}
                            wrapperClass="w-full sm:w-auto"
                        >
                            <option value="">Semua Posisi</option>
                            {#each positions as pos}
                                <option value={pos}>{pos}</option>
                            {/each}
                        </Select>

                        <Select
                            bind:value={status}
                            onchange={() => applyFilters(1)}
                            wrapperClass="w-full sm:w-auto"
                        >
                            <option value="all">Semua Status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </Select>

                        {#if q || branchId || position || (status && status !== "active")}
                            <Button variant="outline" size="sm" class="col-span-2 sm:col-span-1" onclick={resetFilters}>
                                Reset
                            </Button>
                        {/if}
                    </div>
                </div>
            {/snippet}

            {#snippet mobileRow(item)}
                <div class="space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-sm font-semibold text-zinc-900">{item.fullname || "-"}</div>
                            <div class="text-xs text-emerald-700 font-medium">@{item.username || "-"}</div>
                        </div>
                        <Badge variant={item.status === "active" ? "success" : "danger"}>
                            {item.status || "-"}
                        </Badge>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                        <div>
                            <div class="text-[10px] text-zinc-400">Cabang</div>
                            <div class="font-medium text-zinc-800">{item.branch_name}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Posisi</div>
                            <div class="text-zinc-700">{item.position || "-"}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Employee ID</div>
                            <div class="font-mono text-zinc-700">{item.employee_id || "-"}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Kontak</div>
                            <div class="text-zinc-700 truncate">{item.mobile_number || item.email || "-"}</div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end pt-2 border-t border-zinc-100 text-[11px] font-semibold text-emerald-700">
                        Lihat Detail →
                    </div>
                </div>
            {/snippet}

            {#snippet row(item, i)}
                <td class="px-4 py-3.5 font-medium tabular-nums text-zinc-500">
                    {(users.from ?? 1) + i}
                </td>
                <td class="px-4 py-3.5">
                    <div class="font-semibold text-zinc-900">{item.fullname || "-"}</div>
                    <div class="text-[11px] text-emerald-700 font-medium">@{item.username || "-"}</div>
                </td>
                <td class="px-4 py-3.5 text-xs font-mono tabular-nums text-zinc-700">
                    {item.employee_id || "-"}
                </td>
                <td class="px-4 py-3.5">
                    <div class="text-xs font-medium text-zinc-900">{item.branch_name}</div>
                    <div class="text-[11px] text-zinc-400">{item.branch_code}</div>
                </td>
                <td class="px-4 py-3.5">
                    <Badge variant="outline">{item.position || "-"}</Badge>
                </td>
                <td class="px-4 py-3.5 text-xs text-zinc-600">
                    <div>{item.mobile_number || "-"}</div>
                    <div class="text-[11px] text-zinc-400">{item.email || "-"}</div>
                </td>
                <td class="px-4 py-3.5">
                    {#if item.is_superadmin}
                        <Badge variant="success">Auto (SUPERADMIN)</Badge>
                    {:else if isSuperadmin}
                        <button
                            type="button"
                            onclick={(e) => toggleWebAccess(item, e)}
                            title="Klik untuk ubah akses login web"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-medium transition-colors {item.web_access_enabled
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                : 'border-zinc-200 bg-zinc-100 text-zinc-600 hover:bg-zinc-200'}"
                        >
                            {item.web_access_enabled ? "Diizinkan" : "Ditolak"}
                        </button>
                    {:else}
                        <Badge variant={item.web_access_enabled ? "success" : "default"}>
                            {item.web_access_enabled ? "Diizinkan" : "Ditolak"}
                        </Badge>
                    {/if}
                </td>
                <td class="px-4 py-3.5">
                    <Badge variant={item.status === "active" ? "success" : "danger"}>
                        {item.status || "-"}
                    </Badge>
                </td>
                <td class="px-4 py-3.5 text-right">
                    <Button
                        variant="outline"
                        size="sm"
                        onclick={(e) => {
                            e.stopPropagation();
                            router.visit(`/web/users/${item.id}`);
                        }}
                    >
                        Detail
                    </Button>
                </td>
            {/snippet}

            {#snippet footer()}
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div>
                        Menampilkan <span class="font-medium text-zinc-800">{users.from ?? 0}</span>–<span class="font-medium text-zinc-800">{users.to ?? 0}</span> dari <span class="font-medium text-zinc-800">{users.total ?? 0}</span> user
                    </div>
                    {#if users.last_page > 1}
                        <div class="flex flex-wrap items-center gap-1">
                            {#each users.links as link}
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
