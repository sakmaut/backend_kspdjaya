<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";
    import Badge from "../../Components/Badge.svelte";
    import Select from "../../Components/Select.svelte";
    import DataTable from "../../Components/DataTable.svelte";

    let {
        credits,
        stats = { total: 0, active: 0, inactive: 0 },
        filters = { q: "", status: "", type: "" },
        authUser = "",
    } = $props();

    let q = $state(untrack(() => filters.q ?? ""));
    let status = $state(untrack(() => filters.status || "A"));
    let type = $state(untrack(() => filters.type ?? ""));
    let debounceTimer = null;

    const columns = [
        { key: "no", label: "No", class: "w-12" },
        { key: "contract", label: "No. Kontrak" },
        { key: "customer", label: "Debitur" },
        { key: "branch", label: "Cabang" },
        { key: "type", label: "Tipe & Tenor" },
        { key: "principal", label: "Pokok", align: "right" },
        { key: "installment", label: "Angsuran", align: "right" },
        { key: "period", label: "Periode" },
        { key: "status", label: "Status" },
        { key: "action", label: "Aksi", align: "right" },
    ];

    function applyFilters(page = 1) {
        router.get(
            "/credits",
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
        status = "A";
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

<SidebarLayout {authUser}>
    <div class="space-y-6">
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

        <!-- Unified DataTable -->
        <DataTable
            {columns}
            items={credits.data || []}
            emptyText="Tidak ada data credit yang ditemukan."
            onRowClick={(row) => router.visit(`/credits/${row.id}`)}
        >
            {#snippet toolbar()}
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative flex-1 sm:max-w-sm">
                        <input
                            type="text"
                            bind:value={q}
                            oninput={onSearchInput}
                            placeholder="Cari no. kontrak (persis)..."
                            class="w-full h-9 rounded-full border border-zinc-200 bg-white px-4 text-xs text-zinc-800 placeholder:text-zinc-400 focus:outline-none focus:border-emerald-600"
                        />
                    </div>

                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
                        <Select
                            bind:value={status}
                            onchange={() => applyFilters(1)}
                            wrapperClass="w-full sm:w-auto"
                        >
                            <option value="all">Semua Status</option>
                            <option value="A">Aktif (A)</option>
                            <option value="D">Batal (D)</option>
                            <option value="C">Cancel (C)</option>
                        </Select>

                        <Select
                            bind:value={type}
                            onchange={() => applyFilters(1)}
                            wrapperClass="w-full sm:w-auto"
                        >
                            <option value="">Semua Tipe</option>
                            <option value="bulanan">Bulanan</option>
                            <option value="musiman">Musiman</option>
                            <option value="bunga_menurun">Bunga Menurun</option>
                        </Select>

                        {#if q || (status && status !== "A") || type}
                            <Button
                                variant="outline"
                                size="sm"
                                class="col-span-2 sm:col-span-1"
                                onclick={resetFilters}
                            >
                                Reset
                            </Button>
                        {/if}
                    </div>
                </div>
            {/snippet}

            {#snippet mobileRow(item)}
                {@const badge = statusBadge(item.status, item.status_rec)}
                <div class="space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-xs font-bold text-emerald-700 tabular-nums">{item.loan_number || "-"}</div>
                            <div class="text-sm font-semibold text-zinc-900 mt-0.5">{item.customer_name}</div>
                            <div class="text-[11px] text-zinc-500">{item.branch_name}</div>
                        </div>
                        <Badge variant={badge.variant}>{badge.label}</Badge>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                        <div>
                            <div class="text-[10px] text-zinc-400">Pokok</div>
                            <div class="font-semibold text-zinc-900">{formatIDR(item.principal)}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Angsuran</div>
                            <div class="font-medium text-zinc-800">{formatIDR(item.installment)}</div>
                        </div>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-zinc-100 text-[11px] text-zinc-400">
                        <span class="capitalize">{typeLabel(item.credit_type)} · {item.period ?? "-"} bln</span>
                        <span class="font-semibold text-emerald-700">Lihat Detail →</span>
                    </div>
                </div>
            {/snippet}

            {#snippet row(item, i)}
                {@const badge = statusBadge(item.status, item.status_rec)}
                <td class="px-4 py-3.5 align-top font-medium tabular-nums text-zinc-500">
                    {(credits.from ?? 1) + i}
                </td>
                <td class="px-4 py-3.5 align-top">
                    <div class="font-semibold text-emerald-700 tabular-nums">
                        {item.loan_number || "-"}
                    </div>
                    <div class="text-[11px] text-zinc-500 tabular-nums">
                        {item.order_number || "-"}
                    </div>
                </td>
                <td class="px-4 py-3.5 align-top">
                    <div class="font-medium text-zinc-900">
                        {item.customer_name}
                    </div>
                    <div class="text-[11px] text-zinc-500 tabular-nums">
                        {item.cust_code || "-"}
                    </div>
                </td>
                <td class="px-4 py-3.5 align-top text-zinc-700">
                    {item.branch_name}
                </td>
                <td class="px-4 py-3.5 align-top">
                    <Badge variant="default" class="rounded-md capitalize">
                        {typeLabel(item.credit_type)}
                    </Badge>
                    <div class="mt-1 text-[11px] text-zinc-500 tabular-nums">
                        {item.period ?? "-"} bln · {item.installment_count ?? "-"}x
                    </div>
                </td>
                <td class="px-4 py-3.5 align-top text-right font-semibold tabular-nums text-zinc-900">
                    {formatIDR(item.principal)}
                </td>
                <td class="px-4 py-3.5 align-top text-right tabular-nums text-zinc-700">
                    {formatIDR(item.installment)}
                </td>
                <td class="px-4 py-3.5 align-top text-[11px] text-zinc-600 tabular-nums">
                    <div>{formatDate(item.entry_date)}</div>
                    <div class="text-zinc-400">s/d {formatDate(item.end_date)}</div>
                </td>
                <td class="px-4 py-3.5 align-top">
                    <Badge variant={badge.variant}>
                        {badge.label}
                    </Badge>
                </td>
                <td class="px-4 py-3.5 align-top text-right">
                    <Button
                        variant="outline"
                        size="sm"
                        onclick={(e) => {
                            e.stopPropagation();
                            router.visit(`/credits/${item.id}`);
                        }}
                    >
                        Detail
                    </Button>
                </td>
            {/snippet}

            {#snippet footer()}
                <div class="flex flex-col items-center justify-between gap-3 sm:flex-row">
                    <div>
                        Menampilkan
                        <span class="font-medium text-zinc-900 tabular-nums">{credits.from ?? 0}</span>–<span class="font-medium text-zinc-900 tabular-nums">{credits.to ?? 0}</span>
                        dari
                        <span class="font-medium text-zinc-900 tabular-nums">{credits.total ?? 0}</span>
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
            {/snippet}
        </DataTable>
    </div>
</SidebarLayout>
