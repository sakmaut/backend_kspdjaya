<script>
    import { router, useForm } from "@inertiajs/svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";

    let {
        credit,
        customer = null,
        branch = null,
        schedules = [],
        arrears = [],
        kwitansi = [],
        authUser = "",
        flash = { success: null, error: null },
    } = $props();

    let activeTab = $state("fields");
    let showModal = $state(false);

    const deactivateForm = useForm({
        status_rec: "CL",
    });

    const statusOptions = [
        {
            code: "CL",
            title: "CL — Lunas Normal",
            desc: "Tutup kontrak sebagai lunas normal (Closed).",
        },
        {
            code: "BL",
            title: "BL — Blacklist",
            desc: "Tutup kontrak dengan status Blacklist (diskon pokok / bermasalah).",
        },
        {
            code: "PT",
            title: "PT — Paid Off",
            desc: "Tutup kontrak sebagai lunas dimuka (Paid Off).",
        },
    ];

    function submitDeactivate(e) {
        e.preventDefault();
        deactivateForm.post(`/credits/${credit.ID}/deactivate`, {
            preserveScroll: true,
            onSuccess: () => {
                showModal = false;
            },
        });
    }
    function submitActivate() {
        if (confirm("Apakah Anda yakin ingin mengaktifkan kembali kontrak kredit ini?")) {
            router.post(`/credits/${credit.ID}/activate`, {}, {
                preserveScroll: true,
            });
        }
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

    function statusVariant(st, rec) {
        if (st === "A") return "success";
        if (rec === "BL" || rec === "CANCEL" || st === "D" || st === "C")
            return "danger";
        return "default";
    }

    const creditEntries = $derived(Object.entries(credit ?? {}));
</script>

<SidebarLayout {authUser}>
    <div class="space-y-6">
        <!-- Top Navigation / Action Bar -->
        <div class="flex flex-wrap items-center justify-between gap-4 bg-white p-4 rounded-xl border border-zinc-200/80 shadow-xs">
            <div class="flex items-center gap-3">
                <Button
                    variant="outline"
                    size="sm"
                    onclick={() => router.visit("/")}
                >
                    ← Kembali
                </Button>
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-lg font-bold tracking-tight text-zinc-950 tabular-nums">
                            {credit.LOAN_NUMBER || "-"}
                        </h1>
                        <Badge variant={statusVariant(credit.STATUS, credit.STATUS_REC)}>
                            {credit.STATUS ?? "-"} · {credit.STATUS_REC ?? "-"}
                        </Badge>
                    </div>
                    <p class="text-xs text-zinc-500">
                        Order: {credit.ORDER_NUMBER || "-"} · Debitur: {customer?.NAME ?? "-"} ({credit.CUST_CODE || "-"})
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                {#if credit.STATUS !== "A"}
                    <Button
                        variant="default"
                        size="sm"
                        onclick={submitActivate}
                        class="bg-emerald-600 hover:bg-emerald-700 text-white"
                    >
                        ✓ Aktifkan Kembali
                    </Button>
                {/if}

                {#if credit.STATUS === "A"}
                    <Button
                        variant="destructive"
                        size="sm"
                        onclick={() => (showModal = true)}
                    >
                        Nonaktifkan Manual
                    </Button>
                {/if}
            </div>
        </div>

        {#if flash?.success}
            <div
                class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
            >
                {flash.success}
            </div>
        {/if}

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
            <Card class="p-4">
                <p class="text-xs font-medium text-zinc-500">Debitur</p>
                <p class="mt-1 text-sm font-semibold text-zinc-950">
                    {customer?.NAME ?? "-"}
                </p>
                <p class="text-xs text-zinc-500 tabular-nums">
                    {customer?.PHONE_PERSONAL ?? credit.CUST_CODE ?? "-"}
                </p>
            </Card>
            <Card class="p-4">
                <p class="text-xs font-medium text-zinc-500">Cabang & Tipe</p>
                <p class="mt-1 text-sm font-semibold text-zinc-950">
                    {branch?.NAME ?? credit.BRANCH ?? "-"}
                </p>
                <p class="text-xs capitalize text-zinc-500">
                    {(credit.CREDIT_TYPE ?? "-").replaceAll("_", " ")} · {credit.PERIOD ??
                        "-"} bln
                </p>
            </Card>
            <Card class="p-4">
                <p class="text-xs font-medium text-zinc-500">
                    Pokok Awal / Angsuran
                </p>
                <p
                    class="mt-1 text-sm font-semibold text-zinc-950 tabular-nums"
                >
                    {formatIDR(credit.PCPL_ORI)}
                </p>
                <p class="text-xs text-zinc-500 tabular-nums">
                    {formatIDR(credit.INSTALLMENT)} / periode
                </p>
            </Card>
            <Card class="p-4">
                <p class="text-xs font-medium text-zinc-500">
                    Terbayar (Pokok / Bunga)
                </p>
                <p
                    class="mt-1 text-sm font-semibold text-emerald-700 tabular-nums"
                >
                    {formatIDR(credit.PAID_PRINCIPAL)}
                </p>
                <p class="text-xs text-zinc-500 tabular-nums">
                    Bunga: {formatIDR(credit.PAID_INTEREST)}
                </p>
            </Card>
        </div>

        <!-- Tabs Navigation -->
        <div
            class="flex flex-wrap gap-1 rounded-lg border border-zinc-200 bg-zinc-100/80 p-1 w-fit"
        >
            <button
                type="button"
                onclick={() => (activeTab = "fields")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'fields'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Semua Field Credit ({creditEntries.length})
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "schedules")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'schedules'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Credit Schedule ({schedules.length})
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "arrears")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'arrears'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Arrears ({arrears.length})
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "kwitansi")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'kwitansi'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Kwitansi History ({kwitansi.length})
            </button>
        </div>

        <!-- Tab 1: All Credit Fields -->
        {#if activeTab === "fields"}
            <Card class="p-5">
                <div
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                >
                    {#each creditEntries as [key, val]}
                        <div
                            class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2"
                        >
                            <div
                                class="text-[11px] font-medium uppercase tracking-wide text-zinc-500"
                            >
                                {key}
                            </div>
                            <div
                                class="mt-0.5 break-all text-sm font-medium text-zinc-900 tabular-nums"
                            >
                                {val === null || val === "" ? "-" : val}
                            </div>
                        </div>
                    {/each}
                </div>
            </Card>
        {/if}

        <!-- Tab 2: Credit Schedule -->
        {#if activeTab === "schedules"}
            <Card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500"
                        >
                            <tr>
                                <th class="px-4 py-3">Ke</th>
                                <th class="px-4 py-3">Tgl Jatuh Tempo</th>
                                <th class="px-4 py-3 text-right">Pokok</th>
                                <th class="px-4 py-3 text-right">Bunga</th>
                                <th class="px-4 py-3 text-right">
                                    Total Angsuran
                                </th>
                                <th class="px-4 py-3 text-right">Sisa Pokok</th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Pokok
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Bunga
                                </th>
                                <th class="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if schedules.length === 0}
                                <tr>
                                    <td
                                        colspan="9"
                                        class="px-4 py-10 text-center text-zinc-500"
                                    >
                                        Belum ada schedule.
                                    </td>
                                </tr>
                            {:else}
                                {#each schedules as row (row.ID)}
                                    <tr class="hover:bg-zinc-50/70">
                                        <td
                                            class="px-4 py-2.5 font-medium tabular-nums"
                                        >
                                            {row.INSTALLMENT_COUNT}
                                        </td>
                                        <td class="px-4 py-2.5 tabular-nums">
                                            {formatDate(row.PAYMENT_DATE)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.PRINCIPAL)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.INTEREST)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right font-medium tabular-nums"
                                        >
                                            {formatIDR(row.INSTALLMENT)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.PRINCIPAL_REMAINS)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums text-emerald-700"
                                        >
                                            {formatIDR(
                                                row.PAYMENT_VALUE_PRINCIPAL,
                                            )}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums text-emerald-700"
                                        >
                                            {formatIDR(
                                                row.PAYMENT_VALUE_INTEREST,
                                            )}
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <Badge
                                                variant={row.PAID_FLAG ===
                                                "PAID"
                                                    ? "success"
                                                    : "default"}
                                            >
                                                {row.PAID_FLAG || "UNPAID"}
                                            </Badge>
                                        </td>
                                    </tr>
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        {/if}

        <!-- Tab 3: Arrears -->
        {#if activeTab === "arrears"}
            <Card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500"
                        >
                            <tr>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Start Date</th>
                                <th class="px-4 py-3">End Date</th>
                                <th class="px-4 py-3 text-right">
                                    Tunggakan Pokok
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Tunggakan Bunga
                                </th>
                                <th class="px-4 py-3 text-right">Denda</th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Pokok
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Bunga
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Denda
                                </th>
                                <th class="px-4 py-3">Trns Code</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if arrears.length === 0}
                                <tr>
                                    <td
                                        colspan="10"
                                        class="px-4 py-10 text-center text-zinc-500"
                                    >
                                        Tidak ada data arrears.
                                    </td>
                                </tr>
                            {:else}
                                {#each arrears as row (row.ID)}
                                    <tr class="hover:bg-zinc-50/70">
                                        <td class="px-4 py-2.5">
                                            <Badge
                                                variant={row.STATUS_REC === "A"
                                                    ? "danger"
                                                    : "success"}
                                            >
                                                {row.STATUS_REC || "-"}
                                            </Badge>
                                        </td>
                                        <td class="px-4 py-2.5 tabular-nums">
                                            {formatDate(row.START_DATE)}
                                        </td>
                                        <td class="px-4 py-2.5 tabular-nums">
                                            {formatDate(row.END_DATE)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.PAST_DUE_PCPL)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.PAST_DUE_INTRST)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.PAST_DUE_PENALTY)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums text-emerald-700"
                                        >
                                            {formatIDR(row.PAID_PCPL)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums text-emerald-700"
                                        >
                                            {formatIDR(row.PAID_INT)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums text-emerald-700"
                                        >
                                            {formatIDR(row.PAID_PENALTY)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-xs text-zinc-500"
                                        >
                                            {row.TRNS_CODE || "-"}
                                        </td>
                                    </tr>
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        {/if}

        <!-- Tab 4: Kwitansi History -->
        {#if activeTab === "kwitansi"}
            <Card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500"
                        >
                            <tr>
                                <th class="px-4 py-3">No. Transaksi</th>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Tipe / Metode</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Pokok
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Bunga
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Bayar Denda
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Total Bayar
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if kwitansi.length === 0}
                                <tr>
                                    <td
                                        colspan="8"
                                        class="px-4 py-10 text-center text-zinc-500"
                                    >
                                        Belum ada riwayat kwitansi.
                                    </td>
                                </tr>
                            {:else}
                                {#each kwitansi as row (row.ID)}
                                    <tr class="hover:bg-zinc-50/70">
                                        <td
                                            class="px-4 py-2.5 font-medium tabular-nums"
                                        >
                                            {row.NO_TRANSAKSI || "-"}
                                        </td>
                                        <td class="px-4 py-2.5 tabular-nums">
                                            {formatDate(
                                                row.TGL_TRANSAKSI ||
                                                    row.CREATED_AT,
                                            )}
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <div
                                                class="text-xs font-medium text-zinc-800"
                                            >
                                                {row.PAYMENT_TYPE || "-"}
                                            </div>
                                            <div class="text-xs text-zinc-500">
                                                {row.METODE_PEMBAYARAN || "-"}
                                            </div>
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <Badge
                                                variant={row.STTS_PAYMENT ===
                                                "CANCEL"
                                                    ? "danger"
                                                    : "success"}
                                            >
                                                {row.STTS_PAYMENT || "-"}
                                            </Badge>
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.BAYAR_POKOK)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.BAYAR_BUNGA)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right tabular-nums"
                                        >
                                            {formatIDR(row.BAYAR_DENDA)}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 text-right font-semibold tabular-nums"
                                        >
                                            {formatIDR(row.TOTAL_BAYAR)}
                                        </td>
                                    </tr>
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        {/if}
    </div>
</SidebarLayout>

<!-- Modal Nonaktifkan Manual (CL / BL / PT) -->
{#if showModal}
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-4"
    >
        <Card class="w-full max-w-md p-6">
            <h2 class="text-base font-semibold text-zinc-950">
                Nonaktifkan Credit Manual
            </h2>
            <p class="mt-1 text-xs text-zinc-500">
                Pilih status akhir (`STATUS_REC`) untuk kontrak <span
                    class="font-medium text-zinc-900"
                >
                    {credit.LOAN_NUMBER}
                </span>. Status akan diubah menjadi non-aktif (`D`).
            </p>

            <form onsubmit={submitDeactivate} class="mt-4 space-y-3">
                {#each statusOptions as opt}
                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors {deactivateForm.status_rec ===
                        opt.code
                            ? 'border-zinc-900 bg-zinc-50'
                            : 'border-zinc-200 hover:bg-zinc-50/70'}"
                    >
                        <input
                            type="radio"
                            name="status_rec"
                            value={opt.code}
                            bind:group={deactivateForm.status_rec}
                            class="mt-0.5 accent-zinc-900"
                        />
                        <div>
                            <div class="text-sm font-medium text-zinc-900">
                                {opt.title}
                            </div>
                            <div class="text-xs text-zinc-500">{opt.desc}</div>
                        </div>
                    </label>
                {/each}

                {#if deactivateForm.errors.status_rec}
                    <p class="text-xs text-rose-600">
                        {deactivateForm.errors.status_rec}
                    </p>
                {/if}

                <div class="flex justify-end gap-2 pt-2">
                    <Button
                        variant="outline"
                        onclick={() => (showModal = false)}
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={deactivateForm.processing}
                    >
                        {deactivateForm.processing
                            ? "Menyimpan..."
                            : `Nonaktifkan (${deactivateForm.status_rec})`}
                    </Button>
                </div>
            </form>
        </Card>
    </div>
{/if}
