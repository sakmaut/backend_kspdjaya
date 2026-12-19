<script>
    import { router } from "@inertiajs/svelte";
    import SidebarLayout from "../../../Components/SidebarLayout.svelte";
    import Card from "../../../Components/Card.svelte";
    import Button from "../../../Components/Button.svelte";

    let {
        authUser = "",
        order,
        canDownloadDocument = true,
        backFilters = {},
    } = $props();

    let activeTab = $state("detail"); // max 2 top-level tabs: 'detail' | 'history'

    // Lazy-loaded Loan History state
    let historyLoaded = $state(false);
    let historyLoading = $state(false);
    let historyError = $state("");
    let historyFilter = $state("all");
    let historyData = $state({
        summary: null,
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
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border {statusBadgeClass(order.summary.survey_status)}">
                    Survei: {order.summary.survey_status}
                </span>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border {statusBadgeClass(order.summary.order_status)}">
                    Order: {order.summary.order_status}
                </span>
            </div>
        </div>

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

                <!-- 3.2 Progress Tracking Order -->
                <Card class="p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-900 mb-4 pb-2 border-b border-zinc-100">
                        Progress Tracking Order
                    </h2>
                    <div class="space-y-4">
                        {#each order.timeline || [] as step, idx}
                            <div class="flex items-start gap-3">
                                <div class="flex flex-col items-center">
                                    <div class="h-7 w-7 rounded-full border-2 flex items-center justify-center text-[11px] font-bold {timelineDotClass(step.status)}">
                                        {idx + 1}
                                    </div>
                                    {#if idx < (order.timeline.length - 1)}
                                        <div class="w-0.5 h-6 bg-zinc-200 mt-1"></div>
                                    {/if}
                                </div>
                                <div class="flex-1 pb-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="text-xs font-semibold text-zinc-900">{step.stage}</div>
                                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full border {statusBadgeClass(step.status === 'completed' ? 'APPROV' : step.status === 'in_progress' ? 'PROSES' : step.status === 'rejected' || step.status === 'cancelled' ? 'REJECT' : '')}">
                                            {timelineStatusLabel(step.status)}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-zinc-500 mt-0.5">
                                        Waktu: {formatDate(step.timestamp)} · Petugas: {step.actor || "-"}
                                    </div>
                                    {#if step.note}
                                        <div class="text-[11px] text-zinc-700 mt-1">Catatan: {step.note}</div>
                                    {/if}
                                    {#if step.reason}
                                        <div class="text-[11px] text-red-600 mt-1">Alasan: {step.reason}</div>
                                    {/if}
                                </div>
                            </div>
                        {/each}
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
                    <!-- 4.2 Summary Cards -->
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 text-xs">
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Pengajuan</div>
                            <div class="text-lg font-bold text-zinc-900 mt-1">{historyData.summary?.total_submissions ?? 0}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Pinjaman Dicairkan</div>
                            <div class="text-lg font-bold text-zinc-900 mt-1">{historyData.summary?.total_disbursed ?? 0}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Pinjaman Aktif</div>
                            <div class="text-lg font-bold text-emerald-700 mt-1">{historyData.summary?.total_active ?? 0}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Pinjaman Lunas</div>
                            <div class="text-lg font-bold text-zinc-900 mt-1">{historyData.summary?.total_paid ?? 0}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Pengajuan Ditolak</div>
                            <div class="text-lg font-bold text-red-600 mt-1">{historyData.summary?.total_rejected ?? 0}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Pencairan</div>
                            <div class="text-sm font-bold text-zinc-900 mt-1">{formatRupiah(historyData.summary?.total_disbursed_amount)}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Outstanding</div>
                            <div class="text-sm font-bold text-zinc-900 mt-1">{formatRupiah(historyData.summary?.total_outstanding)}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Total Tunggakan</div>
                            <div class="text-sm font-bold text-red-600 mt-1">{formatRupiah(historyData.summary?.total_arrears)}</div>
                        </Card>
                        <Card class="p-4">
                            <div class="text-zinc-400">Pinjaman Terakhir</div>
                            <div class="text-sm font-bold text-zinc-900 mt-1">{formatDate(historyData.summary?.last_loan_date, false)}</div>
                        </Card>
                    </div>

                    <!-- Filter Riwayat -->
                    <div class="flex flex-wrap items-center gap-2">
                        {#each [
                            { key: "all", label: "Semua Riwayat" },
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

                    <!-- 4.3 Tabel Riwayat Pinjaman -->
                    <Card class="overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-zinc-100 bg-zinc-50/70 text-[11px] font-semibold uppercase text-zinc-500">
                                        <th class="px-4 py-3">No. Order</th>
                                        <th class="px-4 py-3">No. Kontrak</th>
                                        <th class="px-4 py-3">Tgl Pengajuan</th>
                                        <th class="px-4 py-3">Tgl Pencairan</th>
                                        <th class="px-4 py-3">Produk</th>
                                        <th class="px-4 py-3 text-right">Nominal</th>
                                        <th class="px-4 py-3">Tenor</th>
                                        <th class="px-4 py-3 text-right">Angsuran</th>
                                        <th class="px-4 py-3 text-right">Outstanding</th>
                                        <th class="px-4 py-3 text-right">Tunggakan</th>
                                        <th class="px-4 py-3">Kolektibilitas</th>
                                        <th class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3">Cabang</th>
                                        <th class="px-4 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100">
                                    {#if historyLoading}
                                        <tr>
                                            <td colspan="14" class="px-4 py-8 text-center text-zinc-400">Memuat data...</td>
                                        </tr>
                                    {:else if (historyData.items?.length || 0) === 0}
                                        <tr>
                                            <td colspan="14" class="px-4 py-8 text-center text-zinc-400">
                                                Tidak ada riwayat pinjaman untuk filter ini.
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
                                                <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">{formatDate(row.submission_date, false)}</td>
                                                <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">{formatDate(row.disbursement_date, false)}</td>
                                                <td class="px-4 py-3 text-zinc-700">{row.product_type}</td>
                                                <td class="px-4 py-3 text-right font-medium text-zinc-900 whitespace-nowrap">{formatRupiah(row.loan_amount)}</td>
                                                <td class="px-4 py-3 text-zinc-700">{row.tenor}</td>
                                                <td class="px-4 py-3 text-right text-zinc-700 whitespace-nowrap">{formatRupiah(row.installment)}</td>
                                                <td class="px-4 py-3 text-right font-medium text-zinc-900 whitespace-nowrap">{formatRupiah(row.outstanding)}</td>
                                                <td class="px-4 py-3 text-right font-medium text-red-600 whitespace-nowrap">{formatRupiah(row.arrears)}</td>
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold border {statusBadgeClass(row.collectibility_status)}">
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
                                                    {#if row.order_id && !row.is_current_order}
                                                        <Button variant="outline" size="sm" onclick={() => router.get(`/monitoring/orders/${row.order_id}`)}>
                                                            Detail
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
                            <div>Total: {historyData.pagination?.total ?? 0} riwayat</div>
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
</SidebarLayout>
