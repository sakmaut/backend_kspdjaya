<script>
    let {
        id = undefined,
        type = 'text',
        value = $bindable(''),
        placeholder = '',
        disabled = false,
        required = false,
        autocomplete = undefined,
        class: className = '',
        oninput = undefined,
    } = $props();
</script>

<input
    {id}
    {type}
    bind:value
    {placeholder}
    {disabled}
    {required}
    {autocomplete}
    {oninput}
    class="flex h-9 w-full rounded-md border border-zinc-200 bg-white px-3 py-1 text-sm text-zinc-900 shadow-2xs transition-colors placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900 disabled:cursor-not-allowed disabled:opacity-50 {className}"
/>
