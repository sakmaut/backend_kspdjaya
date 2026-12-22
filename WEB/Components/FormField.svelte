<script>
    let {
        label = "",
        forId = undefined,
        required = false,
        error = "",
        class: className = "",
        children,
    } = $props();
</script>

<div class="space-y-1 {className}">
    {#if label}
        <label for={forId} class="block text-xs font-medium text-zinc-700">
            {label}
            {#if required}
                <span class="text-rose-600 font-semibold">*</span>
            {/if}
        </label>
    {/if}
    {@render children?.()}
    {#if error}
        <p class="text-[11px] text-rose-600">{error}</p>
    {/if}
</div>
