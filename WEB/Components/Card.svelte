<script>
    let {
        class: className = '',
        children,
    } = $props();
</script>

<div class="rounded-2xl border border-zinc-200/55 bg-white shadow-2xs {className}">
    {@render children?.()}
</div>
