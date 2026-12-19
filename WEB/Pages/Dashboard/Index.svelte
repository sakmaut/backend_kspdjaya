<script>
    import { router } from "@inertiajs/svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";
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
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-zinc-950">
                    Dashboard KSP Djaya
                </h1>
                <p class="text-xs text-zinc-500">
                    Ringkasan portofolio kredit &amp; pembayaran · Cache terakhir: {cachedAt || "-"}
                </p>
            </div>

            <div class="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    onclick={refreshData}
                    disabled={refreshing}
                >
                    {refreshing ? "Menyegarkan..." : "↻ Refresh Data"}
                </Button>
                <Button
                    variant="default"
                    size="sm"
                    onclick={() => router.visit("/credits")}
                    class="bg-emerald-700 hover:bg-emerald-800 text-white"
                >
                    Lihat Data Credit →
                </Button>
            </div>
        </div>

        <!-- KPI Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">Total Customer</p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-zinc-950 tabular-nums">
                    {formatNumber(kpis.total_customers)}
                </p>
                <p class="mt-1 text-xs text-zinc-400">
                    Total kontrak tercatat: {formatNumber(kpis.total_credits)}
                </p>
            </Card>

            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">Credit Aktif</p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-emerald-700 tabular-nums">
                    {formatNumber(kpis.active_credits)}
                </p>
                <p class="mt-1 text-xs text-zinc-500 tabular-nums">
                    Plafond: {formatCompact(kpis.active_plafond)}
                </p>
            </Card>

            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">
                    Pembayaran Bulan Ini (PAID)
                </p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-zinc-950 tabular-nums">
                    {formatCompact(kpis.monthly_payment_amount)}
                </p>
                <p class="mt-1 text-xs text-zinc-500 tabular-nums">
                    {formatNumber(kpis.monthly_payment_count)} transaksi lunas
                </p>
            </Card>

            <Card class="p-5">
                <p class="text-xs font-medium text-zinc-500">
                    Menunggu Approval
                </p>
                <p class="mt-2 text-2xl font-bold tracking-tight tabular-nums {kpis.pending_approvals > 0 ? 'text-amber-600' : 'text-zinc-950'}">
                    {formatNumber(kpis.pending_approvals)}
                </p>
                <p class="mt-1 text-xs text-zinc-400">
                    Status PENDING &amp; WAITING CANCEL
                </p>
            </Card>
        </div>

        <!-- Charts Row -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <!-- 7-Day Payment Bar Chart -->
            <Card class="p-5 lg:col-span-2">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-950">
                            Trend Pembayaran 7 Hari Terakhir
                        </h2>
                        <p class="text-xs text-zinc-500">
                            Nominal transaksi berstatus PAID per hari
                        </p>
                    </div>
                </div>

                <div class="flex h-52 items-end gap-3 pt-4">
                    {#each dailyTrend as day}
                        {@const heightPct = Math.max(4, Math.round((day.amount / maxDailyAmount) * 100))}
                        <div class="flex flex-1 flex-col items-center gap-1.5 h-full justify-end">
                            <span class="text-[10px] font-medium text-zinc-500 tabular-nums">
                                {day.amount > 0 ? formatCompact(day.amount) : "0"}
                            </span>
                            <div
                                title={`${day.date}: ${formatNumber(day.amount)} (${day.count} trx)`}
                                class="w-full max-w-11 rounded-t-lg bg-emerald-600/85 hover:bg-emerald-700 transition-all"
                                style={`height: ${day.amount > 0 ? heightPct : 3}%`}
                            ></div>
                            <span class="text-[11px] font-medium text-zinc-600">
                                {day.date}
                            </span>
                        </div>
                    {/each}
                </div>
            </Card>

            <!-- Credit Type Breakdown -->
            <Card class="p-5">
                <h2 class="text-sm font-semibold text-zinc-950">
                    Komposisi Tipe Credit Aktif
                </h2>
                <p class="mb-4 text-xs text-zinc-500">
                    Distribusi kontrak aktif berdasarkan pola bayar
                </p>

                <div class="space-y-4">
                    {#if typeBreakdown.length === 0}
                        <p class="text-xs text-zinc-400">Belum ada data.</p>
                    {:else}
                        {#each typeBreakdown as item}
                            {@const pct = Math.round((item.count / totalActiveByType) * 100)}
                            <div>
                                <div class="mb-1 flex items-center justify-between text-xs">
                                    <span class="font-medium capitalize text-zinc-800">
                                        {item.type.replaceAll("_", " ")}
                                    </span>
                                    <span class="text-zinc-500 tabular-nums">
                                        {formatNumber(item.count)} ({pct}%)
                                    </span>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-zinc-100">
                                    <div
                                        class="h-full rounded-full bg-emerald-600"
                                        style={`width: ${pct}%`}
                                    ></div>
                                </div>
                                <p class="mt-1 text-[11px] text-zinc-400 tabular-nums">
                                    Plafond: {formatNumber(item.plafond)}
                                </p>
                            </div>
                        {/each}
                    {/if}
                </div>
            </Card>
        </div>

        <!-- Bottom Row: Top Branches & Recent Kwitansi -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <!-- Top 5 Branches -->
            <Card class="p-5">
                <h2 class="text-sm font-semibold text-zinc-950">
                    Top 5 Cabang (Credit Aktif)
                </h2>
                <p class="mb-4 text-xs text-zinc-500">
                    Berdasarkan jumlah kontrak aktif
                </p>

                <div class="space-y-3">
                    {#each topBranches as br}
                        {@const pct = Math.round((br.count / maxBranchCount) * 100)}
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <span class="font-medium text-zinc-800 truncate">
                                    {br.branch_name}
                                </span>
                                <span class="font-semibold text-emerald-700 tabular-nums">
                                    {formatNumber(br.count)}
                                </span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div
                                    class="h-full rounded-full bg-emerald-500"
                                    style={`width: ${pct}%`}
                                ></div>
                            </div>
                        </div>
                    {/each}
                </div>
            </Card>

            <!-- Recent Kwitansi -->
            <Card class="p-5 lg:col-span-2">
                <div class="mb-3 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-950">
                            Transaksi Kwitansi Terbaru
                        </h2>
                        <p class="text-xs text-zinc-500">
                            6 transaksi terakhir yang tercatat
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-zinc-200 bg-zinc-50/80 font-medium text-zinc-500">
                            <tr>
                                <th class="px-3 py-2.5">No. Transaksi</th>
                                <th class="px-3 py-2.5">No. Kontrak</th>
                                <th class="px-3 py-2.5">Debitur</th>
                                <th class="px-3 py-2.5">Tipe</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-3 py-2.5 text-right">Total Bayar</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            {#if recentKwitansi.length === 0}
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-zinc-400">
                                        Belum ada transaksi.
                                    </td>
                                </tr>
                            {:else}
                                {#each recentKwitansi as trx (trx.ID)}
                                    <tr class="hover:bg-zinc-50/70">
                                        <td class="whitespace-nowrap px-3 py-2.5 font-medium tabular-nums text-zinc-900">
                                            {trx.NO_TRANSAKSI || "-"}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2.5 tabular-nums text-zinc-600">
                                            {trx.LOAN_NUMBER || "-"}
                                        </td>
                                        <td class="px-3 py-2.5 text-zinc-800">
                                            {trx.NAMA || "-"}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2.5 capitalize text-zinc-600">
                                            {(trx.PAYMENT_TYPE || "-").replaceAll("_", " ")}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2.5">
                                            <Badge
                                                variant={trx.STTS_PAYMENT === "PAID"
                                                    ? "success"
                                                    : trx.STTS_PAYMENT === "CANCEL" || trx.STTS_PAYMENT === "REJECTED"
                                                      ? "danger"
                                                      : "warning"}
                                            >
                                                {trx.STTS_PAYMENT || "-"}
                                            </Badge>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold tabular-nums text-zinc-900">
                                            {formatNumber(trx.TOTAL_BAYAR)}
                                        </td>
                                    </tr>
                                {/each}
                            {/if}
                        </tbody>
                    </table>
                </div>
            </Card>
        </div>
    </div>
</SidebarLayout>
