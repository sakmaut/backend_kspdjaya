<script>
    import { router } from "@inertiajs/svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";

    let {
        kpis = {
            total_customers: 0,
            total_credits: 0,
            active_credits: 0,
            active_plafond: 0,
            active_paid_principal: 0,
            monthly_payment_count: 0,
            monthly_payment_amount: 0,
            pending_approvals: 0,
        },
        dailyTrend = [],
        typeBreakdown = [],
        topBranches = [],
        recentKwitansi = [],
        cachedAt = "",
        authUser = "",
    } = $props();

    let refreshing = $state(false);
    let trxTab = $state("all"); // all | paid | pending | cancel

    function refreshData() {
        refreshing = true;
        router.get(
            "/",
            { refresh: 1 },
            {
                preserveScroll: true,
                onFinish: () => {
                    refreshing = false;
                },
            },
        );
    }

    function formatNumber(val) {
        return new Intl.NumberFormat("id-ID", {
            maximumFractionDigits: 0,
        }).format(Number(val || 0));
    }

    function formatCompact(val) {
        const n = Number(val || 0);
        if (n >= 1_000_000_000) return `${(n / 1_000_000_000).toFixed(1)} M`;
        if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1)} Jt`;
        if (n >= 1_000) return `${(n / 1_000).toFixed(0)} Rb`;
        return String(n);
    }

    const filteredTransactions = $derived.by(() => {
        if (trxTab === "paid") {
            return recentKwitansi.filter((t) => t.STTS_PAYMENT === "PAID");
        }
        if (trxTab === "pending") {
            return recentKwitansi.filter((t) =>
                ["PENDING", "WAITING CANCEL"].includes(t.STTS_PAYMENT),
            );
        }
        if (trxTab === "cancel") {
            return recentKwitansi.filter((t) =>
                ["CANCEL", "REJECTED"].includes(t.STTS_PAYMENT),
            );
        }
        return recentKwitansi;
    });

    const maxDailyAmount = $derived(
        Math.max(1, ...dailyTrend.map((d) => Number(d.amount || 0))),
    );
    const totalActiveByType = $derived(
        Math.max(
            1,
            typeBreakdown.reduce((acc, item) => acc + Number(item.count || 0), 0),
        ),
    );
    const maxBranchCount = $derived(
        Math.max(1, ...topBranches.map((b) => Number(b.count || 0))),
    );
</script>

<SidebarLayout {authUser}>
    <div class="space-y-6">
        <!-- Title + Action Pills -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-zinc-900">
                    Dashboard
                </h1>
                <span class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium text-zinc-500">
                    Cache: {cachedAt || "-"}
                </span>
            </div>

            <div class="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    onclick={refreshData}
                    disabled={refreshing}
                    class="rounded-xl"
                >
                    {refreshing ? "Menyegarkan..." : "↻ Refresh"}
                </Button>
                <Button
                    variant="default"
                    size="sm"
                    onclick={() => router.visit("/credits")}
                    class="rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white"
                >
                    Data Credit →
                </Button>
            </div>
        </div>

        <!-- 3 Soft Pastel KPI Cards (Inspired by Reference) -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="rounded-2xl bg-sky-50/90 p-5 border border-sky-100/80">
                <p class="text-xs font-semibold text-zinc-600">Total Customer</p>
                <div class="mt-2.5 flex items-center gap-3">
                    <span class="text-3xl font-extrabold tracking-tight text-sky-900 tabular-nums">
                        {formatNumber(kpis.total_customers)}
                    </span>
                    <span class="h-5 w-px bg-sky-200"></span>
                    <div class="text-xs text-zinc-500">
                        Total Kontrak <span class="font-semibold text-zinc-800 tabular-nums">{formatNumber(kpis.total_credits)}</span>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl bg-emerald-50/90 p-5 border border-emerald-100/80">
                <p class="text-xs font-semibold text-zinc-600">Credit Aktif</p>
                <div class="mt-2.5 flex items-center gap-3">
                    <span class="text-3xl font-extrabold tracking-tight text-emerald-700 tabular-nums">
                        {formatNumber(kpis.active_credits)}
                    </span>
                    <span class="h-5 w-px bg-emerald-200"></span>
                    <div class="text-xs text-zinc-500">
                        Plafond <span class="font-semibold text-zinc-800 tabular-nums">{formatCompact(kpis.active_plafond)}</span>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl bg-amber-50/90 p-5 border border-amber-100/80">
                <p class="text-xs font-semibold text-zinc-600">Pembayaran Bulan Ini</p>
                <div class="mt-2.5 flex items-center gap-3">
                    <span class="text-3xl font-extrabold tracking-tight text-amber-700 tabular-nums">
                        {formatCompact(kpis.monthly_payment_amount)}
                    </span>
                    <span class="h-5 w-px bg-amber-200"></span>
                    <div class="text-xs text-zinc-500">
                        {formatNumber(kpis.monthly_payment_count)} lunas ·
                        <span class="font-semibold text-amber-800">{formatNumber(kpis.pending_approvals)} pending</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Clean Underline Tabs + Recent Transactions Table -->
        <div class="rounded-2xl border border-zinc-100 bg-white p-5 shadow-2xs">
            <div class="mb-4 flex flex-wrap items-center gap-6 border-b border-zinc-100">
                <button
                    type="button"
                    onclick={() => (trxTab = "all")}
                    class="border-b-2 pb-3 text-xs font-semibold transition-colors {trxTab === 'all'
                        ? 'border-emerald-700 text-emerald-700'
                        : 'border-transparent text-zinc-400 hover:text-zinc-700'}"
                >
                    Semua Transaksi
                </button>
                <button
                    type="button"
                    onclick={() => (trxTab = "paid")}
                    class="border-b-2 pb-3 text-xs font-semibold transition-colors {trxTab === 'paid'
                        ? 'border-emerald-700 text-emerald-700'
                        : 'border-transparent text-zinc-400 hover:text-zinc-700'}"
                >
                    Lunas (PAID)
                </button>
                <button
                    type="button"
                    onclick={() => (trxTab = "pending")}
                    class="border-b-2 pb-3 text-xs font-semibold transition-colors {trxTab === 'pending'
                        ? 'border-emerald-700 text-emerald-700'
                        : 'border-transparent text-zinc-400 hover:text-zinc-700'}"
                >
                    Menunggu Approval ({kpis.pending_approvals})
                </button>
                <button
                    type="button"
                    onclick={() => (trxTab = "cancel")}
                    class="border-b-2 pb-3 text-xs font-semibold transition-colors {trxTab === 'cancel'
                        ? 'border-emerald-700 text-emerald-700'
                        : 'border-transparent text-zinc-400 hover:text-zinc-700'}"
                >
                    Batal / Ditolak
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[11px] font-semibold text-zinc-400">
                        <tr class="border-b border-zinc-100">
                            <th class="px-3 py-3">No. Transaksi</th>
                            <th class="px-3 py-3">No. Kontrak</th>
                            <th class="px-3 py-3">Debitur</th>
                            <th class="px-3 py-3">Tipe Pembayaran</th>
                            <th class="px-3 py-3 text-right">Total Bayar</th>
                            <th class="px-3 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        {#if filteredTransactions.length === 0}
                            <tr>
                                <td colspan="6" class="px-3 py-10 text-center text-xs text-zinc-400">
                                    Tidak ada transaksi pada tab ini.
                                </td>
                            </tr>
                        {:else}
                            {#each filteredTransactions as trx (trx.ID)}
                                <tr class="transition-colors hover:bg-zinc-50/70">
                                    <td class="whitespace-nowrap px-3 py-3.5 font-semibold text-zinc-800 tabular-nums">
                                        {trx.NO_TRANSAKSI || "-"}
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3.5 text-zinc-500 tabular-nums">
                                        {trx.LOAN_NUMBER || "-"}
                                    </td>
                                    <td class="px-3 py-3.5 font-medium text-zinc-800">
                                        {trx.NAMA || "-"}
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3.5 capitalize text-zinc-500">
                                        {(trx.PAYMENT_TYPE || "-").replaceAll("_", " ")} · {trx.METODE_PEMBAYARAN || "-"}
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3.5 text-right font-semibold text-zinc-800 tabular-nums">
                                        {formatNumber(trx.TOTAL_BAYAR)}
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3.5">
                                        {#if trx.STTS_PAYMENT === "PAID"}
                                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700">
                                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                                                PAID
                                            </span>
                                        {:else if trx.STTS_PAYMENT === "CANCEL" || trx.STTS_PAYMENT === "REJECTED"}
                                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-rose-600">
                                                <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                                                {trx.STTS_PAYMENT}
                                            </span>
                                        {:else}
                                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-600">
                                                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                                                {trx.STTS_PAYMENT || "-"}
                                            </span>
                                        {/if}
                                    </td>
                                </tr>
                            {/each}
                        {/if}
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bottom Analytics: 7-Day Trend + Tipe + Top Cabang -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <Card class="rounded-2xl border-zinc-100 p-5">
                <h2 class="text-sm font-semibold text-zinc-900">Trend Pembayaran 7 Hari</h2>
                <p class="mb-4 text-xs text-zinc-400">Nominal PAID harian</p>
                <div class="flex h-40 items-end gap-2.5 pt-2">
                    {#each dailyTrend as day}
                        {@const heightPct = Math.max(6, Math.round((day.amount / maxDailyAmount) * 100))}
                        <div class="flex flex-1 flex-col items-center gap-1.5 h-full justify-end">
                            <span class="text-[10px] font-medium text-zinc-400 tabular-nums">
                                {day.amount > 0 ? formatCompact(day.amount) : "0"}
                            </span>
                            <div
                                title={`${day.date}: ${formatNumber(day.amount)} (${day.count} trx)`}
                                class="w-full max-w-8 rounded-full bg-emerald-600/85 hover:bg-emerald-700 transition-all"
                                style={`height: ${day.amount > 0 ? heightPct : 4}%`}
                            ></div>
                            <span class="text-[10px] font-medium text-zinc-500">{day.date}</span>
                        </div>
                    {/each}
                </div>
            </Card>

            <Card class="rounded-2xl border-zinc-100 p-5">
                <h2 class="text-sm font-semibold text-zinc-900">Tipe Credit Aktif</h2>
                <p class="mb-4 text-xs text-zinc-400">Komposisi pola bayar</p>
                <div class="space-y-3.5">
                    {#each typeBreakdown as item}
                        {@const pct = Math.round((item.count / totalActiveByType) * 100)}
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <span class="font-medium capitalize text-zinc-700">{item.type.replaceAll("_", " ")}</span>
                                <span class="font-semibold text-zinc-900 tabular-nums">{formatNumber(item.count)} ({pct}%)</span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-emerald-600" style={`width: ${pct}%`}></div>
                            </div>
                        </div>
                    {/each}
                </div>
            </Card>

            <Card class="rounded-2xl border-zinc-100 p-5">
                <h2 class="text-sm font-semibold text-zinc-900">Top 5 Cabang</h2>
                <p class="mb-4 text-xs text-zinc-400">Berdasarkan credit aktif</p>
                <div class="space-y-3">
                    {#each topBranches as br}
                        {@const pct = Math.round((br.count / maxBranchCount) * 100)}
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <span class="truncate font-medium text-zinc-700">{br.branch_name}</span>
                                <span class="font-semibold text-emerald-700 tabular-nums">{formatNumber(br.count)}</span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-emerald-500" style={`width: ${pct}%`}></div>
                            </div>
                        </div>
                    {/each}
                </div>
            </Card>
        </div>
    </div>
</SidebarLayout>
