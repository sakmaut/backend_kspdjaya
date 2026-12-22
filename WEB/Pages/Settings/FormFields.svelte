<script>
    import { page, useForm } from "@inertiajs/svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";
    import Card from "../../Components/Card.svelte";
    import Button from "../../Components/Button.svelte";

    let {
        groupedFields = { orders: [], jaminan: [], penjamin: [] },
    } = $props();

    let authUser = $derived(page.props.authUser ?? "");
    let flash = $derived(page.props.flash ?? {});

    const categories = [
        { key: "orders", title: "Orders" },
        { key: "jaminan", title: "Jaminan" },
        { key: "penjamin", title: "Penjamin" },
    ];

    const form = useForm({
        required: {
            orders: (groupedFields.orders ?? []).filter((f) => f.is_required).map((f) => f.field_key),
            jaminan: (groupedFields.jaminan ?? []).filter((f) => f.is_required).map((f) => f.field_key),
            penjamin: (groupedFields.penjamin ?? []).filter((f) => f.is_required).map((f) => f.field_key),
        },
    });

    function setRequired(cat, key, isRequired) {
        const list = form.required[cat] ?? [];
        if (isRequired && !list.includes(key)) {
            form.required[cat] = [...list, key];
        } else if (!isRequired) {
            form.required[cat] = list.filter((k) => k !== key);
        }
    }

    function selectAll(cat) {
        form.required[cat] = (groupedFields[cat] ?? []).map((f) => f.field_key);
    }

    function deselectAll(cat) {
        form.required[cat] = [];
    }

    function submit(e) {
        e.preventDefault();
        form.post("/web/settings/form-fields", { preserveScroll: true });
    }
</script>

<svelte:head>
    <title>Pengaturan Required Field - KSP Djaya</title>
</svelte:head>

<SidebarLayout {authUser}>
    <div class="mx-auto max-w-5xl space-y-6 p-1 sm:p-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-bold text-zinc-900 tracking-tight">Pengaturan Required Field Form</h1>
                <p class="text-xs text-zinc-500">
                    Atur field wajib (<span class="text-rose-600 font-semibold">*</span>) dan opsional pada form Orders, Jaminan, dan Penjamin.
                </p>
            </div>
            <Button onclick={submit} disabled={form.processing}>
                {form.processing ? "Menyimpan..." : "Save Perubahan"}
            </Button>
        </div>

        {#if flash?.success}
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {flash.success}
            </div>
        {/if}

        {#if flash?.error}
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {flash.error}
            </div>
        {/if}

        <form onsubmit={submit} class="space-y-6">
            {#each categories as cat (cat.key)}
                <Card class="overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50/70 px-5 py-3.5">
                        <h2 class="text-sm font-bold text-zinc-900">Kategori: {cat.title}</h2>
                        <div class="flex items-center gap-2">
                            <Button type="button" variant="outline" size="sm" onclick={() => selectAll(cat.key)}>
                                Select All Required
                            </Button>
                            <Button type="button" variant="outline" size="sm" onclick={() => deselectAll(cat.key)}>
                                Optional All
                            </Button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-zinc-100 bg-white text-[11px] font-semibold uppercase tracking-wider text-zinc-500">
                                <tr>
                                    <th class="px-5 py-3">Nama Field</th>
                                    <th class="px-5 py-3 text-center w-32">Required</th>
                                    <th class="px-5 py-3 text-center w-32">Optional</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 bg-white">
                                {#each groupedFields[cat.key] ?? [] as field (field.id)}
                                    {@const checked = (form.required[cat.key] ?? []).includes(field.field_key)}
                                    <tr class="hover:bg-zinc-50/70">
                                        <td class="px-5 py-3">
                                            <div class="font-medium text-zinc-900">{field.field_label}</div>
                                            <div class="font-mono text-[10px] text-zinc-400">{field.field_key}</div>
                                        </td>
                                        <td class="px-5 py-3 text-center">
                                            <input
                                                type="radio"
                                                name={`req_${cat.key}_${field.field_key}`}
                                                checked={checked}
                                                onchange={() => setRequired(cat.key, field.field_key, true)}
                                                class="h-4 w-4 accent-emerald-700 cursor-pointer"
                                            />
                                        </td>
                                        <td class="px-5 py-3 text-center">
                                            <input
                                                type="radio"
                                                name={`req_${cat.key}_${field.field_key}`}
                                                checked={!checked}
                                                onchange={() => setRequired(cat.key, field.field_key, false)}
                                                class="h-4 w-4 accent-zinc-600 cursor-pointer"
                                            />
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                </Card>
            {/each}

            <div class="flex justify-end">
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? "Menyimpan..." : "Save Perubahan"}
                </Button>
            </div>
        </form>
    </div>
</SidebarLayout>
