<script>
    let {
        variant = 'default',
        class: className = '',
        children,
    } = $props();

    const variants = {
        default: 'border-zinc-200 bg-zinc-100 text-zinc-800',
        success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
        danger: 'border-rose-200 bg-rose-50 text-rose-700',
        outline: 'border-zinc-200 bg-white text-zinc-700',
    };
</script>

<span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {variants[variant] ?? variants.default} {className}">
    {@render children?.()}
</span>
