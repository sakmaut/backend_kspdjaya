<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import Select from "../../Components/Select.svelte";
    import DataTable from "../../Components/DataTable.svelte";

    let {
        products = [],
        productOptions = ["BULANAN", "MUSIMAN", "BUNGA_MENURUN"],
        feeComponents = [],
        filters = { q: "", status: "" },
        authUser = "",
        flash = { success: null, error: null },
    } = $props();

    let q = $state(untrack(() => filters.q || ""));
    let status = $state(untrack(() => filters.status || ""));
    let debounceTimer = null;

    const productLabels = {
        BULANAN: "Reguler (BULANAN)",
        MUSIMAN: "Musiman (MUSIMAN)",
        BUNGA_MENURUN: "Bunga Menurun (BUNGA_MENURUN)",
    };

    const columns = [
        { key: "no", label: "No", class: "w-12" },
        { key: "kategori", label: "Product" },
        { key: "ranges_count", label: "Range", align: "center" },
        { key: "tenors_count", label: "Tenor", align: "center" },
        { key: "preview", label: "Rentang Harga" },
        { key: "status", label: "Status" },
        { key: "action", label: "Aksi", align: "right" },
    ];

    let detailModal = $state({ open: false, product: null });
    let expandedFeeKey = $state(null); // `${rIdx}-${sIdx}`

    let formModal = $state({
        open: false,
        mode: "create",
        originalKategori: null,
        nama_product: "BULANAN",
        is_active: true,
        ranges: [],
        saving: false,
        errors: [],
    });

    function defaultScheme(kategori) {
        return {
            period: kategori === "MUSIMAN" ? 3 : 0,
            tenor_input: kategori === "MUSIMAN" ? 12 : 6,
            bunga: 1.5,
            fees: [],
        };
    }

    function defaultRange(kategori) {
        return {
            min_nominal: 1000000,
            max_nominal: 5000000,
            schemes: [defaultScheme(kategori)],
        };
    }

    function formatThousands(val) {
        const num = Number(val || 0);
        if (!Number.isFinite(num) || num === 0) return "0";
        return Math.trunc(num).toLocaleString("id-ID");
    }

    function parseThousands(raw) {
        const digits = String(raw || "").replace(/\D/g, "");
        return digits === "" ? 0 : Number(digits);
    }

    function formatBunga(val) {
        const num = Number(val ?? 0);
        if (!Number.isFinite(num)) return "0";
        return String(parseFloat(num.toFixed(6)));
    }

    function applyFilters() {
        router.get(
            "/web/master-products",
            {
                q: q.trim() || undefined,
                status: status || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    }

    function onSearchInput() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(applyFilters, 300);
    }

    function openCreateModal() {
        expandedFeeKey = null;
        formModal = {
            open: true,
            mode: "create",
            originalKategori: null,
            nama_product: "BULANAN",
            is_active: true,
            ranges: [defaultRange("BULANAN")],
            saving: false,
            errors: [],
        };
    }

    function openEditModal(product) {
        const kategori = product.kategori;
        expandedFeeKey = null;
        const mappedRanges = (product.ranges || []).map((r) => ({
            min_nominal: Number(r.min_nominal || 0),
            max_nominal: Number(r.max_nominal || 0),
            schemes: (r.schemes || []).map((s) => ({
                period: kategori === "MUSIMAN" ? Number(s.period || 3) : 0,
                tenor_input: Number(s.tenor_input || 6),
                bunga: Number(s.bunga || 0),
                fees: (s.fees || []).map((f) => ({
                    fee_component_id: f.fee_component_id,
                    nominal: Number(f.nominal || 0),
                })),
            })),
        }));

        formModal = {
            open: true,
            mode: "edit",
            originalKategori: kategori,
            nama_product: kategori,
            is_active: mappedRanges.length > 0 ? Boolean(product.is_active) : true,
            ranges: mappedRanges.length > 0 ? mappedRanges : [defaultRange(kategori)],
            saving: false,
            errors: [],
        };
    }

    function onProductChange() {
        const kat = formModal.nama_product;
        formModal.ranges = formModal.ranges.map((r) => ({
            ...r,
            schemes: r.schemes.map((s) => ({
                ...s,
                period: kat === "MUSIMAN" ? (Number(s.period) > 0 ? Number(s.period) : 3) : 0,
            })),
        }));
    }

    function addRange() {
        const last = formModal.ranges[formModal.ranges.length - 1];
        const nextMin = last ? Number(last.max_nominal || 0) + 1 : 1000000;
        const nextMax = nextMin + 5000000;
        formModal.ranges = [
            ...formModal.ranges,
            {
                min_nominal: nextMin,
                max_nominal: nextMax,
                schemes: [defaultScheme(formModal.nama_product)],
            },
        ];
    }

    function removeRange(rIdx) {
        if (formModal.ranges.length <= 1) return;
        formModal.ranges = formModal.ranges.filter((_, idx) => idx !== rIdx);
    }

    function addTenor(rIdx) {
        const target = formModal.ranges[rIdx];
        target.schemes = [...target.schemes, defaultScheme(formModal.nama_product)];
        formModal.ranges = [...formModal.ranges];
    }

    function removeTenor(rIdx, sIdx) {
        const target = formModal.ranges[rIdx];
        if (target.schemes.length <= 1) return;
        target.schemes = target.schemes.filter((_, idx) => idx !== sIdx);
        formModal.ranges = [...formModal.ranges];
    }

    function toggleFeePanel(rIdx, sIdx) {
        const key = `${rIdx}-${sIdx}`;
        expandedFeeKey = expandedFeeKey === key ? null : key;
    }

    function addFee(rIdx, sIdx) {
        const scheme = formModal.ranges[rIdx].schemes[sIdx];
        const usedIds = new Set((scheme.fees || []).map((f) => f.fee_component_id));
        const available = feeComponents.find((c) => !usedIds.has(c.id)) || feeComponents[0];
        if (!available) return;

        scheme.fees = [
            ...(scheme.fees || []),
            { fee_component_id: available.id, nominal: 0 },
        ];
        formModal.ranges = [...formModal.ranges];
        expandedFeeKey = `${rIdx}-${sIdx}`;
    }

    function removeFee(rIdx, sIdx, fIdx) {
        const scheme = formModal.ranges[rIdx].schemes[sIdx];
        scheme.fees = scheme.fees.filter((_, idx) => idx !== fIdx);
        formModal.ranges = [...formModal.ranges];
    }

    function totalFeesNominal(fees) {
        return (fees || []).reduce((sum, f) => sum + Number(f.nominal || 0), 0);
    }

    function calcTenorDb(kategori, tenorInput, period) {
        const t = Number(tenorInput);
        if (!Number.isInteger(t) || t <= 0) return null;

        if (kategori === "MUSIMAN") {
            const p = Number(period);
            if (!Number.isInteger(p) || p <= 0 || t % p !== 0) return null;
            return t / p;
        }
        if (kategori === "BUNGA_MENURUN") {
            return t - 1 > 0 ? t - 1 : null;
        }
        return t;
    }

    function validateFormClient() {
        const errs = [];
        const kat = formModal.nama_product;

        if (!productOptions.includes(kat)) {
            errs.push("Nama Product tidak valid.");
        }
        if (!formModal.ranges || formModal.ranges.length === 0) {
            errs.push("Minimal 1 range harga.");
            return errs;
        }

        const checkedRanges = [];
        formModal.ranges.forEach((r, rIdx) => {
            const label = `Range #${rIdx + 1}`;
            const min = Number(r.min_nominal);
            const max = Number(r.max_nominal);

            if (Number.isNaN(min) || Number.isNaN(max) || min < 0 || max <= min) {
                errs.push(`${label}: Min harga harus lebih kecil dari max harga.`);
            } else {
                checkedRanges.forEach((prev, pIdx) => {
                    if (min <= prev.max && prev.min <= max) {
                        errs.push(`${label} overlap dengan Range #${pIdx + 1}.`);
                    }
                });
                checkedRanges.push({ min, max });
            }

            if (!r.schemes || r.schemes.length === 0) {
                errs.push(`${label}: Minimal 1 tenor.`);
                return;
            }

            const seen = new Set();
            r.schemes.forEach((s, sIdx) => {
                const t = Number(s.tenor_input);
                const p = kat === "MUSIMAN" ? Number(s.period) : 0;
                const rowLabel = `${label} Baris #${sIdx + 1}`;

                if (!Number.isInteger(t) || t <= 0) {
                    errs.push(`${rowLabel}: Tenor harus > 0.`);
                    return;
                }
                if (kat === "MUSIMAN") {
                    if (!Number.isInteger(p) || p <= 0) {
                        errs.push(`${rowLabel}: Periode harus > 0.`);
                        return;
                    }
                    if (t % p !== 0) {
                        errs.push(`${rowLabel}: Tenor ${t} harus habis dibagi periode ${p}.`);
                    }
                } else if (kat === "BUNGA_MENURUN" && t - 1 <= 0) {
                    errs.push(`${rowLabel}: Tenor minimal 2 bulan untuk Bunga Menurun.`);
                }

                const key = `${p}:${t}`;
                if (seen.has(key)) {
                    errs.push(`${rowLabel}: Duplikasi konfigurasi tenor.`);
                }
                seen.add(key);

                if (Number.isNaN(Number(s.bunga)) || Number(s.bunga) < 0) {
                    errs.push(`${rowLabel}: Bunga tidak boleh negatif.`);
                }

                const seenFees = new Set();
                (s.fees || []).forEach((f) => {
                    if (seenFees.has(f.fee_component_id)) {
                        errs.push(`${rowLabel}: Komponen biaya tidak boleh duplikat.`);
                    }
                    seenFees.add(f.fee_component_id);
                });
            });
        });

        return errs;
    }

    function submitForm(e) {
        e.preventDefault();
        const clientErrors = validateFormClient();
        if (clientErrors.length > 0) {
            formModal.errors = clientErrors;
            return;
        }

        formModal.errors = [];
        formModal.saving = true;

        const payload = {
            nama_product: formModal.nama_product,
            is_active: formModal.is_active,
            ranges: formModal.ranges.map((r) => ({
                min_nominal: Number(r.min_nominal),
                max_nominal: Number(r.max_nominal),
                schemes: r.schemes.map((s) => ({
                    period: formModal.nama_product === "MUSIMAN" ? Number(s.period) : 0,
                    tenor_input: Number(s.tenor_input),
                    bunga: Number(Number(s.bunga).toFixed(6)),
                    fees: (s.fees || []).map((f) => ({
                        fee_component_id: f.fee_component_id,
                        nominal: Number(f.nominal || 0),
                    })),
                })),
            })),
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                formModal.open = false;
            },
            onError: (serverErrors) => {
                const flat = Object.values(serverErrors || {}).flatMap((v) =>
                    Array.isArray(v) ? v : [v]
                );
                formModal.errors = flat.filter(Boolean);
            },
            onFinish: () => {
                formModal.saving = false;
            },
        };

        if (formModal.mode === "create") {
            router.post("/web/master-products", payload, options);
        } else {
            router.put(`/web/master-products/${encodeURIComponent(formModal.originalKategori)}`, payload, options);
        }
    }

    function deleteProduct(product) {
        if (!confirm(`Hapus Master Product "${product.kategori}"?`)) {
            return;
        }
        router.delete(`/web/master-products/${encodeURIComponent(product.kategori)}`, {
            preserveScroll: true,
        });
    }

    function formatIDR(val) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            maximumFractionDigits: 0,
        }).format(Number(val || 0));
    }
</script>

<svelte:head>
    <title>Master Product - KSP Djaya</title>
</svelte:head>

<SidebarLayout {authUser}>
    <div class="space-y-4">
        <!-- Compact Header -->
        <div class="flex items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-bold tracking-tight text-zinc-950">Master Product</h1>
                <p class="text-xs text-zinc-500">Konfigurasi range harga, tenor, bunga, dan parameter biaya per product.</p>
            </div>
            <Button variant="default" size="icon" title="Tambah Master Product" onclick={openCreateModal}>
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
            </Button>
        </div>

        {#if flash?.success}
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-800">
                {flash.success}
            </div>
        {/if}
        {#if flash?.error}
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800">
                {flash.error}
            </div>
        {/if}

        <DataTable
            {columns}
            items={products}
            keyField="kategori"
            emptyText="Belum ada data Master Product."
            onRowClick={(item) => (detailModal = { open: true, product: item })}
        >
            {#snippet toolbar()}
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <input
                        type="text"
                        bind:value={q}
                        oninput={onSearchInput}
                        placeholder="Cari product..."
                        class="w-full sm:max-w-xs h-8 rounded-full border border-zinc-200 bg-white px-3.5 text-xs text-zinc-800 placeholder:text-zinc-400 focus:outline-none focus:border-emerald-600"
                    />
                    <Select bind:value={status} onchange={applyFilters}>
                        <option value="">Semua Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </Select>
                </div>
            {/snippet}

            {#snippet mobileRow(item)}
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <div class="text-xs font-bold text-emerald-700">{productLabels[item.kategori] || item.kategori}</div>
                        <div class="text-[11px] text-zinc-500 mt-0.5">
                            {item.ranges_count} Range · {item.tenors_count} Tenor
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <Badge variant={item.is_active ? "success" : "danger"}>
                            {item.is_active ? "Active" : "Inactive"}
                        </Badge>
                        <Button
                            variant="outline"
                            size="icon"
                            title="Edit Product"
                            onclick={(e) => {
                                e.stopPropagation();
                                openEditModal(item);
                            }}
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </Button>
                        <Button
                            variant="destructive"
                            size="icon"
                            title="Hapus Product"
                            onclick={(e) => {
                                e.stopPropagation();
                                deleteProduct(item);
                            }}
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </Button>
                    </div>
                </div>
            {/snippet}

            {#snippet row(item, i)}
                <td class="px-4 py-3 font-medium tabular-nums text-zinc-500">{i + 1}</td>
                <td class="px-4 py-3 font-bold text-emerald-700">{productLabels[item.kategori] || item.kategori}</td>
                <td class="px-4 py-3 text-center font-semibold tabular-nums text-zinc-800">{item.ranges_count}</td>
                <td class="px-4 py-3 text-center font-semibold tabular-nums text-zinc-800">{item.tenors_count}</td>
                <td class="px-4 py-3 text-xs text-zinc-600 tabular-nums">
                    {#if (item.ranges?.length || 0) > 0}
                        {formatIDR(item.ranges[0].min_nominal)} – {formatIDR(item.ranges[item.ranges.length - 1].max_nominal)}
                    {:else}
                        -
                    {/if}
                </td>
                <td class="px-4 py-3">
                    <Badge variant={item.is_active ? "success" : "danger"}>
                        {item.is_active ? "Active" : "Inactive"}
                    </Badge>
                </td>
                <td class="px-4 py-3 text-right">
                    <div class="inline-flex items-center gap-1.5">
                        <Button
                            variant="outline"
                            size="icon"
                            title="Lihat Detail"
                            onclick={(e) => {
                                e.stopPropagation();
                                detailModal = { open: true, product: item };
                            }}
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            title="Edit Product"
                            onclick={(e) => {
                                e.stopPropagation();
                                openEditModal(item);
                            }}
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </Button>
                        <Button
                            variant="destructive"
                            size="icon"
                            title="Hapus Product"
                            onclick={(e) => {
                                e.stopPropagation();
                                deleteProduct(item);
                            }}
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </Button>
                    </div>
                </td>
            {/snippet}
        </DataTable>
    </div>
</SidebarLayout>

<!-- Compact Detail Modal -->
{#if detailModal.open && detailModal.product}
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-3 overflow-y-auto">
        <Card class="w-full max-w-3xl max-h-[88vh] overflow-y-auto p-4 sm:p-5 space-y-3">
            <div class="flex items-center justify-between border-b border-zinc-100 pb-2.5">
                <h2 class="text-sm font-bold text-zinc-900">
                    {productLabels[detailModal.product.kategori] || detailModal.product.kategori}
                </h2>
                <div class="flex items-center gap-1.5">
                    <Button
                        variant="outline"
                        size="icon"
                        title="Edit Product"
                        onclick={() => {
                            const prod = detailModal.product;
                            detailModal = { open: false, product: null };
                            openEditModal(prod);
                        }}
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </Button>
                    <Button variant="ghost" size="icon" title="Tutup" onclick={() => (detailModal = { open: false, product: null })}>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </Button>
                </div>
            </div>

            <div class="divide-y divide-zinc-200 border border-zinc-200 rounded-xl overflow-hidden">
                {#each detailModal.product.ranges || [] as r}
                    <div>
                        <div class="bg-zinc-50 px-3 py-2 text-xs font-semibold text-zinc-800 border-b border-zinc-100">
                            {formatIDR(r.min_nominal)} – {formatIDR(r.max_nominal)}
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="text-[10px] uppercase text-zinc-400 border-b border-zinc-100">
                                    <tr>
                                        {#if detailModal.product.kategori === "MUSIMAN"}
                                            <th class="px-3 py-1.5">Periode</th>
                                        {/if}
                                        <th class="px-3 py-1.5">Tenor Input</th>
                                        <th class="px-3 py-1.5">Tenor DB</th>
                                        <th class="px-3 py-1.5">Bunga</th>
                                        <th class="px-3 py-1.5">Parameter Biaya</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100">
                                    {#each r.schemes || [] as s}
                                        <tr>
                                            {#if detailModal.product.kategori === "MUSIMAN"}
                                                <td class="px-3 py-2 tabular-nums">{s.period} bln</td>
                                            {/if}
                                            <td class="px-3 py-2 tabular-nums">{s.tenor_input} bln</td>
                                            <td class="px-3 py-2 font-semibold tabular-nums text-emerald-700">{s.tenor_db}</td>
                                            <td class="px-3 py-2 font-semibold tabular-nums">{formatBunga(s.bunga)}%</td>
                                            <td class="px-3 py-2">
                                                {#if (s.fees?.length || 0) > 0}
                                                    <div class="flex flex-wrap gap-1">
                                                        {#each s.fees as f}
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-zinc-100 text-[10px] text-zinc-700">
                                                                {f.kode}: {formatIDR(f.nominal)}
                                                            </span>
                                                        {/each}
                                                    </div>
                                                {:else}
                                                    <span class="text-zinc-400">-</span>
                                                {/if}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    </div>
                {/each}
            </div>
        </Card>
    </div>
{/if}

<!-- Compact Dynamic Create / Edit Modal -->
{#if formModal.open}
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-3 overflow-y-auto">
        <Card class="w-full max-w-4xl max-h-[90vh] overflow-y-auto p-4 sm:p-5">
            <div class="flex items-center justify-between border-b border-zinc-100 pb-2.5 mb-3">
                <h2 class="text-sm font-bold text-zinc-900">
                    {formModal.mode === "create" ? "Tambah Master Product" : `Edit Product: ${formModal.originalKategori}`}
                </h2>
                <Button variant="ghost" size="icon" title="Tutup" onclick={() => (formModal.open = false)}>
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </Button>
            </div>

            {#if formModal.errors.length > 0}
                <div class="mb-3 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 space-y-0.5">
                    {#each formModal.errors as err}
                        <div>• {err}</div>
                    {/each}
                </div>
            {/if}

            <form onsubmit={submitForm} class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div class="sm:col-span-2">
                        <label for="mp-name" class="block text-[10px] font-semibold uppercase text-zinc-500 mb-1">
                            Nama Product
                        </label>
                        <Select
                            id="mp-name"
                            bind:value={formModal.nama_product}
                            onchange={onProductChange}
                            disabled={formModal.mode === "edit"}
                            wrapperClass="w-full"
                        >
                            {#each productOptions as opt}
                                <option value={opt}>{productLabels[opt] || opt}</option>
                            {/each}
                        </Select>
                    </div>
                    <div>
                        <label for="mp-active" class="block text-[10px] font-semibold uppercase text-zinc-500 mb-1">
                            Status
                        </label>
                        <Select
                            id="mp-active"
                            value={formModal.is_active ? "1" : "0"}
                            onchange={(e) => (formModal.is_active = e.target.value === "1")}
                            wrapperClass="w-full"
                        >
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </Select>
                    </div>
                </div>

                <!-- Compact Price Ranges List -->
                <div class="divide-y divide-zinc-200 border border-zinc-200 rounded-xl overflow-hidden bg-white">
                    {#each formModal.ranges as range, rIdx}
                        {@const rangeInvalid = Number(range.max_nominal) <= Number(range.min_nominal)}
                        <div class="p-3 space-y-2.5">
                            <!-- Inline Range Harga Header (Ribuan formatted, integer bebas tanpa step) -->
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-[11px] font-bold text-zinc-700 w-16">Range #{rIdx + 1}</span>
                                <input
                                    type="text"
                                    inputmode="numeric"
                                    value={formatThousands(range.min_nominal)}
                                    oninput={(e) => {
                                        const val = parseThousands(e.target.value);
                                        range.min_nominal = val;
                                        e.target.value = formatThousands(val);
                                    }}
                                    placeholder="Min Harga"
                                    title="Minimum Harga (Rp)"
                                    required
                                    class="flex-1 min-w-[115px] h-8 rounded-full border border-zinc-200 px-3 text-xs tabular-nums focus:outline-none focus:border-emerald-600"
                                />
                                <span class="text-xs text-zinc-400">–</span>
                                <input
                                    type="text"
                                    inputmode="numeric"
                                    value={formatThousands(range.max_nominal)}
                                    oninput={(e) => {
                                        const val = parseThousands(e.target.value);
                                        range.max_nominal = val;
                                        e.target.value = formatThousands(val);
                                    }}
                                    placeholder="Max Harga"
                                    title="Maximum Harga (Rp)"
                                    required
                                    class="flex-1 min-w-[115px] h-8 rounded-full border {rangeInvalid ? 'border-red-400' : 'border-zinc-200'} px-3 text-xs tabular-nums focus:outline-none focus:border-emerald-600"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    title="Tambah Tenor"
                                    onclick={() => addTenor(rIdx)}
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                                    </svg>
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="icon"
                                    title="Hapus Range Harga"
                                    disabled={formModal.ranges.length <= 1}
                                    onclick={() => removeRange(rIdx)}
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </Button>
                            </div>

                            <!-- Compact Dynamic Tenor Rows -->
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="text-[10px] uppercase text-zinc-400 border-b border-zinc-100">
                                        <tr>
                                            {#if formModal.nama_product === "MUSIMAN"}
                                                <th class="py-1.5 pr-2">Periode (Bln)</th>
                                            {/if}
                                            <th class="py-1.5 pr-2">Tenor (Bln)</th>
                                            {#if formModal.nama_product === "MUSIMAN" || formModal.nama_product === "BUNGA_MENURUN"}
                                                <th class="py-1.5 pr-2">Hasil Tenor DB</th>
                                            {/if}
                                            <th class="py-1.5 pr-2">Bunga (%)</th>
                                            <th class="py-1.5 pr-2">Parameter Biaya</th>
                                            <th class="py-1.5 text-right w-10"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-zinc-50">
                                        {#each range.schemes as scheme, sIdx}
                                            {@const tenorDb = calcTenorDb(formModal.nama_product, scheme.tenor_input, scheme.period)}
                                            {@const feeOpen = expandedFeeKey === `${rIdx}-${sIdx}`}
                                            {@const totalFee = totalFeesNominal(scheme.fees)}
                                            <tr>
                                                {#if formModal.nama_product === "MUSIMAN"}
                                                    <td class="py-1.5 pr-2">
                                                        <input
                                                            type="number"
                                                            min="1"
                                                            bind:value={scheme.period}
                                                            title="Periode (Bulan)"
                                                            class="w-20 h-8 rounded-full border border-zinc-200 px-3 text-xs tabular-nums focus:outline-none focus:border-emerald-600"
                                                        />
                                                    </td>
                                                {/if}
                                                <td class="py-1.5 pr-2">
                                                    <div class="flex items-center gap-1.5">
                                                        <input
                                                            type="number"
                                                            min="1"
                                                            bind:value={scheme.tenor_input}
                                                            title="Tenor (Bulan)"
                                                            class="w-20 h-8 rounded-full border {tenorDb === null ? 'border-red-400' : 'border-zinc-200'} px-3 text-xs tabular-nums focus:outline-none focus:border-emerald-600"
                                                        />
                                                        {#if formModal.nama_product === "BUNGA_MENURUN"}
                                                            <span
                                                                title="Pengurangan statis -1"
                                                                class="inline-flex h-7 items-center px-2 rounded-full bg-zinc-100 text-[11px] font-bold text-zinc-600 select-none"
                                                            >
                                                                -1
                                                            </span>
                                                        {/if}
                                                    </div>
                                                </td>
                                                {#if formModal.nama_product === "MUSIMAN" || formModal.nama_product === "BUNGA_MENURUN"}
                                                    <td class="py-1.5 pr-2">
                                                        {#if tenorDb !== null}
                                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold tabular-nums">
                                                                = {tenorDb}
                                                            </span>
                                                        {:else}
                                                            <span class="text-[10px] font-semibold text-red-600">Invalid</span>
                                                        {/if}
                                                    </td>
                                                {/if}
                                                <td class="py-1.5 pr-2">
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="0.000001"
                                                        bind:value={scheme.bunga}
                                                        title="Persentase Bunga (hingga 6 desimal)"
                                                        class="w-28 h-8 rounded-full border border-zinc-200 px-3 text-xs tabular-nums focus:outline-none focus:border-emerald-600"
                                                    />
                                                </td>
                                                <td class="py-1.5 pr-2">
                                                    <div class="flex items-center gap-1.5">
                                                        <button
                                                            type="button"
                                                            onclick={() => toggleFeePanel(rIdx, sIdx)}
                                                            title="Atur Parameter Biaya"
                                                            class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full border text-[11px] font-medium transition-colors {(scheme.fees?.length || 0) > 0
                                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                                : 'border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50'}"
                                                        >
                                                            <span>Biaya ({scheme.fees?.length || 0})</span>
                                                            {#if totalFee > 0}
                                                                <span class="font-semibold">· {formatIDR(totalFee)}</span>
                                                            {/if}
                                                        </button>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            title="Tambah Parameter Biaya"
                                                            onclick={() => addFee(rIdx, sIdx)}
                                                        >
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                                                            </svg>
                                                        </Button>
                                                    </div>
                                                </td>
                                                <td class="py-1.5 text-right">
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="icon"
                                                        title="Hapus Tenor"
                                                        disabled={range.schemes.length <= 1}
                                                        onclick={() => removeTenor(rIdx, sIdx)}
                                                    >
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                    </Button>
                                                </td>
                                            </tr>

                                            {#if feeOpen}
                                                <tr class="bg-zinc-50/70">
                                                    <td colspan="6" class="px-3 py-2">
                                                        <div class="space-y-1.5">
                                                            {#if (scheme.fees?.length || 0) === 0}
                                                                <div class="text-[11px] text-zinc-400">Belum ada parameter biaya. Klik tombol + untuk menambahkan.</div>
                                                            {:else}
                                                                {#each scheme.fees as fee, fIdx}
                                                                    <div class="flex flex-wrap items-center gap-2">
                                                                        <Select bind:value={fee.fee_component_id} wrapperClass="min-w-[180px] flex-1">
                                                                            {#each feeComponents as fc}
                                                                                <option value={fc.id}>{fc.kode} ({fc.nama})</option>
                                                                            {/each}
                                                                        </Select>
                                                                        <input
                                                                            type="text"
                                                                            inputmode="numeric"
                                                                            value={formatThousands(fee.nominal)}
                                                                            oninput={(e) => {
                                                                                const val = parseThousands(e.target.value);
                                                                                fee.nominal = val;
                                                                                e.target.value = formatThousands(val);
                                                                            }}
                                                                            placeholder="Nominal (Rp)"
                                                                            title="Nominal Biaya (Rp)"
                                                                            class="w-36 h-8 rounded-full border border-zinc-200 bg-white px-3 text-xs tabular-nums focus:outline-none focus:border-emerald-600"
                                                                        />
                                                                        <Button
                                                                            type="button"
                                                                            variant="destructive"
                                                                            size="icon"
                                                                            title="Hapus Komponen Biaya"
                                                                            onclick={() => removeFee(rIdx, sIdx, fIdx)}
                                                                        >
                                                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                            </svg>
                                                                        </Button>
                                                                    </div>
                                                                {/each}
                                                            {/if}
                                                        </div>
                                                    </td>
                                                </tr>
                                            {/if}
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    {/each}
                </div>

                <!-- Icon-only Footer Actions -->
                <div class="flex items-center justify-between pt-2 border-t border-zinc-100">
                    <Button type="button" variant="outline" size="icon" title="Tambah Range Harga" onclick={addRange}>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                    </Button>
                    <div class="flex items-center gap-2">
                        <Button type="button" variant="outline" size="icon" title="Batal" onclick={() => (formModal.open = false)}>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </Button>
                        <Button type="submit" variant="default" size="icon" title="Simpan Master Product" disabled={formModal.saving}>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                        </Button>
                    </div>
                </div>
            </form>
        </Card>
    </div>
{/if}
