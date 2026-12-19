<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Card from "../../Components/Card.svelte";
    import Input from "../../Components/Input.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";

    let {
        users,
        branches = [],
        positions = [],
        stats = { total: 0, active: 0, inactive: 0 },
        filters = { q: "", branch_id: "", position: "", status: "" },
        authUser = "",
    } = $props();

    let q = $state(untrack(() => filters.q ?? ""));
    let branchId = $state(untrack(() => filters.branch_id ?? ""));
    let position = $state(untrack(() => filters.position ?? ""));
    let status = $state(untrack(() => filters.status || "active"));
    let debounceTimer = null;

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
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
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
                <p class="text-xs text-zinc-500">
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

        <!-- Table Card -->
        <Card>
            <!-- Toolbar -->
            <div class="flex flex-col gap-3 border-b border-zinc-200 p-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="relative flex-1 lg:max-w-sm">
                    <Input
                        type="text"
                        bind:value={q}
                        oninput={onSearchInput}
                        placeholder="Cari nama, username, NIK, atau email..."
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select
                        bind:value={branchId}
                        onchange={() => applyFilters(1)}
                        class="h-9 rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-700 focus:border-emerald-600 focus:outline-none"
                    >
                        <option value="">Semua Cabang</option>
                        {#each branches as b (b.ID)}
                            <option value={b.ID}>{b.NAME} ({b.CODE_NUMBER})</option>
                        {/each}
                    </select>

                    <select
                        bind:value={position}
                        onchange={() => applyFilters(1)}
                        class="h-9 rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-700 focus:border-emerald-600 focus:outline-none"
                    >
                        <option value="">Semua Posisi</option>
                        {#each positions as pos}
                            <option value={pos}>{pos}</option>
                        {/each}
                    </select>

                    <select
                        bind:value={status}
                        onchange={() => applyFilters(1)}
                        class="h-9 rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-700 focus:border-emerald-600 focus:outline-none"
                    >
                        <option value="all">Semua Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>

                    {#if q || branchId || position || (status && status !== "active")}
                        <Button variant="outline" size="md" onclick={resetFilters}>
                            Reset
                        </Button>
                    {/if}
                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500">
                        <tr>
                            <th class="px-4 py-3">Nama / Username</th>
                            <th class="px-4 py-3">Employee ID</th>
                            <th class="px-4 py-3">Cabang</th>
                            <th class="px-4 py-3">Posisi</th>
                            <th class="px-4 py-3">No. HP / Email</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        {#if users.data.length === 0}
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center text-sm text-zinc-500">
                                    Tidak ada data user ditemukan.
                                </td>
                            </tr>
                        {:else}
                            {#each users.data as row (row.id)}
                                <tr class="transition-colors hover:bg-zinc-50/70">
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-zinc-950">{row.fullname || "-"}</div>
                                        <div class="text-xs text-zinc-500">@{row.username || "-"}</div>
                                    </td>
                                    <td class="px-4 py-3 text-xs tabular-nums text-zinc-700">
                                        {row.employee_id || "-"}
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm text-zinc-900">{row.branch_name}</div>
                                        <div class="text-xs text-zinc-400">{row.branch_code}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <Badge variant="outline">{row.position || "-"}</Badge>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-zinc-600">
                                        <div>{row.mobile_number || "-"}</div>
                                        <div class="text-zinc-400">{row.email || "-"}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <Badge variant={row.status === "active" ? "success" : "danger"}>
                                            {row.status || "-"}
                                        </Badge>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onclick={() => router.visit(`/web/users/${row.id}`)}
                                        >
                                            Detail
                                        </Button>
                                    </td>
                                </tr>
                            {/each}
                        {/if}
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            {#if users.last_page > 1}
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 px-4 py-3 text-xs text-zinc-500">
                    <div>
                        Menampilkan {users.from ?? 0}–{users.to ?? 0} dari {users.total ?? 0} user
                    </div>
                    <div class="flex flex-wrap gap-1">
                        {#each users.links as link}
                            <button
                                type="button"
                                disabled={!link.url}
                                onclick={() => goToUrl(link.url)}
                                class="rounded-md border px-2.5 py-1 text-xs font-medium transition-colors {link.active
                                    ? 'border-emerald-700 bg-emerald-700 text-white'
                                    : 'border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'} disabled:opacity-40"
                            >
                                {@html link.label}
                            </button>
                        {/each}
                    </div>
                </div>
            {/if}
        </Card>
    </div>
</SidebarLayout>
