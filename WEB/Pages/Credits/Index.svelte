<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Card from "../../Components/Card.svelte";
    import Input from "../../Components/Input.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";

    let {
        credits,
        stats = { total: 0, active: 0, inactive: 0 },
        filters = { q: "", status: "", type: "" },
        authUser = "",
    } = $props();

    let q = $state(untrack(() => filters.q ?? ""));
    let status = $state(untrack(() => filters.status ?? ""));
    let type = $state(untrack(() => filters.type ?? ""));
    let debounceTimer = null;

    function applyFilters(page = 1) {
        router.get(
            "/",
            {
                q: q || undefined,
                status: status || undefined,
                type: type || undefined,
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
        status = "";
        type = "";
        applyFilters(1);
    }

    function goToUrl(url) {
        if (!url) return;
        router.visit(url, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function logout() {
        router.post("/logout");
    }

    function formatIDR(value) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            maximumFractionDigits: 0,
        }).format(Number(value || 0));
    }

    function formatDate(value) {
        if (!value) return "-";
        return String(value).slice(0, 10);
    }

    function statusBadge(st, rec) {
        if (st === "A") {
            return { label: "Aktif", variant: "success" };
        }
        if (rec === "CANCEL" || st === "C" || st === "D") {
            return { label: rec || "Batal", variant: "danger" };
        }
        return { label: st || "-", variant: "default" };
    }

    function typeLabel(t) {
        if (!t) return "-";
        return t.replaceAll("_", " ");
    }
</script>

<div class="min-h-screen bg-zinc-50 text-zinc-950">
    <!-- Top Header -->
    <header class="border-b border-zinc-200 bg-white">
        <div
            class="mx-auto flex items-center justify-between px-4 py-4 sm:px-6 lg:px-8"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex h-9 w-9 items-center justify-center rounded-lg bg-zinc-900 text-sm font-semibold text-white"
                >
                    KD
                </div>
                <div>
                    <h1
                        class="text-base font-semibold tracking-tight text-zinc-950"
                    >
                        KSP Djaya — Data Credit
                    </h1>
                    <p class="text-xs text-zinc-500">
                        Monitoring kontrak kredit · maks. 10 data per halaman
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                {#if authUser}
                    <Badge variant="outline" class="gap-1.5 rounded-md py-1">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                        ></span>
                        {authUser}
                    </Badge>
                {/if}
                <Button variant="outline" size="sm" onclick={logout}>
                    Keluar
                </Button>
            </div>
        </div>
    </header>

    <main class="mx-auto space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <!-- Stats Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">Total Credit</p>
                <p
                    class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums text-zinc-950"
                >
                    {stats.total.toLocaleString("id-ID")}
                </p>
            </Card>
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">Kontrak Aktif</p>
                <p
                    class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums text-emerald-600"
                >
                    {stats.active.toLocaleString("id-ID")}
                </p>
            </Card>
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">
                    Non-Aktif / Batal
                </p>
                <p
                    class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums text-zinc-700"
                >
                    {stats.inactive.toLocaleString("id-ID")}
                </p>
            </Card>
        </div>

        <!-- Table Card -->
        <Card>
            <!-- Toolbar -->
            <div
                class="flex flex-col gap-3 border-b border-zinc-200 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="relative flex-1 sm:max-w-sm">
                    <Input
                        type="text"
                        bind:value={q}
                        oninput={onSearchInput}
                        placeholder="Cari no. kontrak, order, kode, atau nama debitur..."
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select
                        bind:value={status}
                        onchange={() => applyFilters(1)}
                        class="h-9 rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-700 focus:border-zinc-900 focus:outline-none"
                    >
                        <option value="">Semua Status</option>
                        <option value="A">Aktif (A)</option>
                        <option value="D">Batal (D)</option>
                        <option value="C">Cancel (C)</option>
                    </select>

                    <select
                        bind:value={type}
                        onchange={() => applyFilters(1)}
                        class="h-9 rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-700 focus:border-zinc-900 focus:outline-none"
                    >
                        <option value="">Semua Tipe</option>
                        <option value="bulanan">Bulanan</option>
                        <option value="musiman">Musiman</option>
                        <option value="bunga_menurun">Bunga Menurun</option>
                    </select>

                    {#if q || status || type}
                        <Button
                            variant="outline"
                            size="md"
                            onclick={resetFilters}
                        >
                            Reset
                        </Button>
                    {/if}
                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500"
                    >
                        <tr>
                            <th class="px-4 py-3">No. Kontrak</th>
                            <th class="px-4 py-3">Debitur</th>
                            <th class="px-4 py-3">Cabang</th>
                            <th class="px-4 py-3">Tipe & Tenor</th>
                            <th class="px-4 py-3 text-right">Pokok</th>
                            <th class="px-4 py-3 text-right">Angsuran</th>
                            <th class="px-4 py-3">Periode</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        {#if credits.data.length === 0}
                            <tr>
                                <td
                                    colspan="9"
                                    class="px-4 py-12 text-center text-sm text-zinc-500"
                                >
                                    Tidak ada data credit yang ditemukan.
                                </td>
                            </tr>
                        {:else}
                            {#each credits.data as row (row.id)}
                                {@const badge = statusBadge(
                                    row.status,
                                    row.status_rec,
                                )}
                                <tr
                                    class="transition-colors hover:bg-zinc-50/70"
                                >
                                    <td class="px-4 py-3 align-top">
                                        <div
                                            class="font-medium text-zinc-950 tabular-nums"
                                        >
                                            {row.loan_number || "-"}
                                        </div>
                                        <div
                                            class="text-xs text-zinc-500 tabular-nums"
                                        >
                                            {row.order_number || "-"}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="font-medium text-zinc-900">
                                            {row.customer_name}
                                        </div>
                                        <div
                                            class="text-xs text-zinc-500 tabular-nums"
                                        >
                                            {row.cust_code || "-"}
                                        </div>
                                    </td>
                                    <td
                                        class="px-4 py-3 align-top text-zinc-700"
                                    >
                                        {row.branch_name}
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <Badge
                                            variant="default"
                                            class="rounded-md capitalize"
                                        >
                                            {typeLabel(row.credit_type)}
                                        </Badge>
                                        <div
                                            class="mt-1 text-xs text-zinc-500 tabular-nums"
                                        >
                                            {row.period ?? "-"} bln · {row.installment_count ??
                                                "-"}x
                                        </div>
                                    </td>
                                    <td
                                        class="px-4 py-3 align-top text-right font-medium tabular-nums text-zinc-900"
                                    >
                                        {formatIDR(row.principal)}
                                    </td>
                                    <td
                                        class="px-4 py-3 align-top text-right tabular-nums text-zinc-700"
                                    >
                                        {formatIDR(row.installment)}
                                    </td>
                                    <td
                                        class="px-4 py-3 align-top text-xs text-zinc-600 tabular-nums"
                                    >
                                        <div>{formatDate(row.entry_date)}</div>
                                        <div class="text-zinc-400">
                                            s/d {formatDate(row.end_date)}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <Badge variant={badge.variant}>
                                            {badge.label}
                                        </Badge>
                                    </td>
                                    <td class="px-4 py-3 align-top text-right">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onclick={() =>
                                                router.visit(
                                                    `/credits/${row.id}`,
                                                )}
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

            <!-- Pagination Footer -->
            <div
                class="flex flex-col items-center justify-between gap-3 border-t border-zinc-200 px-4 py-3 text-xs text-zinc-500 sm:flex-row"
            >
                <div>
                    Menampilkan
                    <span class="font-medium text-zinc-900 tabular-nums">
                        {credits.from ?? 0}
                    </span>–<span
                        class="font-medium text-zinc-900 tabular-nums"
                    >
                        {credits.to ?? 0}
                    </span>
                    dari
                    <span class="font-medium text-zinc-900 tabular-nums">
                        {credits.total ?? 0}
                    </span>
                    data
                </div>

                <div class="flex flex-wrap items-center gap-1">
                    {#each credits.links as link}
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
            </div>
        </Card>
    </main>
</div>
