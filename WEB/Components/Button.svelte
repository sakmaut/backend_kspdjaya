<script>
    let {
        type = 'button',
        variant = 'default',
        size = 'md',
        disabled = false,
        title = undefined,
        class: className = '',
        onclick = undefined,
        children,
    } = $props();

    const variants = {
        default: 'bg-zinc-900 text-white hover:bg-zinc-800 border-zinc-900',
        outline: 'bg-white text-zinc-700 hover:bg-zinc-50 border-zinc-200/80',
        ghost: 'bg-transparent text-zinc-700 hover:bg-zinc-100 border-transparent',
        destructive: 'bg-rose-600 text-white hover:bg-rose-700 border-rose-600',
    };

    const sizes = {
        sm: 'h-8 px-3.5 text-xs',
        md: 'h-9 px-4 text-sm',
        lg: 'h-10 px-5 text-sm',
        icon: 'h-8 w-8 p-0 text-xs',
    };
</script>

<button
    {type}
    {disabled}
    {title}
    {onclick}
    class="inline-flex items-center justify-center gap-2 rounded-full border font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600/20 disabled:pointer-events-none disabled:opacity-50 {variants[variant] ?? variants.default} {sizes[size] ?? sizes.md} {className}"
>
    {@render children?.()}
</button>
