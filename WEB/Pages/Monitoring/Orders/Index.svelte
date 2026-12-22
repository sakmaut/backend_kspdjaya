<script>
    import { page, router, useForm } from "@inertiajs/svelte";
    import { untrack } from "svelte";
    import SidebarLayout from "../../../Components/SidebarLayout.svelte";
    import Button from "../../../Components/Button.svelte";
    import Card from "../../../Components/Card.svelte";
    import Input from "../../../Components/Input.svelte";
    import Select from "../../../Components/Select.svelte";
    import DataTable from "../../../Components/DataTable.svelte";

    let {
        authUser = "",
        orders = [],
        pagination = { current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 },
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

    const columns = [
        { key: "no", label: "No", class: "w-12" },
        { key: "order_number", label: "Nomor Order" },
        { key: "submission_date", label: "Tgl Pengajuan" },
        { key: "customer_name", label: "Customer" },
        { key: "nik", label: "NIK" },
        { key: "product", label: "Produk" },
        { key: "amount", label: "Nominal", align: "right" },
        { key: "branch", label: "Cabang" },
        { key: "surveyor", label: "Surveyor" },
        { key: "survey_status", label: "Status Survei" },
        { key: "order_status", label: "Status Order" },
        { key: "updated", label: "Diperbarui" },
        { key: "action", label: "Aksi", align: "center" },
    ];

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

    let crApiStatus = $derived(page.props.crApiStatus ?? { connected: false, expires_at: null });
    let flash = $derived(page.props.flash ?? {});
    let showApiLoginModal = $state(false);
    const apiLoginForm = useForm({ username: "", password: "" });

    function submitApiLogin(e) {
        e.preventDefault();
        apiLoginForm.post("/web/cr-api/login", {
            onSuccess: () => {
                showApiLoginModal = false;
                apiLoginForm.reset("password");
            },
        });
    }

    function deleteOrder(item, e) {
        e?.stopPropagation();
        if (!confirm(`Hapus order ${item.order_number}?`)) return;
        router.delete(`/monitoring/orders/${item.id}`, { preserveScroll: true });
    }

    function goDetail(orderId) {
        const params = buildParams(pagination.current_page || 1);
        router.get(`/monitoring/orders/${orderId}`, params);
    }

    function goToUrl(url) {
        if (!url) return;
        loading = true;
        router.visit(url, {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                loading = false;
            },
        });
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
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-zinc-900 tracking-tight">Cek Orders</h1>
                <p class="text-xs text-zinc-500 mt-0.5">
                    Monitoring pengajuan order, progres survei, kelengkapan dokumen, dan riwayat pinjaman customer.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onclick={() => (showApiLoginModal = true)}
                    class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors {crApiStatus.connected
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                        : 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100'}"
                >
                    <span class="h-1.5 w-1.5 rounded-full {crApiStatus.connected ? 'bg-emerald-500' : 'bg-amber-500'}"></span>
                    {crApiStatus.connected ? "CR API Terhubung" : "Login CR API"}
                </button>
                <span class="text-xs text-zinc-500">
                    Total: <span class="font-semibold text-zinc-800">{pagination.total || 0}</span> order
                </span>
                <Button size="sm" onclick={() => router.visit("/monitoring/orders/create")}>
                    + Tambah Order
                </Button>
            </div>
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
            items={orders}
            {loading}
            loadingText="Memuat data order..."
            emptyText="Tidak ada data order yang sesuai dengan filter."
            onRowClick={(item) => goDetail(item.id)}
        >
            {#snippet toolbar()}
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex-1 lg:max-w-sm">
                        <input
                            type="text"
                            bind:value={q}
                            oninput={scheduleSearch}
                            placeholder="Cari No. Order, Nama Customer, atau NIK..."
                            class="w-full h-9 rounded-full border border-zinc-200 bg-white px-4 text-xs text-zinc-800 placeholder:text-zinc-400 focus:outline-none focus:border-emerald-600"
                        />
                    </div>

                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
                        <Select
                            bind:value={branchId}
                            onchange={() => fetchOrders(1)}
                            wrapperClass="col-span-2 sm:w-auto"
                        >
                            <option value="">Semua Cabang</option>
                            {#each filterOptions.branches || [] as b}
                                <option value={b.id}>{b.name}</option>
                            {/each}
                        </Select>

                        <Select
                            bind:value={orderStatus}
                            onchange={() => fetchOrders(1)}
                            wrapperClass="w-full sm:w-auto"
                        >
                            <option value="">Semua Status Order</option>
                            {#each filterOptions.order_statuses || [] as st}
                                <option value={st}>{st}</option>
                            {/each}
                        </Select>

                        <Select
                            bind:value={surveyStatus}
                            onchange={() => fetchOrders(1)}
                            wrapperClass="w-full sm:w-auto"
                        >
                            <option value="">Semua Status Survei</option>
                            {#each filterOptions.survey_statuses || [] as st}
                                <option value={st}>{st}</option>
                            {/each}
                        </Select>

                        <input
                            type="date"
                            bind:value={dateFrom}
                            onchange={() => fetchOrders(1)}
                            title="Tanggal Dari"
                            class="h-9 w-full sm:w-auto rounded-full border border-zinc-200 bg-white px-3 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                        />

                        <input
                            type="date"
                            bind:value={dateTo}
                            onchange={() => fetchOrders(1)}
                            title="Tanggal Sampai"
                            class="h-9 w-full sm:w-auto rounded-full border border-zinc-200 bg-white px-3 text-xs text-zinc-700 focus:outline-none focus:border-emerald-600"
                        />

                        {#if q || branchId || orderStatus || surveyStatus || dateFrom || dateTo}
                            <Button variant="outline" size="sm" class="col-span-2 sm:col-span-1" onclick={resetFilters}>Reset</Button>
                        {/if}
                    </div>
                </div>
            {/snippet}

            {#snippet mobileRow(item)}
                <div class="space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-xs font-bold text-emerald-700">{item.order_number}</div>
                            <div class="text-sm font-semibold text-zinc-900 mt-0.5">{item.customer_name}</div>
                            <div class="text-[11px] font-mono text-zinc-500">NIK: {item.nik_masked}</div>
                        </div>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(item.order_status)}">
                            {item.order_status}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                        <div>
                            <div class="text-[10px] text-zinc-400">Nominal</div>
                            <div class="font-semibold text-zinc-800">{formatRupiah(item.submission_amount)}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Cabang</div>
                            <div class="font-medium text-zinc-700">{item.branch_name}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Surveyor</div>
                            <div class="text-zinc-700">{item.surveyor_name}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-zinc-400">Status Survei</div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(item.survey_status)}">
                                {item.survey_status}
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-zinc-100 text-[11px] text-zinc-400">
                        <span>{formatDate(item.submission_date)}</span>
                        <span class="font-semibold text-emerald-700">Lihat Detail →</span>
                    </div>
                </div>
            {/snippet}

            {#snippet row(item, i)}
                <td class="px-4 py-3.5 font-medium tabular-nums text-zinc-500 whitespace-nowrap">
                    {(pagination.from || 1) + i}
                </td>
                <td class="px-4 py-3.5 font-semibold text-emerald-700 hover:underline whitespace-nowrap">
                    {item.order_number}
                </td>
                <td class="px-4 py-3.5 text-zinc-600 whitespace-nowrap">{formatDate(item.submission_date)}</td>
                <td class="px-4 py-3.5 font-medium text-zinc-900">{item.customer_name}</td>
                <td class="px-4 py-3.5 font-mono text-[11px] text-zinc-500 whitespace-nowrap">{item.nik_masked}</td>
                <td class="px-4 py-3.5 text-zinc-600">{item.product_type}</td>
                <td class="px-4 py-3.5 text-right font-semibold tabular-nums text-zinc-900 whitespace-nowrap">{formatRupiah(item.submission_amount)}</td>
                <td class="px-4 py-3.5 text-zinc-600">{item.branch_name}</td>
                <td class="px-4 py-3.5 text-zinc-600">{item.surveyor_name}</td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(item.survey_status)}">
                        {item.survey_status}
                    </span>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(item.order_status)}">
                        {item.order_status}
                    </span>
                </td>
                <td class="px-4 py-3.5 text-zinc-500 whitespace-nowrap">{formatDate(item.last_updated)}</td>
                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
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
                        <Button
                            variant="outline"
                            size="sm"
                            onclick={(e) => {
                                e.stopPropagation();
                                router.visit(`/monitoring/orders/${item.id}/edit`);
                            }}
                        >
                            Edit
                        </Button>
                        <Button
                            variant="destructive"
                            size="sm"
                            onclick={(e) => deleteOrder(item, e)}
                        >
                            Hapus
                        </Button>
                    </div>
                </td>
            {/snippet}

            {#snippet footer()}
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div>
                        Menampilkan <span class="font-medium text-zinc-800">{pagination.from || 0}</span>–<span class="font-medium text-zinc-800">{pagination.to || 0}</span> dari <span class="font-medium text-zinc-800">{pagination.total || 0}</span> order
                    </div>
                    {#if (pagination.last_page ?? 1) > 1}
                        <div class="flex flex-wrap items-center gap-1">
                            {#each pagination.links || [] as link}
                                <Button
                                    variant={link.active ? "default" : "outline"}
                                    size="sm"
                                    disabled={!link.url || loading}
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

    {#if showApiLoginModal}
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-4" role="dialog" aria-modal="true">
            <Card class="w-full max-w-sm p-6">
                <h2 class="text-base font-semibold text-zinc-950">Login CR_Application API</h2>
                <p class="mt-1 text-xs text-zinc-500">
                    Token dikelola aman di session server dan tidak dikirim ke browser.
                </p>
                <form onsubmit={submitApiLogin} class="mt-4 space-y-3">
                    <div class="space-y-1">
                        <label for="cr_api_user" class="block text-xs font-medium text-zinc-700">Username</label>
                        <Input id="cr_api_user" bind:value={apiLoginForm.username} required placeholder="Username API" />
                    </div>
                    <div class="space-y-1">
                        <label for="cr_api_pass" class="block text-xs font-medium text-zinc-700">Password</label>
                        <Input id="cr_api_pass" type="password" bind:value={apiLoginForm.password} required placeholder="••••••••" />
                    </div>
                    {#if apiLoginForm.errors.cr_api}
                        <p class="text-xs text-rose-600">{apiLoginForm.errors.cr_api}</p>
                    {/if}
                    <div class="flex justify-end gap-2 pt-2">
                        <Button variant="outline" size="sm" onclick={() => (showApiLoginModal = false)}>Batal</Button>
                        <Button type="submit" size="sm" disabled={apiLoginForm.processing}>
                            {apiLoginForm.processing ? "Menghubungkan..." : "Login API"}
                        </Button>
                    </div>
                </form>
            </Card>
        </div>
    {/if}
</SidebarLayout>
