<script>
    let {
        class: className = '',
        children,
    } = $props();
</script>

<div class="rounded-xl border border-zinc-200 bg-white shadow-xs {className}">
    {@render children?.()}
</div>
