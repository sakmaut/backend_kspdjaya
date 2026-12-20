<script>
    import Card from "./Card.svelte";

    let {
        columns = [],
        items = [],
        loading = false,
        emptyText = "Tidak ada data ditemukan.",
        loadingText = "Memuat data...",
        keyField = "id",
        onRowClick = undefined,
        toolbar = undefined,
        row,
        mobileRow = undefined,
        footer = undefined,
    } = $props();

    function alignClass(align) {
        if (align === "right") return "text-right";
        if (align === "center") return "text-center";
        return "text-left";
    }
</script>

<Card class="overflow-hidden border-zinc-200/80 shadow-xs">
    {#if toolbar}
        <div class="border-b border-zinc-100 bg-white p-4 sm:p-5">
            {@render toolbar()}
        </div>
    {/if}

    {#if mobileRow}
        <!-- Mobile Card List -->
        <div class="md:hidden divide-y divide-zinc-100 bg-white">
            {#if loading}
                <div class="px-4 py-10 text-center text-xs text-zinc-400">
                    {loadingText}
                </div>
            {:else if items.length === 0}
                <div class="px-4 py-12 text-center text-xs text-zinc-400">
                    {emptyText}
                </div>
            {:else}
                {#each items as item, i (item?.[keyField] ?? i)}
                    {#if onRowClick}
                        <div
                            role="button"
                            tabindex="0"
                            onclick={() => onRowClick(item)}
                            onkeydown={(e) => e.key === "Enter" && onRowClick(item)}
                            class="p-4 transition-colors active:bg-emerald-50/50 cursor-pointer"
                        >
                            {@render mobileRow(item, i)}
                        </div>
                    {:else}
                        <div class="p-4">
                            {@render mobileRow(item, i)}
                        </div>
                    {/if}
                {/each}
            {/if}
        </div>
    {/if}

    <!-- Desktop Table -->
    <div class="{mobileRow ? 'hidden md:block' : ''} overflow-x-auto bg-white">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-zinc-100 bg-gradient-to-r from-zinc-50/90 via-emerald-50/25 to-zinc-50/90 text-[11px] font-semibold uppercase tracking-wider text-zinc-500">
                    {#each columns as col}
                        <th class="px-4 py-3.5 whitespace-nowrap {alignClass(col.align)} {col.class || ''}">
                            {col.label}
                        </th>
                    {/each}
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 text-xs">
                {#if loading}
                    <tr>
                        <td colspan={columns.length} class="px-4 py-10 text-center text-zinc-400">
                            {loadingText}
                        </td>
                    </tr>
                {:else if items.length === 0}
                    <tr>
                        <td colspan={columns.length} class="px-4 py-12 text-center text-zinc-400">
                            <div class="flex flex-col items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7 text-zinc-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                                </svg>
                                <span>{emptyText}</span>
                            </div>
                        </td>
                    </tr>
                {:else}
                    {#each items as item, i (item?.[keyField] ?? i)}
                        <tr
                            onclick={onRowClick ? () => onRowClick(item) : undefined}
                            class="transition-colors duration-150 {onRowClick
                                ? 'cursor-pointer hover:bg-emerald-50/45'
                                : 'hover:bg-zinc-50/70'}"
                        >
                            {@render row(item, i)}
                        </tr>
                    {/each}
                {/if}
            </tbody>
        </table>
    </div>

    {#if footer}
        <div class="border-t border-zinc-100 bg-zinc-50/40 px-4 py-3.5 text-xs text-zinc-500">
            {@render footer()}
        </div>
    {/if}
</Card>
