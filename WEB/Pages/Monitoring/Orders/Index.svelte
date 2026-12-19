<script>
    import { router } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import SidebarLayout from "../../../Components/SidebarLayout.svelte";
    import Card from "../../../Components/Card.svelte";
    import Button from "../../../Components/Button.svelte";

    let {
        authUser = "",
        orders = [],
        pagination = { current_page: 1, last_page: 1, per_page: 15, total: 0, from: 0, to: 0 },
        filterOptions = { branches: [], order_statuses: [], survey_statuses: [] },
        filters = {},
    } = $props();

    let q = $state(untrack(() => filters.q || ""));
    let orderStatus = $state(untrack(() => filters.order_status || ""));
    let surveyStatus = $state(untrack(() => filters.survey_status || ""));
    let branchId = $state(untrack(() => filters.branch_id || ""));
    let dateFrom = $state(untrack(() => filters.date_from || ""));
    let dateTo = $state(untrack(() => filters.date_to || ""));
    let loading = $state(false);
    let debounceTimer;

    function buildParams(page = 1) {
        const params = {};
        if (q.trim()) params.q = q.trim();
        if (orderStatus) params.order_status = orderStatus;
        if (surveyStatus) params.survey_status = surveyStatus;
        if (branchId) params.branch_id = branchId;
        if (dateFrom) params.date_from = dateFrom;
        if (dateTo) params.date_to = dateTo;
        if (page > 1) params.page = page;
        return params;
    }

    function fetchOrders(page = 1) {
        loading = true;
        router.get("/monitoring/orders", buildParams(page), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                loading = false;
            },
        });
    }

    function scheduleSearch() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            fetchOrders(1);
        }, 450);
    }

    function resetFilters() {
        q = "";
        orderStatus = "";
        surveyStatus = "";
        branchId = "";
        dateFrom = "";
        dateTo = "";
        fetchOrders(1);
    }

    function goDetail(orderId) {
        const params = buildParams(pagination.current_page || 1);
        router.get(`/monitoring/orders/${orderId}`, params);
    }

    function formatRupiah(val) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            maximumFractionDigits: 0,
        }).format(Number(val || 0));
    }

    function formatDate(val) {
        if (!val) return "-";
        const d = new Date(val);
        if (Number.isNaN(d.getTime())) return String(val);
        return new Intl.DateTimeFormat("id-ID", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
        }).format(d);
    }

    function statusBadgeClass(status) {
        const s = String(status || "").toUpperCase();
        if (s.includes("TOLAK") || s.includes("REJECT") || s.includes("BATAL") || s.includes("CANCEL")) {
            return "bg-red-50 text-red-700 border-red-200";
        }
        if (s.includes("AKTIF") || s.includes("LUNAS") || s.includes("APPROV") || s.includes("SETUJU")) {
            return "bg-emerald-50 text-emerald-700 border-emerald-200";
        }
        if (s.includes("PENDING") || s.includes("PROSES") || s.includes("WAIT")) {
            return "bg-amber-50 text-amber-700 border-amber-200";
        }
        return "bg-zinc-100 text-zinc-700 border-zinc-200";
    }
</script>

<svelte:head>
    <title>Cek Orders - Monitoring KSP Djaya</title>
</svelte:head>

<SidebarLayout {authUser}>
    <div class="space-y-6 p-2 sm:p-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-zinc-900 tracking-tight">Cek Orders</h1>
                <p class="text-xs text-zinc-500 mt-0.5">
                    Monitoring pengajuan order, progres survei, kelengkapan dokumen, dan riwayat pinjaman customer.
                </p>
            </div>
            <div class="text-xs text-zinc-500">
                Total: <span class="font-semibold text-zinc-800">{pagination.total || 0}</span> order
            </div>
        </div>

        <Card class="overflow-hidden">
            <!-- Simple & Padded Filter Toolbar -->
            <div class="flex flex-col gap-3 border-b border-zinc-100 p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex-1 lg:max-w-sm">
                    <input
                        type="text"
                        bind:value={q}
                        oninput={scheduleSearch}
                        placeholder="Cari No. Order, Nama Customer, atau NIK..."
                        class="w-full h-9 rounded-full border border-zinc-200 bg-white px-4 text-xs text-zinc-800 placeholder:text-zinc-400 focus:outline-none focus:border-emerald-600"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select
                        bind:value={branchId}
                        onchange={() => fetchOrders(1)}
                        class="h-9 rounded-full border border-zinc-200 bg-white px-3.5 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                    >
                        <option value="">Semua Cabang</option>
                        {#each filterOptions.branches || [] as b}
                            <option value={b.id}>{b.name}</option>
                        {/each}
                    </select>

                    <select
                        bind:value={orderStatus}
                        onchange={() => fetchOrders(1)}
                        class="h-9 rounded-full border border-zinc-200 bg-white px-3.5 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                    >
                        <option value="">Semua Status Order</option>
                        {#each filterOptions.order_statuses || [] as st}
                            <option value={st}>{st}</option>
                        {/each}
                    </select>

                    <select
                        bind:value={surveyStatus}
                        onchange={() => fetchOrders(1)}
                        class="h-9 rounded-full border border-zinc-200 bg-white px-3.5 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                    >
                        <option value="">Semua Status Survei</option>
                        {#each filterOptions.survey_statuses || [] as st}
                            <option value={st}>{st}</option>
                        {/each}
                    </select>

                    <input
                        type="date"
                        bind:value={dateFrom}
                        onchange={() => fetchOrders(1)}
                        title="Tanggal Dari"
                        class="h-9 rounded-full border border-zinc-200 bg-white px-3 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                    />

                    <input
                        type="date"
                        bind:value={dateTo}
                        onchange={() => fetchOrders(1)}
                        title="Tanggal Sampai"
                        class="h-9 rounded-full border border-zinc-200 bg-white px-3 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                    />

                    {#if q || branchId || orderStatus || surveyStatus || dateFrom || dateTo}
                        <Button variant="outline" size="sm" onclick={resetFilters}>Reset</Button>
                    {/if}
                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-zinc-100 bg-zinc-50/70 text-[11px] font-semibold uppercase tracking-wider text-zinc-500">
                            <th class="px-4 py-3">Nomor Order</th>
                            <th class="px-4 py-3">Tgl Pengajuan</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">NIK</th>
                            <th class="px-4 py-3">Produk</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                            <th class="px-4 py-3">Cabang</th>
                            <th class="px-4 py-3">Surveyor</th>
                            <th class="px-4 py-3">Status Survei</th>
                            <th class="px-4 py-3">Status Order</th>
                            <th class="px-4 py-3">Diperbarui</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 text-xs">
                        {#if loading}
                            <tr>
                                <td colspan="12" class="px-4 py-8 text-center text-zinc-400">
                                    Memuat data order...
                                </td>
                            </tr>
                        {:else if orders.length === 0}
                            <tr>
                                <td colspan="12" class="px-4 py-10 text-center text-zinc-400">
                                    Tidak ada data order yang sesuai dengan filter.
                                </td>
                            </tr>
                        {:else}
                            {#each orders as item (item.id)}
                                <tr
                                    onclick={() => goDetail(item.id)}
                                    class="hover:bg-emerald-50/40 transition-colors cursor-pointer"
                                >
                                    <td class="px-4 py-3 font-semibold text-emerald-700 hover:underline whitespace-nowrap">
                                        {item.order_number}
                                    </td>
                                    <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">{formatDate(item.submission_date)}</td>
                                    <td class="px-4 py-3 font-medium text-zinc-800">{item.customer_name}</td>
                                    <td class="px-4 py-3 font-mono text-[11px] text-zinc-500 whitespace-nowrap">{item.nik_masked}</td>
                                    <td class="px-4 py-3 text-zinc-600">{item.product_type}</td>
                                    <td class="px-4 py-3 text-right font-medium text-zinc-800 whitespace-nowrap">{formatRupiah(item.submission_amount)}</td>
                                    <td class="px-4 py-3 text-zinc-600">{item.branch_name}</td>
                                    <td class="px-4 py-3 text-zinc-600">{item.surveyor_name}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(item.survey_status)}">
                                            {item.survey_status}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(item.order_status)}">
                                            {item.order_status}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-zinc-500 whitespace-nowrap">{formatDate(item.last_updated)}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onclick={(e) => {
                                                e.stopPropagation();
                                                goDetail(item.id);
                                            }}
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
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3.5 border-t border-zinc-100 text-xs text-zinc-500">
                <div>
                    Menampilkan <span class="font-medium text-zinc-800">{pagination.from || 0}</span> -
                    <span class="font-medium text-zinc-800">{pagination.to || 0}</span> dari
                    <span class="font-medium text-zinc-800">{pagination.total || 0}</span> order
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={pagination.current_page <= 1 || loading}
                        onclick={() => fetchOrders(pagination.current_page - 1)}
                    >
                        Sebelumnya
                    </Button>
                    <span class="px-2 text-zinc-700 font-medium">
                        Hal {pagination.current_page} / {pagination.last_page}
                    </span>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={pagination.current_page >= pagination.last_page || loading}
                        onclick={() => fetchOrders(pagination.current_page + 1)}
                    >
                        Berikutnya
                    </Button>
                </div>
            </div>
        </Card>
    </div>
</SidebarLayout>
