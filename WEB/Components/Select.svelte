<script>
    let {
        id = undefined,
        value = $bindable(""),
        disabled = false,
        required = false,
        title = undefined,
        options = null,
        placeholder = undefined,
        wrapperClass = "",
        class: className = "",
        onchange = undefined,
        children = undefined,
    } = $props();
</script>

<div class="relative inline-flex items-center {wrapperClass}">
    <select
        {id}
        bind:value
        {disabled}
        {required}
        {title}
        {onchange}
        class="h-9 w-full appearance-none rounded-full border border-zinc-200 bg-white pl-4 pr-9 text-xs text-zinc-700 transition-colors focus:border-emerald-600 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 {className}"
    >
        {#if placeholder !== undefined}
            <option value="">{placeholder}</option>
        {/if}
        {#if Array.isArray(options)}
            {#each options as opt}
                {#if typeof opt === "object" && opt !== null}
                    <option value={opt.value}>{opt.label}</option>
                {:else}
                    <option value={opt}>{opt}</option>
                {/if}
            {/each}
        {:else}
            {@render children?.()}
        {/if}
    </select>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-zinc-400"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
        stroke-width="2"
    >
        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
    </svg>
</div>
