<script>
    import { page, router, useForm } from "@inertiajs/svelte";
    import SidebarLayout from "../../../Components/SidebarLayout.svelte";
    import Card from "../../../Components/Card.svelte";
    import Button from "../../../Components/Button.svelte";

    let {
        authUser = "",
        order,
        canDownloadDocument = true,
        downgradeOptions = [],
        backFilters = {},
    } = $props();

    let flash = $derived(page.props.flash ?? {});
    let showDowngradeModal = $state(false);
    const downgradeForm = useForm({
        target_code: "",
        reason: "",
    });

    function openDowngradeModal() {
        downgradeForm.target_code = downgradeOptions[0]?.code ?? "";
        downgradeForm.reason = "";
        showDowngradeModal = true;
    }

    function submitDowngrade(e) {
        e.preventDefault();
        downgradeForm.post(`/monitoring/orders/${order.order_id}/downgrade-status`, {
            preserveScroll: true,
            onSuccess: () => {
                showDowngradeModal = false;
            },
        });
    }

    let activeTab = $state("detail"); // max 2 top-level tabs: 'detail' | 'history'

    // Lazy-loaded Loan History state
    let historyLoaded = $state(false);
    let historyLoading = $state(false);
    let historyError = $state("");
    let historyFilter = $state("all");
    let historyData = $state({
        summary: null,
        blacklist: null,
        assessment: null,
        items: [],
        pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    });

    // Lightbox modal state
    let lightboxDoc = $state(null);
    let lightboxZoom = $state(1);
    let failedDocs = $state({});

    function goBack() {
        router.get("/monitoring/orders", backFilters || {});
    }

    function switchTab(tab) {
        activeTab = tab;
        if (tab === "history" && !historyLoaded && !historyLoading) {
            loadLoanHistory(1, historyFilter);
        }
    }

    async function loadLoanHistory(page = 1, status = historyFilter) {
        historyFilter = status;
        historyLoading = true;
        historyError = "";
        try {
            const qs = new URLSearchParams({ status, page: String(page), per_page: "10" });
            const res = await fetch(`/monitoring/orders/${order.order_id}/loan-history?${qs.toString()}`, {
                headers: { Accept: "application/json" },
            });
            if (!res.ok) {
                throw new Error(`Gagal memuat riwayat pinjaman (${res.status})`);
            }
            historyData = await res.json();
            historyLoaded = true;
        } catch (err) {
            historyError = err?.message || "Terjadi kesalahan saat mengambil riwayat pinjaman.";
        } finally {
            historyLoading = false;
        }
    }

    function openLightbox(doc) {
        lightboxDoc = doc;
        lightboxZoom = 1;
    }

    function closeLightbox() {
        lightboxDoc = null;
        lightboxZoom = 1;
    }

    function markDocFailed(id) {
        failedDocs = { ...failedDocs, [id]: true };
    }

    function formatRupiah(val) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            maximumFractionDigits: 0,
        }).format(Number(val || 0));
    }

    function formatDate(val, withTime = true) {
        if (!val) return "-";
        const d = new Date(val);
        if (Number.isNaN(d.getTime())) return String(val);
        return new Intl.DateTimeFormat("id-ID", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            ...(withTime ? { hour: "2-digit", minute: "2-digit" } : {}),
        }).format(d);
    }

    function statusBadgeClass(status) {
        const s = String(status || "").toUpperCase();
        if (s.includes("TOLAK") || s.includes("REJECT") || s.includes("BATAL") || s.includes("CANCEL") || s.includes("MENUNGGAK")) {
            return "bg-red-50 text-red-700 border-red-200";
        }
        if (s.includes("AKTIF") || s.includes("LUNAS") || s.includes("APPROV") || s.includes("SETUJU") || s.includes("LANCAR")) {
            return "bg-emerald-50 text-emerald-700 border-emerald-200";
        }
        if (s.includes("PENDING") || s.includes("PROSES") || s.includes("WAIT")) {
            return "bg-amber-50 text-amber-700 border-amber-200";
        }
        return "bg-zinc-100 text-zinc-700 border-zinc-200";
    }

    function timelineDotClass(status) {
        switch (status) {
            case "completed":
                return "bg-emerald-600 text-white border-emerald-600";
            case "in_progress":
                return "bg-amber-500 text-white border-amber-500";
            case "rejected":
                return "bg-red-600 text-white border-red-600";
            case "cancelled":
                return "bg-zinc-500 text-white border-zinc-500";
            default:
                return "bg-white text-zinc-400 border-zinc-300";
        }
    }

    function timelineStatusLabel(status) {
        switch (status) {
            case "completed":
                return "Completed";
            case "in_progress":
                return "In Progress";
            case "rejected":
                return "Rejected";
            case "cancelled":
                return "Cancelled";
            default:
                return "Pending";
        }
    }
</script>

<svelte:head>
    <title>Detail Order {order.summary.order_number} - KSP Djaya</title>
</svelte:head>

<SidebarLayout {authUser}>
    <div class="flex flex-col gap-6 p-2 sm:p-4">
        <!-- Top Action Bar (Outside Card, Pill Buttons, Read-Only) -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <Button variant="outline" size="sm" onclick={goBack}>
                    ← Kembali
                </Button>
                <div>
                    <h1 class="text-lg font-bold text-zinc-900 tracking-tight">
                        Order {order.summary.order_number}
                    </h1>
                    <p class="text-xs text-zinc-500">
                        {order.customer.name} · NIK {order.customer.nik_masked}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border {statusBadgeClass(order.summary.survey_status)}">
                    Survei: {order.summary.survey_status}
                </span>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border {statusBadgeClass(order.summary.order_status)}">
                    Order: {order.summary.order_status}
                </span>
                {#if downgradeOptions.length > 0}
                    <Button variant="outline" size="sm" onclick={openDowngradeModal}>
                        Turunkan Status
                    </Button>
                {/if}
                <Button variant="outline" size="sm" onclick={() => router.visit(`/monitoring/orders/${order.order_id}/edit`)}>
                    Edit Order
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

        <!-- Max 2 Top-Level Tabs -->
        <div class="flex items-center gap-2 border-b border-zinc-200 pb-2">
            <Button
                variant={activeTab === "detail" ? "default" : "outline"}
                size="sm"
                onclick={() => switchTab("detail")}
            >
                Detail Order
            </Button>
            <Button
                variant={activeTab === "history" ? "default" : "outline"}
                size="sm"
                onclick={() => switchTab("history")}
            >
                Riwayat Pinjaman
            </Button>
        </div>

        {#if activeTab === "detail"}
            <!-- VERTICAL READ-ONLY SECTIONS (NO NESTED TABS) -->
            <div class="flex flex-col gap-6 p-2 sm:p-4">
                <!-- 3.1 Ringkasan Order -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Ringkasan Order
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                        <div>
                            <div class="text-zinc-400">Nomor Order</div>
                            <div class="font-semibold text-zinc-900 mt-0.5">{order.summary.order_number}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tanggal Pengajuan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatDate(order.summary.submission_date)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Status Order</div>
                            <div class="mt-1">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {statusBadgeClass(order.summary.order_status)}">
                                    {order.summary.order_status}
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Status Survei</div>
                            <div class="mt-1">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {statusBadgeClass(order.summary.survey_status)}">
                                    {order.summary.survey_status}
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Cabang</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.summary.branch_name}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">PIC / Surveyor</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.summary.surveyor_name}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Terakhir Diperbarui</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatDate(order.summary.last_updated)}</div>
                        </div>
                    </div>
                </Card>

                <!-- 3.2 Progress Tracking Order (Horizontal Stepper) -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-5 pb-2 border-b border-zinc-100">
                        Progress Tracking Order
                    </h2>
                    <div class="overflow-x-auto pb-2">
                        <div class="flex items-start justify-between min-w-[760px] gap-2">
                            {#each order.timeline || [] as step, idx}
                                <div class="flex-1 flex flex-col items-center text-center relative">
                                    <!-- Connector Line -->
                                    {#if idx < (order.timeline.length - 1)}
                                        <div
                                            class="absolute top-4 left-1/2 w-full h-0.5 {step.status === 'completed'
                                                ? 'bg-emerald-500'
                                                : 'bg-zinc-200'}"
                                        ></div>
                                    {/if}

                                    <!-- Status Icon Circle -->
                                    <div
                                        class="relative z-10 h-8 w-8 rounded-full border-2 flex items-center justify-center shadow-xs {timelineDotClass(step.status)}"
                                    >
                                        {#if step.status === "completed"}
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                            </svg>
                                        {:else if step.status === "in_progress"}
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                        {:else if step.status === "rejected" || step.status === "cancelled"}
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        {:else}
                                            <span class="text-[11px] font-bold">{idx + 1}</span>
                                        {/if}
                                    </div>

                                    <!-- Label & Info -->
                                    <div class="mt-2.5 px-1">
                                        <div class="text-[11px] font-semibold text-zinc-900 leading-tight">{step.stage}</div>
                                        <div class="mt-1">
                                            <span class="inline-block text-[9px] font-semibold px-2 py-0.5 rounded-full border {statusBadgeClass(step.status === 'completed' ? 'APPROV' : step.status === 'in_progress' ? 'PROSES' : step.status === 'rejected' || step.status === 'cancelled' ? 'REJECT' : '')}">
                                                {timelineStatusLabel(step.status)}
                                            </span>
                                        </div>
                                        <div class="text-[10px] text-zinc-500 mt-1 leading-tight">
                                            {formatDate(step.timestamp)}
                                        </div>
                                        {#if step.actor && step.actor !== "-"}
                                            <div class="text-[10px] text-zinc-400 truncate max-w-[110px] mx-auto" title={step.actor}>
                                                {step.actor}
                                            </div>
                                        {/if}
                                        {#if step.reason}
                                            <div class="text-[10px] text-red-600 mt-0.5 leading-tight">{step.reason}</div>
                                        {/if}
                                    </div>
                                </div>
                            {/each}
                        </div>
                    </div>
                </Card>

                <!-- 3.3 Informasi Customer -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Informasi Customer
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <div class="text-zinc-400">Nama Lengkap</div>
                            <div class="font-semibold text-zinc-900 mt-0.5">{order.customer.name}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">NIK</div>
                            <div class="font-mono font-medium text-zinc-800 mt-0.5">{order.customer.nik}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Nomor KK</div>
                            <div class="font-mono font-medium text-zinc-800 mt-0.5">{order.customer.kk}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tempat, Tanggal Lahir</div>
                            <div class="font-medium text-zinc-800 mt-0.5">
                                {order.customer.birthplace}, {formatDate(order.customer.birthdate, false)}
                            </div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Jenis Kelamin</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.customer.gender}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Nomor Telepon</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.customer.phone}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Status Pernikahan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.customer.marital_status}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Pekerjaan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.customer.occupation}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Alamat KTP</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.customer.ktp_address}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Alamat Domisili</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.customer.domicile_address}</div>
                        </div>
                    </div>
                </Card>

                <!-- 3.4 Informasi Pengajuan Pinjaman -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Informasi Pengajuan Pinjaman
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <div class="text-zinc-400">Jenis Pinjaman</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.loan.credit_type}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Produk Pembiayaan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.loan.product_name}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Nominal Pengajuan</div>
                            <div class="font-semibold text-zinc-900 mt-0.5">{formatRupiah(order.loan.submission_value)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Nominal Disetujui</div>
                            <div class="font-semibold text-emerald-700 mt-0.5">{formatRupiah(order.loan.approved_value)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tenor</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.loan.tenor} Bulan</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Angsuran</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatRupiah(order.loan.installment)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tujuan Pinjaman</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.loan.purpose}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tanggal Pencairan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatDate(order.loan.disbursement_date, false)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Nomor Kontrak</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.loan.loan_number}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Status Pinjaman</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.loan.loan_status}</div>
                        </div>
                    </div>

                    {#if (order.loan.collaterals_vehicle?.length || 0) > 0 || (order.loan.collaterals_certification?.length || 0) > 0}
                        <div class="mt-4 pt-4 border-t border-zinc-100">
                            <div class="text-xs font-semibold text-zinc-700 mb-2">Jaminan / Agunan</div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                {#each order.loan.collaterals_vehicle || [] as v}
                                    <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-100">
                                        <div class="font-semibold text-zinc-900">Kendaraan: {v.brand} {v.type} ({v.year})</div>
                                        <div class="text-zinc-600 mt-1">Nopol: {v.police_number} · BPKB: {v.bpkb_number}</div>
                                        <div class="text-zinc-600">Taksasi: {formatRupiah(v.value)}</div>
                                    </div>
                                {/each}
                                {#each order.loan.collaterals_certification || [] as c}
                                    <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-100">
                                        <div class="font-semibold text-zinc-900">Sertifikat: {c.no_sertifikat}</div>
                                        <div class="text-zinc-600 mt-1">Status: {c.status_kepemilikan} · An: {c.atas_nama}</div>
                                        <div class="text-zinc-600">LT/LB: {c.luas_tanah}/{c.luas_bangunan} · Nilai: {formatRupiah(c.nilai)}</div>
                                    </div>
                                {/each}
                            </div>
                        </div>
                    {/if}
                </Card>

                <!-- 3.5 Informasi Survei -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Informasi Survei
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <div class="text-zinc-400">Nama Surveyor</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.surveyor_name}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tanggal Penugasan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatDate(order.survey.assigned_at)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Jadwal Survei</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatDate(order.survey.visit_date, false)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tanggal Pelaksanaan Survei</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatDate(order.survey.executed_at)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Status Survei</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.status}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Koordinat GPS</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.gps_coordinates}</div>
                        </div>
                        <div class="md:col-span-2">
                            <div class="text-zinc-400">Lokasi Survei</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.location}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Hasil Survei</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.result}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Rekomendasi Surveyor</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.recommendation}</div>
                        </div>
                        <div class="md:col-span-2">
                            <div class="text-zinc-400">Catatan Surveyor</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.survey.notes}</div>
                        </div>
                        <div class="md:col-span-2">
                            <div class="text-zinc-400">Alasan Penolakan</div>
                            <div class="font-medium text-red-600 mt-0.5">{order.survey.rejection_reason}</div>
                        </div>
                    </div>
                </Card>

                <!-- 3.6 Informasi Pekerjaan dan Keuangan -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Informasi Pekerjaan dan Keuangan
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <div class="text-zinc-400">Jenis Pekerjaan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.employment.occupation}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Nama Perusahaan / Usaha</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.employment.company_or_business}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Lama Bekerja / Usaha</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.employment.work_period}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Tanggungan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{order.employment.dependants}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Pendapatan Pribadi</div>
                            <div class="font-semibold text-zinc-900 mt-0.5">{formatRupiah(order.employment.income_personal)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Pendapatan Pasangan</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatRupiah(order.employment.income_spouse)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Pendapatan Lainnya</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatRupiah(order.employment.income_other)}</div>
                        </div>
                        <div>
                            <div class="text-zinc-400">Pengeluaran</div>
                            <div class="font-medium text-zinc-800 mt-0.5">{formatRupiah(order.employment.expenses)}</div>
                        </div>
                    </div>
                </Card>

                <!-- 3.7 Foto dan Dokumen -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Foto dan Dokumen
                    </h2>
                    <div class="space-y-5">
                        {#each order.documents || [] as group}
                            <div>
                                <div class="text-xs font-semibold text-zinc-700 mb-2">{group.category}</div>
                                {#if (group.items?.length || 0) === 0}
                                    <div class="text-xs text-zinc-400 italic py-2 px-3 rounded-xl bg-zinc-50 border border-dashed border-zinc-200">
                                        Dokumen belum tersedia.
                                    </div>
                                {:else}
                                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                                        {#each group.items as doc}
                                            <div class="rounded-xl border border-zinc-200 overflow-hidden bg-white flex flex-col">
                                                {#if doc.is_pdf}
                                                    <a
                                                        href={doc.stream_url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="h-28 bg-zinc-50 flex flex-col items-center justify-center text-xs text-emerald-700 font-medium hover:bg-emerald-50"
                                                    >
                                                        <span>PDF Dokumen</span>
                                                        <span class="text-[10px] text-zinc-500 mt-1">Buka Preview</span>
                                                    </a>
                                                {:else if failedDocs[doc.id]}
                                                    <div class="h-28 bg-zinc-100 flex items-center justify-center text-[11px] text-zinc-400 p-2 text-center">
                                                        File tidak ditemukan
                                                    </div>
                                                {:else}
                                                    <button
                                                        type="button"
                                                        onclick={() => openLightbox(doc)}
                                                        class="h-28 w-full bg-zinc-100 overflow-hidden cursor-zoom-in"
                                                    >
                                                        <img
                                                            src={doc.stream_url}
                                                            alt={doc.type}
                                                            loading="lazy"
                                                            onerror={() => markDocFailed(doc.id)}
                                                            class="w-full h-full object-cover hover:scale-105 transition-transform"
                                                        />
                                                    </button>
                                                {/if}
                                                <div class="p-2 text-[11px] border-t border-zinc-100 flex items-center justify-between gap-1">
                                                    <div class="truncate">
                                                        <div class="font-medium text-zinc-800 truncate">{doc.type}</div>
                                                        <div class="text-[10px] text-zinc-400">{formatDate(doc.uploaded_at, false)}</div>
                                                    </div>
                                                    {#if canDownloadDocument}
                                                        <a
                                                            href={doc.stream_url}
                                                            download
                                                            class="text-[10px] font-semibold text-emerald-700 hover:underline flex-shrink-0"
                                                        >
                                                            Unduh
                                                        </a>
                                                    {/if}
                                                </div>
                                            </div>
                                        {/each}
                                    </div>
                                {/if}
                            </div>
                        {/each}
                    </div>
                </Card>

                <!-- 3.8 Riwayat Aktivitas Order -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Riwayat Aktivitas Order
                    </h2>
                    {#if (order.activity_logs?.length || 0) === 0}
                        <div class="text-xs text-zinc-400 italic">Belum ada riwayat aktivitas tercatat.</div>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-zinc-100 text-[11px] text-zinc-500 uppercase">
                                        <th class="py-2 pr-4">Waktu</th>
                                        <th class="py-2 pr-4">Petugas</th>
                                        <th class="py-2 pr-4">Aktivitas</th>
                                        <th class="py-2 pr-4">Status Sebelumnya</th>
                                        <th class="py-2 pr-4">Status Terbaru</th>
                                        <th class="py-2">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100">
                                    {#each order.activity_logs as log}
                                        <tr>
                                            <td class="py-2.5 pr-4 whitespace-nowrap text-zinc-600">{formatDate(log.timestamp)}</td>
                                            <td class="py-2.5 pr-4 font-medium text-zinc-800">{log.actor}</td>
                                            <td class="py-2.5 pr-4 text-zinc-700">{log.activity}</td>
                                            <td class="py-2.5 pr-4 text-zinc-500">{log.previous_status}</td>
                                            <td class="py-2.5 pr-4 font-semibold text-zinc-800">{log.new_status}</td>
                                            <td class="py-2.5 text-zinc-600">{log.note}</td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                </Card>
            </div>
        {:else}
            <!-- TAB RIWAYAT PINJAMAN (LAZY-LOADED) -->
            <div class="flex flex-col gap-6 p-2 sm:p-4">
                {#if !order.has_nik}
                    <Card class="p-8 text-center text-xs text-zinc-500">
                        NIK customer tidak tersedia pada order ini, sehingga riwayat pinjaman tidak dapat ditelusuri.
                    </Card>
                {:else if historyLoading && !historyLoaded}
                    <!-- Loading Skeleton -->
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 animate-pulse">
                        {#each [1, 2, 3, 4, 5] as _}
                            <Card class="p-4 h-20 bg-zinc-100"></Card>
                        {/each}
                    </div>
                    <Card class="p-8 text-center text-xs text-zinc-400">
                        Memuat riwayat pinjaman berdasarkan NIK...
                    </Card>
                {:else if historyError}
                    <Card class="p-6 text-center">
                        <div class="text-xs text-red-600 mb-3">{historyError}</div>
                        <Button variant="outline" size="sm" onclick={() => loadLoanHistory(1, historyFilter)}>
                            Coba Lagi
                        </Button>
                    </Card>
                {:else}
                    <!-- Kesimpulan Kelayakan (SLIK Scoring) -->
                    {#if historyData.assessment}
                        <Card class="p-5 sm:p-6">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-zinc-100">
                                <div>
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-400">
                                        Kesimpulan Kelayakan Kredit (SLIK Internal)
                                    </div>
                                    <h3 class="text-base font-bold text-zinc-900 mt-1">
                                        {historyData.assessment.summary_reason}
                                    </h3>
                                </div>
                                <div class="flex items-center gap-3 flex-shrink-0">
                                    <div class="text-right">
                                        <div class="text-[11px] text-zinc-400">Skor Kelayakan</div>
                                        <div class="text-lg font-bold text-zinc-900">
                                            {historyData.assessment.score} / {historyData.assessment.max_score}
                                        </div>
                                    </div>
                                    <span
                                        class="inline-flex items-center px-4 py-1.5 rounded-full text-xs font-bold border {historyData.assessment.decision === 'LAYAK'
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : historyData.assessment.decision === 'DIPERTIMBANGKAN'
                                              ? 'bg-amber-50 text-amber-700 border-amber-200'
                                              : 'bg-red-50 text-red-700 border-red-200'}"
                                    >
                                        {historyData.assessment.decision}
                                    </span>
                                </div>
                            </div>

                            <div class="mt-4 overflow-x-auto">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="border-b border-zinc-100 text-[11px] font-semibold uppercase text-zinc-500">
                                            <th class="py-2 pr-4">Parameter Evaluasi</th>
                                            <th class="py-2 pr-4">Kondisi Aktual</th>
                                            <th class="py-2 pr-4">Standar</th>
                                            <th class="py-2 pr-4">Status</th>
                                            <th class="py-2 pr-4 text-right">Bobot Skor</th>
                                            <th class="py-2">Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-zinc-100">
                                        {#each historyData.assessment.parameters || [] as p}
                                            <tr>
                                                <td class="py-2.5 pr-4 font-semibold text-zinc-800">{p.name}</td>
                                                <td class="py-2.5 pr-4 font-medium text-zinc-900">{p.actual}</td>
                                                <td class="py-2.5 pr-4 text-zinc-500">{p.standard}</td>
                                                <td class="py-2.5 pr-4">
                                                    <span
                                                        class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {p.status === 'PASS'
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                            : p.status === 'WARN'
                                                              ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                              : 'bg-red-50 text-red-700 border-red-200'}"
                                                    >
                                                        {p.status}
                                                    </span>
                                                </td>
                                                <td class="py-2.5 pr-4 text-right font-semibold text-zinc-800">{p.score} / {p.max_score}</td>
                                                <td class="py-2.5 text-zinc-600">{p.note}</td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    {/if}

                    <!-- Pengecekan Master Blacklist -->
                    {#if historyData.blacklist}
                        <Card class="p-5 sm:p-6">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h3 class="text-sm font-bold text-zinc-900">Cek Master Blacklist (KTP / KK / Kontrak)</h3>
                                    <p class="text-xs text-zinc-500 mt-0.5">
                                        Pemeriksaan otomatis ke tabel <span class="font-mono">cr_blacklist</span> dan <span class="font-mono">cr_blacklist_case</span>.
                                    </p>
                                </div>
                                {#if historyData.blacklist.is_blacklisted}
                                    <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold bg-red-50 text-red-700 border border-red-200">
                                        TERDETEKSI BLACKLIST ({historyData.blacklist.total_matches})
                                    </span>
                                {:else}
                                    <span class="inline-flex px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        BERSIH DARI BLACKLIST
                                    </span>
                                {/if}
                            </div>

                            {#if historyData.blacklist.is_blacklisted}
                                <div class="mt-4 overflow-x-auto">
                                    <table class="w-full text-left border-collapse text-xs">
                                        <thead>
                                            <tr class="border-b border-red-100 text-[11px] font-semibold uppercase text-red-700">
                                                <th class="py-2 pr-4">Sumber</th>
                                                <th class="py-2 pr-4">No. Kontrak</th>
                                                <th class="py-2 pr-4">Nama / Kategori</th>
                                                <th class="py-2 pr-4">Status</th>
                                                <th class="py-2 pr-4">Tanggal</th>
                                                <th class="py-2">Catatan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-red-100">
                                            {#each historyData.blacklist.matches || [] as m}
                                                <tr>
                                                    <td class="py-2 pr-4 font-medium text-zinc-800">{m.source}</td>
                                                    <td class="py-2 pr-4 font-mono text-zinc-700">{m.loan_number}</td>
                                                    <td class="py-2 pr-4 text-zinc-800">{m.name}</td>
                                                    <td class="py-2 pr-4 font-semibold text-red-700">{m.status}</td>
                                                    <td class="py-2 pr-4 text-zinc-600">{formatDate(m.date_added, false)}</td>
                                                    <td class="py-2 text-zinc-700">{m.note}</td>
                                                </tr>
                                            {/each}
                                        </tbody>
                                    </table>
                                </div>
                            {/if}
                        </Card>
                    {/if}

                    <!-- 4.2 Summary SLIK Cards -->
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 text-xs">
                        <Card class="p-4">
                            <div class="text-zinc-400">Kolektibilitas Terburuk</div>
                            <div class="text-sm font-bold mt-1 {(historyData.summary?.worst_kol ?? 1) >= 3 ? 'text-red-600' : (historyData.summary?.worst_kol ?? 1) === 2 ? 'text-amber-600' : 'text-emerald-700'}">
                                {historyData.summary?.worst_kol_label ?? "Kol 1 - Lancar"}
                            </div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Max Hari Tunggakan (DPD)</div>
                            <div class="text-lg font-bold text-zinc-900 mt-1">{historyData.summary?.max_dpd ?? 0} Hari</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Pengajuan / Cair</div>
                            <div class="text-lg font-bold text-zinc-900 mt-1">
                                {historyData.summary?.total_submissions ?? 0} / {historyData.summary?.total_disbursed ?? 0}
                            </div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Fasilitas Aktif / Lunas</div>
                            <div class="text-lg font-bold text-emerald-700 mt-1">
                                {historyData.summary?.total_active ?? 0} / {historyData.summary?.total_paid ?? 0}
                            </div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Pengajuan Ditolak</div>
                            <div class="text-lg font-bold text-red-600 mt-1">{historyData.summary?.total_rejected ?? 0}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Plafon Awal</div>
                            <div class="text-sm font-bold text-zinc-900 mt-1">{formatRupiah(historyData.summary?.total_disbursed_amount)}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Baki Debet (OS)</div>
                            <div class="text-sm font-bold text-zinc-900 mt-1">{formatRupiah(historyData.summary?.total_outstanding)}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Tunggakan</div>
                            <div class="text-sm font-bold text-red-600 mt-1">{formatRupiah(historyData.summary?.total_arrears)}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Akad Terakhir</div>
                            <div class="text-sm font-bold text-zinc-900 mt-1">{formatDate(historyData.summary?.last_loan_date, false)}</div>
                        </Card>
                    </div>

                    <!-- Filter Riwayat -->
                    <div class="flex flex-wrap items-center gap-2">
                        {#each [
                            { key: "all", label: "Semua Fasilitas" },
                            { key: "active", label: "Aktif" },
                            { key: "paid", label: "Lunas" },
                            { key: "overdue", label: "Menunggak" },
                            { key: "rejected", label: "Ditolak" },
                            { key: "cancelled", label: "Dibatalkan" },
                        ] as f}
                            <Button
                                variant={historyFilter === f.key ? "default" : "outline"}
                                size="sm"
                                onclick={() => loadLoanHistory(1, f.key)}
                            >
                                {f.label}
                            </Button>
                        {/each}
                    </div>

                    <!-- 4.3 Tabel Fasilitas Kredit (SLIK Style) -->
                    <Card class="overflow-hidden">
                        <!-- Mobile Card View -->
                        <div class="md:hidden divide-y divide-zinc-100">
                            {#if historyLoading}
                                <div class="px-4 py-8 text-center text-xs text-zinc-400">Memuat data SLIK internal...</div>
                            {:else if (historyData.items?.length || 0) === 0}
                                <div class="px-4 py-8 text-center text-xs text-zinc-400">
                                    Tidak ada fasilitas kredit untuk filter ini.
                                </div>
                            {:else}
                                {#each historyData.items as row}
                                    <div class="p-4 space-y-2.5 text-xs {row.is_current_order ? 'bg-emerald-50/50' : ''}">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <div class="font-bold text-zinc-900">
                                                    {row.order_number}
                                                    {#if row.is_current_order}
                                                        <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] bg-emerald-700 text-white">Saat Ini</span>
                                                    {/if}
                                                </div>
                                                <div class="font-mono text-[11px] text-zinc-500 mt-0.5">Kontrak: {row.loan_number}</div>
                                            </div>
                                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {row.kol_code >= 3 ? 'bg-red-50 text-red-700 border-red-200' : row.kol_code === 2 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'}">
                                                {row.collectibility_status}
                                            </span>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2 pt-1">
                                            <div>
                                                <div class="text-[10px] text-zinc-400">Plafon</div>
                                                <div class="font-semibold text-zinc-900">{formatRupiah(row.loan_amount)}</div>
                                            </div>
                                            <div>
                                                <div class="text-[10px] text-zinc-400">Baki Debet (OS)</div>
                                                <div class="font-semibold text-zinc-900">{formatRupiah(row.outstanding)}</div>
                                            </div>
                                            <div>
                                                <div class="text-[10px] text-zinc-400">Tunggakan / DPD</div>
                                                <div class="font-medium text-red-600">{formatRupiah(row.arrears)} ({row.dpd_days ?? 0} hr)</div>
                                            </div>
                                            <div>
                                                <div class="text-[10px] text-zinc-400">Kondisi / Cabang</div>
                                                <div class="text-zinc-700">{row.loan_status} · {row.branch_name}</div>
                                            </div>
                                        </div>

                                        {#if row.credit_id}
                                            <div class="pt-2 border-t border-zinc-100">
                                                <Button variant="outline" size="sm" class="w-full" onclick={() => router.get(`/credits/${row.credit_id}`)}>
                                                    Lihat Detail Kredit
                                                </Button>
                                            </div>
                                        {:else if row.order_id && !row.is_current_order}
                                            <div class="pt-2 border-t border-zinc-100">
                                                <Button variant="outline" size="sm" class="w-full" onclick={() => router.get(`/monitoring/orders/${row.order_id}`)}>
                                                    Detail Order
                                                </Button>
                                            </div>
                                        {/if}
                                    </div>
                                {/each}
                            {/if}
                        </div>

                        <!-- Desktop Table -->
                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-zinc-100 bg-zinc-50/70 text-[11px] font-semibold uppercase text-zinc-500">
                                        <th class="px-4 py-3">No. Order</th>
                                        <th class="px-4 py-3">No. Kontrak</th>
                                        <th class="px-4 py-3">Tgl Akad</th>
                                        <th class="px-4 py-3">Jt Tempo</th>
                                        <th class="px-4 py-3">Jenis Kredit</th>
                                        <th class="px-4 py-3 text-right">Plafon</th>
                                        <th class="px-4 py-3">Tenor</th>
                                        <th class="px-4 py-3 text-right">Angsuran</th>
                                        <th class="px-4 py-3 text-right">Baki Debet (OS)</th>
                                        <th class="px-4 py-3 text-right">Tunggakan</th>
                                        <th class="px-4 py-3 text-center">DPD</th>
                                        <th class="px-4 py-3">Kualitas (SLIK)</th>
                                        <th class="px-4 py-3">Kondisi</th>
                                        <th class="px-4 py-3">Cabang</th>
                                        <th class="px-4 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100">
                                    {#if historyLoading}
                                        <tr>
                                            <td colspan="15" class="px-4 py-8 text-center text-zinc-400">Memuat data SLIK internal...</td>
                                        </tr>
                                    {:else if (historyData.items?.length || 0) === 0}
                                        <tr>
                                            <td colspan="15" class="px-4 py-8 text-center text-zinc-400">
                                                Tidak ada fasilitas kredit untuk filter ini.
                                            </td>
                                        </tr>
                                    {:else}
                                        {#each historyData.items as row}
                                            <tr class="{row.is_current_order ? 'bg-emerald-50/50' : 'hover:bg-zinc-50/60'}">
                                                <td class="px-4 py-3 font-semibold text-zinc-900 whitespace-nowrap">
                                                    {row.order_number}
                                                    {#if row.is_current_order}
                                                        <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] bg-emerald-700 text-white">Saat Ini</span>
                                                    {/if}
                                                </td>
                                                <td class="px-4 py-3 font-mono text-zinc-700 whitespace-nowrap">{row.loan_number}</td>
                                                <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">{formatDate(row.disbursement_date || row.submission_date, false)}</td>
                                                <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">{formatDate(row.maturity_date, false)}</td>
                                                <td class="px-4 py-3 text-zinc-700">{row.product_type}</td>
                                                <td class="px-4 py-3 text-right font-medium text-zinc-900 whitespace-nowrap">{formatRupiah(row.loan_amount)}</td>
                                                <td class="px-4 py-3 text-zinc-700">{row.tenor}</td>
                                                <td class="px-4 py-3 text-right text-zinc-700 whitespace-nowrap">{formatRupiah(row.installment)}</td>
                                                <td class="px-4 py-3 text-right font-medium text-zinc-900 whitespace-nowrap">{formatRupiah(row.outstanding)}</td>
                                                <td class="px-4 py-3 text-right font-medium text-red-600 whitespace-nowrap">{formatRupiah(row.arrears)}</td>
                                                <td class="px-4 py-3 text-center font-mono text-zinc-700 whitespace-nowrap">{row.dpd_days ?? 0} hr</td>
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-semibold border {row.kol_code >= 3 ? 'bg-red-50 text-red-700 border-red-200' : row.kol_code === 2 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'}">
                                                        {row.collectibility_status}
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(row.loan_status)}">
                                                        {row.loan_status}
                                                    </span>
                                                </td>
                                                <td class="px-4 py-3 text-zinc-600">{row.branch_name}</td>
                                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                                    {#if row.credit_id}
                                                        <Button variant="outline" size="sm" onclick={() => router.get(`/credits/${row.credit_id}`)}>
                                                            Detail
                                                        </Button>
                                                    {:else if row.order_id && !row.is_current_order}
                                                        <Button variant="outline" size="sm" onclick={() => router.get(`/monitoring/orders/${row.order_id}`)}>
                                                            Detail Order
                                                        </Button>
                                                    {:else}
                                                        <span class="text-zinc-400">-</span>
                                                    {/if}
                                                </td>
                                            </tr>
                                        {/each}
                                    {/if}
                                </tbody>
                            </table>
                        </div>
                        <div class="flex items-center justify-between px-4 py-3 border-t border-zinc-100 text-xs text-zinc-500">
                            <div>Total: {historyData.pagination?.total ?? 0} fasilitas</div>
                            <div class="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={(historyData.pagination?.current_page ?? 1) <= 1 || historyLoading}
                                    onclick={() => loadLoanHistory((historyData.pagination?.current_page ?? 1) - 1, historyFilter)}
                                >
                                    Sebelumnya
                                </Button>
                                <span>Hal {historyData.pagination?.current_page ?? 1} / {historyData.pagination?.last_page ?? 1}</span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={(historyData.pagination?.current_page ?? 1) >= (historyData.pagination?.last_page ?? 1) || historyLoading}
                                    onclick={() => loadLoanHistory((historyData.pagination?.current_page ?? 1) + 1, historyFilter)}
                                >
                                    Berikutnya
                                </Button>
                            </div>
                        </div>
                    </Card>
                {/if}
            </div>
        {/if}
    </div>

    <!-- Lightbox Modal -->
    {#if lightboxDoc}
        <div
            class="fixed inset-0 z-50 bg-black/80 flex flex-col items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
        >
            <div class="flex items-center gap-2 mb-3">
                <Button variant="outline" size="sm" onclick={() => (lightboxZoom = Math.max(0.5, lightboxZoom - 0.25))}>-</Button>
                <Button variant="outline" size="sm" onclick={() => (lightboxZoom = 1)}>Reset ({Math.round(lightboxZoom * 100)}%)</Button>
                <Button variant="outline" size="sm" onclick={() => (lightboxZoom = Math.min(3, lightboxZoom + 0.25))}>+</Button>
                <Button variant="destructive" size="sm" onclick={closeLightbox}>Tutup</Button>
            </div>
            <div class="max-w-4xl max-h-[80vh] overflow-auto bg-zinc-900 rounded-2xl p-2">
                <img
                    src={lightboxDoc.stream_url}
                    alt={lightboxDoc.type}
                    style="transform: scale({lightboxZoom}); transform-origin: center;"
                    class="max-h-[75vh] object-contain transition-transform"
                />
            </div>
        </div>
    {/if}
    <!-- Downgrade Status Modal -->
    {#if showDowngradeModal}
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-4"
            role="dialog"
            aria-modal="true"
        >
            <Card class="w-full max-w-md p-6">
                <h2 class="text-base font-semibold text-zinc-950">Turunkan Status Order</h2>
                <p class="mt-1 text-xs text-zinc-500">
                    Order <span class="font-medium text-zinc-900">{order.summary.order_number}</span> ·
                    Status saat ini: <span class="font-medium text-zinc-900">{order.summary.order_status}</span>
                </p>

                <form onsubmit={submitDowngrade} class="mt-4 space-y-3">
                    <div class="space-y-2">
                        {#each downgradeOptions as opt (opt.code)}
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors {downgradeForm.target_code === opt.code
                                ? 'border-emerald-700 bg-emerald-50/40'
                                : 'border-zinc-200 hover:bg-zinc-50'}">
                                <input
                                    type="radio"
                                    name="target_code"
                                    value={opt.code}
                                    bind:group={downgradeForm.target_code}
                                    class="mt-0.5 accent-emerald-700"
                                />
                                <div class="text-xs font-medium text-zinc-900">{opt.label}</div>
                            </label>
                        {/each}
                    </div>

                    <div class="space-y-1">
                        <label for="downgrade_reason" class="block text-xs font-medium text-zinc-700">
                            Keterangan / Alasan
                        </label>
                        <input
                            id="downgrade_reason"
                            type="text"
                            bind:value={downgradeForm.reason}
                            placeholder="Opsional..."
                            class="h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-xs text-zinc-900 focus:border-emerald-600 focus:outline-none"
                        />
                    </div>

                    {#if downgradeForm.errors.target_code}
                        <p class="text-xs text-rose-600">{downgradeForm.errors.target_code}</p>
                    {/if}

                    <div class="flex justify-end gap-2 pt-2">
                        <Button variant="outline" size="sm" onclick={() => (showDowngradeModal = false)}>
                            Batal
                        </Button>
                        <Button type="submit" size="sm" disabled={downgradeForm.processing || !downgradeForm.target_code}>
                            {downgradeForm.processing ? "Menyimpan..." : "Turunkan Status"}
                        </Button>
                    </div>
                </form>
            </Card>
        </div>
    {/if}
</SidebarLayout>
