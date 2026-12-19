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
        collaterals = [],
        documents = [],
        schedules = [],
        arrears = [],
        kwitansi = [],
        payments = [],
        authUser = "",
        flash = { success: null, error: null },
    } = $props();

    const LOCKED_FIELDS = new Set(["ID", "LOAN_NUMBER", "CUST_CODE", "CR_CREDIT_ID"]);
    const HIDDEN_FIELDS = new Set(["id", "row_id"]);

    function isVisibleField(key) {
        return !HIDDEN_FIELDS.has(String(key).toLowerCase());
    }

    let activeTab = $state("fields");
    let showModal = $state(false);

    // Tab 1: inline edit state for Credit fields
    let isEditingCredit = $state(false);
    let creditDraft = $state({});
    let savingCredit = $state(false);

    // Tab Customer: inline edit state
    let isEditingCustomer = $state(false);
    let customerDraft = $state({});
    let savingCustomer = $state(false);

    // Tab Dokumen & Foto: filter & lightbox preview
    let docCategory = $state("Semua");
    let previewDoc = $state(null);

    // Tab Kwitansi & Payment: expandable detail toggles
    let expandedKwitansiId = $state(null);
    let expandedPaymentId = $state(null);

    // Tab 2/3/4/Jaminan: modal edit state
    let editRowModal = $state(null);
    let savingRow = $state(false);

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

    function startEditCredit() {
        const copy = {};
        for (const [k, v] of Object.entries(credit ?? {})) {
            copy[k] = v ?? "";
        }
        creditDraft = copy;
        isEditingCredit = true;
    }

    function saveCreditFields(e) {
        e.preventDefault();
        savingCredit = true;
        router.put(
            `/credits/${credit.ID}`,
            { fields: creditDraft },
            {
                preserveScroll: true,
                onSuccess: () => {
                    isEditingCredit = false;
                },
                onFinish: () => {
                    savingCredit = false;
                },
            },
        );
    }

    function startEditCustomer() {
        const copy = {};
        for (const [k, v] of Object.entries(customer ?? {})) {
            copy[k] = v ?? "";
        }
        customerDraft = copy;
        isEditingCustomer = true;
    }

    function saveCustomerFields(e) {
        e.preventDefault();
        savingCustomer = true;
        router.put(
            `/credits/${credit.ID}/customer`,
            { fields: customerDraft },
            {
                preserveScroll: true,
                onSuccess: () => {
                    isEditingCustomer = false;
                },
                onFinish: () => {
                    savingCustomer = false;
                },
            },
        );
    }

    function toggleExpandKwitansi(id) {
        expandedKwitansiId = expandedKwitansiId === id ? null : id;
    }

    function toggleExpandPayment(id) {
        expandedPaymentId = expandedPaymentId === id ? null : id;
    }

    function kwitansiBadgeVariant(status) {
        if (status === "PAID") return "success";
        if (status === "CANCEL" || status === "REJECTED") return "danger";
        if (status === "PENDING" || status === "WAITING CANCEL") return "warning";
        return "default";
    }

    function isPdfUrl(url) {
        return String(url ?? "").toLowerCase().includes(".pdf");
    }

    function openEditRow(type, title, row) {
        const draft = {};
        for (const [k, v] of Object.entries(row ?? {})) {
            draft[k] = v ?? "";
        }
        editRowModal = {
            type,
            title,
            rowId: row.ID,
            draft,
        };
    }

    function saveRowEdit(e) {
        e.preventDefault();
        if (!editRowModal) return;
        savingRow = true;
        const { type, rowId, draft } = editRowModal;
        router.put(
            `/credits/${credit.ID}/${type}/${rowId}`,
            { fields: draft },
            {
                preserveScroll: true,
                onSuccess: () => {
                    editRowModal = null;
                },
                onFinish: () => {
                    savingRow = false;
                },
            },
        );
    }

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
        if (
            confirm(
                "Apakah Anda yakin ingin mengaktifkan kembali kontrak kredit ini?",
            )
        ) {
            router.post(
                `/credits/${credit.ID}/activate`,
                {},
                {
                    preserveScroll: true,
                },
            );
        }
    }

    function formatNumber(value) {
        if (value === null || value === undefined || value === "") return "-";
        const num = Number(value);
        if (Number.isNaN(num)) return value;
        return new Intl.NumberFormat("id-ID", {
            maximumFractionDigits: 2,
        }).format(num);
    }

    const AMOUNT_FIELDS = new Set([
        "PCPL_ORI",
        "INTRST_ORI",
        "PAID_PRINCIPAL",
        "PAID_INTEREST",
        "PAID_PENALTY",
        "DUE_PRINCIPAL",
        "DUE_INTEREST",
        "DUE_PENALTY",
        "DISCOUNT_PRINCIPAL",
        "DISCOUNT_INTEREST",
        "DISCOUNT_PENALTY",
        "PINALTY_PELUNASAN",
        "DISKON_PINALTY_PELUNASAN",
        "INSTALLMENT",
        "TOTAL_ADMIN",
        "PRINCIPAL",
        "INTEREST",
        "PRINCIPAL_REMAINS",
        "PAYMENT_VALUE_PRINCIPAL",
        "PAYMENT_VALUE_INTEREST",
        "INSUFFICIENT_PAYMENT",
        "PAYMENT_VALUE",
        "PAST_DUE_PCPL",
        "PAST_DUE_INTRST",
        "PAST_DUE_PENALTY",
        "PAID_PCPL",
        "PAID_INT",
        "WOFF_PCPL",
        "WOFF_INT",
        "WOFF_PENALTY",
        "PEMBULATAN",
        "DISKON",
        "KEMBALIAN",
        "JUMLAH_UANG",
        "TOTAL_BAYAR",
        "BAYAR_POKOK",
        "DISKON_POKOK",
        "BAYAR_BUNGA",
        "DISKON_BUNGA",
        "BAYAR_DENDA",
        "DISKON_DENDA",
        "ORIGINAL_AMOUNT",
        "OS_AMOUNT",
    ]);

    function formatCell(val, col = "") {
        if (val === null || val === undefined || val === "") return "-";
        if (col && AMOUNT_FIELDS.has(col.toUpperCase())) {
            return formatNumber(val);
        }
        return val;
    }

    function statusVariant(st, rec) {
        if (st === "A") return "success";
        if (rec === "BL" || rec === "CANCEL" || st === "D" || st === "C")
            return "danger";
        return "default";
    }

    const creditEntries = $derived(
        Object.entries(credit ?? {}).filter(([key]) => isVisibleField(key)),
    );
    const customerEntries = $derived(
        Object.entries(customer ?? {}).filter(([key]) => isVisibleField(key)),
    );
    const collateralColumns = $derived(
        collaterals.length > 0
            ? Object.keys(collaterals[0]).filter(isVisibleField)
            : [],
    );
    const docCategories = $derived([
        "Semua",
        ...Array.from(new Set(documents.map((d) => d.category))),
    ]);
    const filteredDocs = $derived(
        docCategory === "Semua"
            ? documents
            : documents.filter((d) => d.category === docCategory),
    );
    const SCHEDULE_PRIORITY_ORDER = [
        "INSTALLMENT_COUNT",
        "PAYMENT_DATE",
        "PAID_FLAG",
        "PRINCIPAL",
        "INTEREST",
        "INSTALLMENT",
        "PAYMENT_VALUE_PRINCIPAL",
        "PAYMENT_VALUE_INTEREST",
        "PAYMENT_VALUE",
        "INSUFFICIENT_PAYMENT",
        "PRINCIPAL_REMAINS",
        "DISCOUNT_PRINCIPAL",
        "DISCOUNT_INTEREST",
        "LOAN_NUMBER",
    ];

    const scheduleColumns = $derived.by(() => {
        if (schedules.length === 0) return [];
        const keys = Object.keys(schedules[0]).filter(isVisibleField);
        const rank = new Map(SCHEDULE_PRIORITY_ORDER.map((k, i) => [k, i]));
        return [...keys].sort((a, b) => {
            const ra = rank.has(a) ? rank.get(a) : 999;
            const rb = rank.has(b) ? rank.get(b) : 999;
            return ra - rb;
        });
    });
    const arrearsColumns = $derived(
        arrears.length > 0
            ? Object.keys(arrears[0]).filter(isVisibleField)
            : [],
    );
    const kwitansiColumns = $derived(
        kwitansi.length > 0
            ? Object.keys(kwitansi[0]).filter(
                  (k) => isVisibleField(k) && k !== "attachment_url",
              )
            : [],
    );
    const customerDocs = $derived(
        documents.filter((d) => d.category === "Customer"),
    );
    const collateralDocs = $derived(
        documents.filter((d) => d.category === "Jaminan"),
    );
    const paymentColumns = $derived(
        payments.length > 0
            ? Object.keys(payments[0]).filter(
                  (key) => isVisibleField(key) && key !== "details",
              )
            : [],
    );
</script>

<SidebarLayout {authUser}>
    <div class="space-y-5">
        <!-- Back Button Outside Card -->
        <div>
            <button
                type="button"
                onclick={() => router.visit("/credits")}
                class="inline-flex items-center gap-2 rounded-full border border-zinc-200/80 bg-white px-3.5 py-1.5 text-xs font-medium text-zinc-600 shadow-2xs transition-colors hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
                <span>Kembali ke Daftar Credit</span>
            </button>
        </div>

        <!-- Top Header Card -->
        <Card class="flex flex-wrap items-center justify-between gap-4 p-4">
            <div>
                <div class="flex items-center gap-2">
                    <h1
                        class="text-lg font-bold tracking-tight text-zinc-950 tabular-nums"
                    >
                        {credit.LOAN_NUMBER || "-"}
                    </h1>
                    <Badge
                        variant={statusVariant(
                            credit.STATUS,
                            credit.STATUS_REC,
                        )}
                    >
                        {credit.STATUS ?? "-"} · {credit.STATUS_REC ?? "-"}
                    </Badge>
                </div>
                <p class="text-xs text-zinc-500">
                    Order: {credit.ORDER_NUMBER || "-"} · Debitur: {customer?.NAME ??
                        "-"} ({credit.CUST_CODE || "-"})
                </p>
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
        </Card>

        {#if flash?.success}
            <div
                class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
            >
                {flash.success}
            </div>
        {/if}

        {#if flash?.error}
            <div
                class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
            >
                {flash.error}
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
                    {formatNumber(credit.PCPL_ORI)}
                </p>
                <p class="text-xs text-zinc-500 tabular-nums">
                    {formatNumber(credit.INSTALLMENT)} / periode
                </p>
            </Card>
            <Card class="p-4">
                <p class="text-xs font-medium text-zinc-500">
                    Terbayar (Pokok / Bunga)
                </p>
                <p
                    class="mt-1 text-sm font-semibold text-emerald-700 tabular-nums"
                >
                    {formatNumber(credit.PAID_PRINCIPAL)}
                </p>
                <p class="text-xs text-zinc-500 tabular-nums">
                    Bunga: {formatNumber(credit.PAID_INTEREST)}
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
            <button
                type="button"
                onclick={() => (activeTab = "payments")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'payments'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Payment &amp; Detail ({payments.length})
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "customer")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'customer'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Customer
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "collaterals")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'collaterals'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Jaminan ({collaterals.length})
            </button>
            <button
                type="button"
                onclick={() => (activeTab = "documents")}
                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {activeTab ===
                'documents'
                    ? 'bg-white text-zinc-950 shadow-2xs'
                    : 'text-zinc-600 hover:text-zinc-950'}"
            >
                Dokumen &amp; Foto ({documents.length})
            </button>
        </div>

        <!-- Tab 1: All Credit Fields (Editable except ID & LOAN_NUMBER) -->
        {#if activeTab === "fields"}
            <Card class="p-5">
                <div
                    class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-3"
                >
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-950">
                            Semua Field Credit
                        </h2>
                        <p class="text-xs text-zinc-500">
                            Semua field dapat diedit kecuali <span
                                class="font-medium text-zinc-700"
                            >
                                ID
                            </span>
                            dan
                            <span class="font-medium text-zinc-700">
                                LOAN_NUMBER
                            </span>.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        {#if !isEditingCredit}
                            <Button
                                variant="outline"
                                size="sm"
                                // onclick={startEditCredit}
                            >
                                Edit Field Credit
                            </Button>
                        {:else}
                            <Button
                                variant="outline"
                                size="sm"
                                onclick={() => (isEditingCredit = false)}
                                disabled={savingCredit}
                            >
                                Batal
                            </Button>
                            <Button
                                variant="default"
                                size="sm"
                                onclick={saveCreditFields}
                                disabled={savingCredit}
                            >
                                {savingCredit
                                    ? "Menyimpan..."
                                    : "Simpan Perubahan"}
                            </Button>
                        {/if}
                    </div>
                </div>

                {#if !isEditingCredit}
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
                                    {formatCell(val, key)}
                                </div>
                            </div>
                        {/each}
                    </div>
                {:else}
                    <form
                        onsubmit={saveCreditFields}
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        {#each creditEntries as [key]}
                            {@const locked = LOCKED_FIELDS.has(key)}
                            <div
                                class="rounded-lg border border-zinc-200 bg-white px-3 py-2"
                            >
                                <label
                                    for={`credit-${key}`}
                                    class="flex items-center justify-between text-[11px] font-medium uppercase tracking-wide text-zinc-500"
                                >
                                    <span>{key}</span>
                                    {#if locked}
                                        <span
                                            class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] text-zinc-500"
                                        >
                                            LOCKED
                                        </span>
                                    {/if}
                                </label>
                                <input
                                    id={`credit-${key}`}
                                    type="text"
                                    bind:value={creditDraft[key]}
                                    disabled={locked}
                                    class="mt-1 h-8 w-full rounded-md border border-zinc-200 px-2.5 text-sm text-zinc-900 tabular-nums focus:border-zinc-900 focus:outline-none disabled:bg-zinc-100 disabled:text-zinc-500"
                                />
                            </div>
                        {/each}
                    </form>
                {/if}
            </Card>
        {/if}

        <!-- Tab 2: Credit Schedule (All Fields + Edit) -->
        {#if activeTab === "schedules"}
            <Card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="border-b border-zinc-200 bg-zinc-50/80 font-medium text-zinc-500"
                        >
                            <tr>
                                {#each scheduleColumns as col}
                                    <th class="whitespace-nowrap px-3 py-3">
                                        {col}
                                    </th>
                                {/each}
                                {#if scheduleColumns.length > 0}
                                    <th
                                        class="sticky right-0 bg-zinc-50 px-3 py-3 text-right"
                                    >
                                        Aksi
                                    </th>
                                {/if}
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if schedules.length === 0}
                                <tr>
                                    <td
                                        colspan={Math.max(
                                            scheduleColumns.length + 1,
                                            1,
                                        )}
                                        class="px-4 py-10 text-center text-sm text-zinc-500"
                                    >
                                        Belum ada schedule.
                                    </td>
                                </tr>
                            {:else}
                                {#each schedules as row (row.ID)}
                                    <tr class="hover:bg-zinc-50/70">
                                        {#each scheduleColumns as col}
                                            <td
                                                class="whitespace-nowrap px-2.5 py-2 tabular-nums {AMOUNT_FIELDS.has(
                                                    col.toUpperCase(),
                                                )
                                                    ? 'text-right'
                                                    : ''} text-zinc-800"
                                            >
                                                {#if col === "PAID_FLAG"}
                                                    <Badge
                                                        variant={row.PAID_FLAG ===
                                                        "PAID"
                                                            ? "success"
                                                            : row.PAID_FLAG ===
                                                                "PENDING"
                                                              ? "warning"
                                                              : "default"}
                                                    >
                                                        {row.PAID_FLAG ||
                                                            "UNPAID"}
                                                    </Badge>
                                                {:else}
                                                    {formatCell(row[col], col)}
                                                {/if}
                                            </td>
                                        {/each}
                                        <td
                                            class="sticky right-0 bg-white px-3 py-2.5 text-right"
                                        >
                                            <Button
                                                variant="outline"
                                                size="icon"
                                                title="Edit Schedule"
                                                onclick={() =>
                                                    openEditRow(
                                                        "schedules",
                                                        `Edit Schedule Angsuran Ke-${row.INSTALLMENT_COUNT ?? ""}`,
                                                        row,
                                                    )}
                                            >
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </Button>
                                        </td>
                                    </tr>
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        {/if}

        <!-- Tab 3: Arrears (All Fields + Edit) -->
        {#if activeTab === "arrears"}
            <Card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="border-b border-zinc-200 bg-zinc-50/80 font-medium text-zinc-500"
                        >
                            <tr>
                                {#each arrearsColumns as col}
                                    <th class="whitespace-nowrap px-3 py-3">
                                        {col}
                                    </th>
                                {/each}
                                {#if arrearsColumns.length > 0}
                                    <th
                                        class="sticky right-0 bg-zinc-50 px-3 py-3 text-right"
                                    >
                                        Aksi
                                    </th>
                                {/if}
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if arrears.length === 0}
                                <tr>
                                    <td
                                        colspan={Math.max(
                                            arrearsColumns.length + 1,
                                            1,
                                        )}
                                        class="px-4 py-10 text-center text-sm text-zinc-500"
                                    >
                                        Tidak ada data arrears.
                                    </td>
                                </tr>
                            {:else}
                                {#each arrears as row (row.ID)}
                                    <tr class="hover:bg-zinc-50/70">
                                        {#each arrearsColumns as col}
                                            <td
                                                class="whitespace-nowrap px-3 py-2.5 tabular-nums {AMOUNT_FIELDS.has(
                                                    col.toUpperCase(),
                                                )
                                                    ? 'text-right'
                                                    : ''} text-zinc-800"
                                            >
                                                {formatCell(row[col], col)}
                                            </td>
                                        {/each}
                                        <td
                                            class="sticky right-0 bg-white px-3 py-2.5 text-right"
                                        >
                                            <Button
                                                variant="outline"
                                                size="icon"
                                                title="Edit Arrears"
                                                onclick={() =>
                                                    openEditRow(
                                                        "arrears",
                                                        `Edit Arrears (${row.TRNS_CODE ?? row.START_DATE ?? ""})`,
                                                        row,
                                                    )}
                                            >
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </Button>
                                        </td>
                                    </tr>
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        {/if}

        <!-- Tab 4: Kwitansi History (Clean Summary + Expandable All Fields + Edit) -->
        {#if activeTab === "kwitansi"}
            <Card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-zinc-200 bg-zinc-50/80 font-medium text-zinc-500">
                            <tr>
                                <th class="whitespace-nowrap px-4 py-3">No. Transaksi</th>
                                <th class="whitespace-nowrap px-4 py-3">Tanggal</th>
                                <th class="whitespace-nowrap px-4 py-3">Tipe / Metode</th>
                                <th class="whitespace-nowrap px-4 py-3">Status</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Pokok</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Bunga</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Denda</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Total Bayar</th>
                                <th class="whitespace-nowrap px-4 py-3">Bukti</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if kwitansi.length === 0}
                                <tr>
                                    <td colspan="10" class="px-4 py-10 text-center text-sm text-zinc-500">
                                        Belum ada riwayat kwitansi.
                                    </td>
                                </tr>
                            {:else}
                                {#each kwitansi as row (row.ID)}
                                    {@const isExpanded = expandedKwitansiId === row.ID}
                                    <tr class="hover:bg-zinc-50/70">
                                        <td class="whitespace-nowrap px-4 py-3 font-semibold text-zinc-900 tabular-nums">
                                            {row.NO_TRANSAKSI || "-"}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 tabular-nums text-zinc-600">
                                            {String(row.TGL_TRANSAKSI || row.CREATED_AT || "-").slice(0, 16)}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <div class="font-medium capitalize text-zinc-800">
                                                {(row.PAYMENT_TYPE || "-").replaceAll("_", " ")}
                                            </div>
                                            <div class="text-[11px] uppercase text-zinc-400">
                                                {row.METODE_PEMBAYARAN || "-"}
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <Badge variant={kwitansiBadgeVariant(row.STTS_PAYMENT)}>
                                                {row.STTS_PAYMENT || "-"}
                                            </Badge>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-zinc-800">
                                            {formatNumber(row.BAYAR_POKOK)}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-zinc-800">
                                            {formatNumber(row.BAYAR_BUNGA)}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-zinc-800">
                                            {formatNumber(row.BAYAR_DENDA)}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-emerald-700">
                                            {formatNumber(row.TOTAL_BAYAR || row.JUMLAH_UANG)}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            {#if row.attachment_url}
                                                <button
                                                    type="button"
                                                    onclick={() =>
                                                        (previewDoc = {
                                                            category: "Pembayaran",
                                                            type: `Bukti Bayar (${row.NO_TRANSAKSI || "-"})`,
                                                            url: row.attachment_url,
                                                        })}
                                                    class="inline-flex items-center rounded-md border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-medium text-emerald-700 hover:bg-emerald-100"
                                                >
                                                    Lihat Bukti
                                                </button>
                                            {:else}
                                                <span class="text-zinc-400">-</span>
                                            {/if}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onclick={() => toggleExpandKwitansi(row.ID)}
                                                >
                                                    {isExpanded ? "Tutup" : "Detail"}
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="icon"
                                                    title="Edit Kwitansi"
                                                    onclick={() =>
                                                        openEditRow(
                                                            "kwitansi",
                                                            `Edit Kwitansi (${row.NO_TRANSAKSI ?? ""})`,
                                                            row,
                                                        )}
                                                >
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                    </svg>
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                    {#if isExpanded}
                                        <tr class="bg-zinc-50/70">
                                            <td colspan="10" class="px-4 py-4">
                                                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5">
                                                    {#each kwitansiColumns as col}
                                                        <div class="rounded-md border border-zinc-200/80 bg-white px-2.5 py-1.5">
                                                            <div class="text-[10px] font-medium uppercase tracking-wide text-zinc-400">
                                                                {col}
                                                            </div>
                                                            <div class="mt-0.5 break-all text-xs font-medium text-zinc-800 tabular-nums">
                                                                {formatCell(row[col], col)}
                                                            </div>
                                                        </div>
                                                    {/each}
                                                </div>
                                            </td>
                                        </tr>
                                    {/if}
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        {/if}

        <!-- Tab 5: Payment & Payment Detail (Clean Cards + Expandable Raw Fields) -->
        {#if activeTab === "payments"}
            <div class="space-y-4">
                {#if payments.length === 0}
                    <Card class="p-10 text-center text-sm text-zinc-500">
                        Belum ada riwayat payment.
                    </Card>
                {:else}
                    {#each payments as pay (pay.ID)}
                        {@const isPayExpanded = expandedPaymentId === pay.ID}
                        <Card class="overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 bg-zinc-50/80 px-4 py-3">
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <span class="text-sm font-bold text-zinc-950 tabular-nums">
                                        {pay.INVOICE || pay.NO_TRX || "-"}
                                    </span>
                                    <Badge variant={pay.STTS_RCRD === "CANCEL" ? "danger" : "success"}>
                                        {pay.STTS_RCRD || "-"}
                                    </Badge>
                                    <span class="text-xs font-medium text-zinc-600">
                                        {pay.TITLE || pay.ACC_KEY || "-"}
                                    </span>
                                    <span class="rounded bg-zinc-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-zinc-600">
                                        {pay.PAYMENT_METHOD || "-"}
                                    </span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-sm font-bold text-emerald-700 tabular-nums">
                                        {formatNumber(pay.ORIGINAL_AMOUNT)}
                                    </span>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onclick={() => toggleExpandPayment(pay.ID)}
                                    >
                                        {isPayExpanded ? "Sembunyikan Field" : "Semua Field"}
                                    </Button>
                                </div>
                            </div>

                            <!-- Compact Summary Strip -->
                            <div class="grid grid-cols-2 gap-3 border-b border-zinc-100 bg-white px-4 py-3 text-xs sm:grid-cols-4">
                                <div>
                                    <span class="block text-[10px] font-medium uppercase text-zinc-400">Entry Date</span>
                                    <span class="font-medium text-zinc-800 tabular-nums">{String(pay.ENTRY_DATE || "-").slice(0, 16)}</span>
                                </div>
                                <div>
                                    <span class="block text-[10px] font-medium uppercase text-zinc-400">Start Date (Tempo)</span>
                                    <span class="font-medium text-zinc-800 tabular-nums">{String(pay.START_DATE || "-").slice(0, 10)}</span>
                                </div>
                                <div>
                                    <span class="block text-[10px] font-medium uppercase text-zinc-400">User / Auth By</span>
                                    <span class="font-medium text-zinc-800">{pay.AUTH_BY || pay.USER_ID || "-"}</span>
                                </div>
                                <div>
                                    <span class="block text-[10px] font-medium uppercase text-zinc-400">Cabang</span>
                                    <span class="font-medium text-zinc-800 tabular-nums">{pay.BRANCH || "-"}</span>
                                </div>
                            </div>

                            {#if isPayExpanded}
                                <div class="border-b border-zinc-200 bg-zinc-50/60 px-4 py-3">
                                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                        {#each paymentColumns as col}
                                            <div class="rounded-md border border-zinc-200/80 bg-white px-2.5 py-1.5">
                                                <div class="text-[10px] font-medium uppercase tracking-wide text-zinc-400">{col}</div>
                                                <div class="mt-0.5 break-all text-xs font-medium text-zinc-800 tabular-nums">
                                                    {formatCell(pay[col], col)}
                                                </div>
                                            </div>
                                        {/each}
                                    </div>
                                </div>
                            {/if}

                            <div class="bg-white px-4 py-3">
                                <p class="mb-2 text-[11px] font-semibold uppercase tracking-wide text-zinc-500">
                                    Payment Detail ({pay.details?.length ?? 0})
                                </p>
                                {#if !pay.details || pay.details.length === 0}
                                    <p class="text-xs text-zinc-400">Tidak ada detail item.</p>
                                {:else}
                                    <div class="overflow-x-auto rounded-lg border border-zinc-200">
                                        <table class="w-full text-left text-xs">
                                            <thead class="border-b border-zinc-200 bg-zinc-50 font-medium text-zinc-500">
                                                <tr>
                                                    <th class="px-3 py-2">Komponen (ACC_KEYS)</th>
                                                    <th class="px-3 py-2 text-right">Nominal</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-zinc-200">
                                                {#each pay.details as det (det.ID)}
                                                    <tr class="hover:bg-zinc-50/70">
                                                        <td class="px-3 py-2 font-medium text-zinc-800">
                                                            {(det.ACC_KEYS || "-").replaceAll("_", " ")}
                                                        </td>
                                                        <td class="px-3 py-2 text-right font-semibold tabular-nums text-zinc-900">
                                                            {formatNumber(det.ORIGINAL_AMOUNT)}
                                                        </td>
                                                    </tr>
                                                {/each}
                                            </tbody>
                                        </table>
                                    </div>
                                {/if}
                            </div>
                        </Card>
                    {/each}
                {/if}
            </div>
        {/if}

        <!-- Tab 6: Customer (View & Inline Edit + KTP/KK/Foto Nasabah) -->
        {#if activeTab === "customer"}
            <div class="space-y-4">
                {#if customerDocs.length > 0}
                    <Card class="p-5">
                        <h3 class="mb-3 text-sm font-semibold text-zinc-950">
                            Foto Dokumen Customer (KTP, KK, Foto Nasabah)
                        </h3>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            {#each customerDocs as doc (doc.id + doc.url)}
                                <button
                                    type="button"
                                    onclick={() => (previewDoc = doc)}
                                    class="group overflow-hidden rounded-lg border border-zinc-200 bg-white text-left transition-shadow hover:shadow-md"
                                >
                                    <div class="aspect-4/3 bg-zinc-100 overflow-hidden">
                                        <img
                                            src={doc.url}
                                            alt={doc.type}
                                            loading="lazy"
                                            class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105"
                                        />
                                    </div>
                                    <div class="px-2.5 py-2 text-[11px] font-semibold text-zinc-800 truncate">
                                        {doc.type}
                                    </div>
                                </button>
                            {/each}
                        </div>
                    </Card>
                {/if}

                <Card class="p-5">
                {#if !customer}
                    <p class="py-8 text-center text-sm text-zinc-500">
                        Data customer tidak ditemukan.
                    </p>
                {:else}
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-3">
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-950">
                                Data Customer — {customer.NAME ?? "-"}
                            </h2>
                            <p class="text-xs text-zinc-500">
                                Semua field dapat diedit kecuali <span class="font-medium text-zinc-700">CUST_CODE</span>.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            {#if !isEditingCustomer}
                                <Button variant="outline" size="sm" onclick={startEditCustomer}>
                                    Edit Customer
                                </Button>
                            {:else}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onclick={() => (isEditingCustomer = false)}
                                    disabled={savingCustomer}
                                >
                                    Batal
                                </Button>
                                <Button
                                    variant="default"
                                    size="sm"
                                    onclick={saveCustomerFields}
                                    disabled={savingCustomer}
                                >
                                    {savingCustomer ? "Menyimpan..." : "Simpan Customer"}
                                </Button>
                            {/if}
                        </div>
                    </div>

                    {#if !isEditingCustomer}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {#each customerEntries as [key, val]}
                                <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                                    <div class="text-[11px] font-medium uppercase tracking-wide text-zinc-500">
                                        {key}
                                    </div>
                                    <div class="mt-0.5 break-all text-sm font-medium text-zinc-900 tabular-nums">
                                        {formatCell(val, key)}
                                    </div>
                                </div>
                            {/each}
                        </div>
                    {:else}
                        <form onsubmit={saveCustomerFields} class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {#each customerEntries as [key]}
                                {@const locked = LOCKED_FIELDS.has(key)}
                                <div class="rounded-lg border border-zinc-200 bg-white px-3 py-2">
                                    <label
                                        for={`cust-${key}`}
                                        class="flex items-center justify-between text-[11px] font-medium uppercase tracking-wide text-zinc-500"
                                    >
                                        <span>{key}</span>
                                        {#if locked}
                                            <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] text-zinc-500">LOCKED</span>
                                        {/if}
                                    </label>
                                    <input
                                        id={`cust-${key}`}
                                        type="text"
                                        bind:value={customerDraft[key]}
                                        disabled={locked}
                                        class="mt-1 h-8 w-full rounded-md border border-zinc-200 px-2.5 text-sm text-zinc-900 tabular-nums focus:border-emerald-600 focus:outline-none disabled:bg-zinc-100 disabled:text-zinc-500"
                                    />
                                </div>
                            {/each}
                        </form>
                    {/if}
                {/if}
            </Card>
            </div>
        {/if}

        <!-- Tab 7: Jaminan / Collateral + Foto Jaminan -->
        {#if activeTab === "collaterals"}
            <div class="space-y-4">
                {#if collateralDocs.length > 0}
                    <Card class="p-5">
                        <h3 class="mb-3 text-sm font-semibold text-zinc-950">
                            Foto Jaminan (Depan, Belakang, Kanan, Kiri, STNK/BPKB)
                        </h3>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            {#each collateralDocs as doc (doc.id + doc.url)}
                                <button
                                    type="button"
                                    onclick={() => (previewDoc = doc)}
                                    class="group overflow-hidden rounded-lg border border-zinc-200 bg-white text-left transition-shadow hover:shadow-md"
                                >
                                    <div class="aspect-4/3 bg-zinc-100 overflow-hidden">
                                        <img
                                            src={doc.url}
                                            alt={doc.type}
                                            loading="lazy"
                                            class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105"
                                        />
                                    </div>
                                    <div class="px-2.5 py-2 text-[11px] font-semibold text-zinc-800 truncate">
                                        {doc.type}
                                    </div>
                                </button>
                            {/each}
                        </div>
                    </Card>
                {/if}
                {#if collaterals.length === 0}
                    <Card class="p-10 text-center text-sm text-zinc-500">
                        Belum ada data jaminan untuk kontrak ini.
                    </Card>
                {:else}
                    {#each collaterals as colItem, idx (colItem.ID)}
                        <Card class="p-5">
                            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-semibold text-zinc-950">
                                        Jaminan #{idx + 1} · {colItem.BRAND || ""} {colItem.TYPE || colItem.VEHICLE_TYPE || ""}
                                    </h3>
                                    {#if colItem.POLICE_NUMBER}
                                        <Badge variant="outline">{colItem.POLICE_NUMBER}</Badge>
                                    {/if}
                                    {#if colItem.STATUS}
                                        <Badge variant="success">{colItem.STATUS}</Badge>
                                    {/if}
                                </div>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onclick={() =>
                                        openEditRow(
                                            "collaterals",
                                            `Edit Jaminan (${colItem.POLICE_NUMBER || colItem.BRAND || idx + 1})`,
                                            colItem,
                                        )}
                                >
                                    Edit Jaminan
                                </Button>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                {#each collateralColumns as colKey}
                                    <div class="rounded-lg border border-zinc-100 bg-zinc-50/70 px-3 py-2">
                                        <div class="text-[11px] font-medium uppercase tracking-wide text-zinc-500">
                                            {colKey}
                                        </div>
                                        <div class="mt-0.5 break-all text-sm font-medium text-zinc-900 tabular-nums">
                                            {formatCell(colItem[colKey], colKey)}
                                        </div>
                                    </div>
                                {/each}
                            </div>
                        </Card>
                    {/each}
                {/if}
            </div>
        {/if}

        <!-- Tab 8: Dokumen & Foto (KTP, KK, Jaminan, Survey, Bukti Bayar) -->
        {#if activeTab === "documents"}
            <Card class="p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-950">
                            Dokumen &amp; Foto ({filteredDocs.length})
                        </h2>
                        <p class="text-xs text-zinc-500">
                            Klik gambar untuk memperbesar (KTP, KK, Foto Nasabah, Jaminan, Survey, &amp; Bukti Pembayaran).
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        {#each docCategories as cat}
                            <button
                                type="button"
                                onclick={() => (docCategory = cat)}
                                class="rounded-full px-3 py-1 text-xs font-medium transition-colors {docCategory === cat
                                    ? 'bg-emerald-700 text-white'
                                    : 'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'}"
                            >
                                {cat}
                            </button>
                        {/each}
                    </div>
                </div>

                {#if filteredDocs.length === 0}
                    <p class="py-10 text-center text-sm text-zinc-500">
                        Belum ada dokumen atau foto pada kategori ini.
                    </p>
                {:else}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {#each filteredDocs as doc (doc.id + doc.url)}
                            <div class="group overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-2xs transition-shadow hover:shadow-md">
                                <div class="relative aspect-4/3 bg-zinc-100 overflow-hidden">
                                    {#if isPdfUrl(doc.url)}
                                        <a
                                            href={doc.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="flex h-full w-full flex-col items-center justify-center gap-2 text-zinc-600 hover:text-emerald-700"
                                        >
                                            <span class="rounded-lg bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-700">PDF</span>
                                            <span class="text-xs font-medium">Buka Dokumen PDF</span>
                                        </a>
                                    {:else}
                                        <button
                                            type="button"
                                            onclick={() => (previewDoc = doc)}
                                            class="h-full w-full cursor-zoom-in"
                                        >
                                            <img
                                                src={doc.url}
                                                alt={doc.type}
                                                loading="lazy"
                                                class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105"
                                            />
                                        </button>
                                    {/if}
                                    <span class="absolute top-2 left-2 rounded-md bg-zinc-950/75 px-2 py-0.5 text-[10px] font-medium text-white backdrop-blur-xs">
                                        {doc.category}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between gap-2 px-3 py-2.5">
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-zinc-900">
                                            {doc.type}
                                        </p>
                                        {#if doc.created_at}
                                            <p class="text-[11px] text-zinc-400 tabular-nums">
                                                {String(doc.created_at).slice(0, 16)}
                                            </p>
                                        {/if}
                                    </div>
                                    <a
                                        href={doc.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="flex-shrink-0 rounded-md border border-zinc-200 px-2 py-1 text-[11px] font-medium text-zinc-600 hover:bg-emerald-50 hover:text-emerald-700"
                                    >
                                        Buka ↗
                                    </a>
                                </div>
                            </div>
                        {/each}
                    </div>
                {/if}
            </Card>
        {/if}
    </div>
</SidebarLayout>

<!-- Lightbox Preview Foto -->
{#if previewDoc}
    <div
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/80 p-4"
    >
        <div class="relative flex max-h-[92vh] max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-3">
                <div class="flex items-center gap-2">
                    <Badge variant="outline">{previewDoc.category}</Badge>
                    <span class="text-sm font-semibold text-zinc-900">{previewDoc.type}</span>
                </div>
                <div class="flex items-center gap-2">
                    <a
                        href={previewDoc.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50"
                    >
                        Tab Baru ↗
                    </a>
                    <Button variant="outline" size="sm" onclick={() => (previewDoc = null)}>
                        ✕
                    </Button>
                </div>
            </div>
            <div class="flex-1 overflow-auto bg-zinc-900 p-4 flex items-center justify-center">
                <img
                    src={previewDoc.url}
                    alt={previewDoc.type}
                    class="max-h-[78vh] max-w-full rounded-lg object-contain"
                />
            </div>
        </div>
    </div>
{/if}

<!-- Modal Edit Row (Schedule / Arrears / Kwitansi) -->
{#if editRowModal}
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-4"
    >
        <Card
            class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden"
        >
            <div
                class="flex items-center justify-between border-b border-zinc-200 px-6 py-4"
            >
                <div>
                    <h2 class="text-base font-semibold text-zinc-950">
                        {editRowModal.title}
                    </h2>
                    <p class="text-xs text-zinc-500">
                        Semua field dapat diedit kecuali <span
                            class="font-medium"
                        >
                            ID
                        </span>
                        dan <span class="font-medium">LOAN_NUMBER</span>.
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    onclick={() => (editRowModal = null)}
                    disabled={savingRow}
                >
                    ✕
                </Button>
            </div>

            <form
                onsubmit={saveRowEdit}
                class="flex flex-1 flex-col overflow-hidden"
            >
                <div
                    class="grid flex-1 grid-cols-1 gap-3 overflow-y-auto p-6 sm:grid-cols-2 lg:grid-cols-3"
                >
                    {#each Object.entries(editRowModal.draft).filter( ([key]) => isVisibleField(key) && key !== "attachment_url", ) as [key]}
                        {@const locked = LOCKED_FIELDS.has(key)}
                        <div
                            class="rounded-lg border border-zinc-200 bg-white px-3 py-2"
                        >
                            <label
                                for={`modal-${key}`}
                                class="flex items-center justify-between text-[11px] font-medium uppercase tracking-wide text-zinc-500"
                            >
                                <span>{key}</span>
                                {#if locked}
                                    <span
                                        class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] text-zinc-500"
                                    >
                                        LOCKED
                                    </span>
                                {/if}
                            </label>
                            <input
                                id={`modal-${key}`}
                                type="text"
                                bind:value={editRowModal.draft[key]}
                                disabled={locked}
                                class="mt-1 h-8 w-full rounded-md border border-zinc-200 px-2.5 text-sm text-zinc-900 tabular-nums focus:border-zinc-900 focus:outline-none disabled:bg-zinc-100 disabled:text-zinc-500"
                            />
                        </div>
                    {/each}
                </div>

                <div
                    class="flex justify-end gap-2 border-t border-zinc-200 bg-zinc-50 px-6 py-3"
                >
                    <Button
                        variant="outline"
                        onclick={() => (editRowModal = null)}
                        disabled={savingRow}
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        variant="default"
                        disabled={savingRow}
                    >
                        {savingRow ? "Menyimpan..." : "Simpan Perubahan"}
                    </Button>
                </div>
            </form>
        </Card>
    </div>
{/if}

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
