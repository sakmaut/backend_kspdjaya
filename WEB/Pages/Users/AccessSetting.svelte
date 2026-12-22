<script>
    import { page, useForm } from "@inertiajs/svelte";
    import SidebarLayout from "../../Components/SidebarLayout.svelte";
    import Card from "../../Components/Card.svelte";
    import Input from "../../Components/Input.svelte";
    import Button from "../../Components/Button.svelte";
    import Badge from "../../Components/Badge.svelte";

    let { users = [] } = $props();

    let authUser = $derived(page.props.authUser ?? "");
    let flash = $derived(page.props.flash ?? {});
    let search = $state("");

    let initialAllowed = users
        .filter((u) => !u.is_superadmin && u.web_access_enabled)
        .map((u) => u.id);

    const form = useForm({
        allowed_user_ids: initialAllowed,
    });

    let filteredUsers = $derived.by(() => {
        const term = search.trim().toLowerCase();
        if (!term) return users;
        return users.filter((u) =>
            `${u.username} ${u.fullname ?? ""} ${u.position ?? ""} ${u.branch_name ?? ""}`
                .toLowerCase()
                .includes(term),
        );
    });

    function toggleUser(id) {
        if (form.allowed_user_ids.includes(id)) {
            form.allowed_user_ids = form.allowed_user_ids.filter((x) => x !== id);
        } else {
            form.allowed_user_ids = [...form.allowed_user_ids, id];
        }
    }

    function selectAll() {
        form.allowed_user_ids = users
            .filter((u) => !u.is_superadmin)
            .map((u) => u.id);
    }

    function deselectAll() {
        form.allowed_user_ids = [];
    }

    function submit(e) {
        e.preventDefault();
        form.post("/web/user-access", { preserveScroll: true });
    }
</script>

<SidebarLayout {authUser}>
    <div class="mx-auto max-w-6xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold text-zinc-900">User Access Setting</h1>
                <p class="text-xs text-zinc-500">
                    Tentukan user yang diizinkan login ke panel web. Position <strong>SUPERADMIN</strong> otomatis diizinkan.
                </p>
            </div>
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

        <Card class="p-5">
            <form onsubmit={submit} class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 pb-4">
                    <div class="w-full sm:max-w-xs">
                        <Input
                            type="text"
                            bind:value={search}
                            placeholder="Cari username, nama, atau position..."
                        />
                    </div>
                    <div class="flex items-center gap-2">
                        <Button variant="outline" size="sm" onclick={selectAll}>
                            Select All
                        </Button>
                        <Button variant="outline" size="sm" onclick={deselectAll}>
                            Deselect All
                        </Button>
                        <Button type="submit" size="sm" disabled={form.processing}>
                            {form.processing ? "Menyimpan..." : "Save"}
                        </Button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                    {#each filteredUsers as u (u.id)}
                        {@const isChecked = u.is_superadmin || form.allowed_user_ids.includes(u.id)}
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-zinc-200 p-3 transition-colors hover:bg-zinc-50">
                            <input
                                type="checkbox"
                                checked={isChecked}
                                disabled={u.is_superadmin}
                                onchange={() => !u.is_superadmin && toggleUser(u.id)}
                                class="mt-0.5 h-4 w-4 rounded border-zinc-300 accent-emerald-700"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <span class="truncate text-sm font-medium text-zinc-900">{u.username}</span>
                                    {#if u.is_superadmin}
                                        <Badge variant="success">SUPERADMIN</Badge>
                                    {/if}
                                </div>
                                <div class="truncate text-xs text-zinc-500">{u.fullname ?? "-"}</div>
                                <div class="mt-0.5 text-[11px] text-zinc-400">
                                    {u.position ?? "-"} · {u.branch_name}
                                </div>
                            </div>
                        </label>
                    {/each}
                </div>

                <div class="flex justify-end border-t border-zinc-100 pt-4">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? "Menyimpan..." : "Save Perubahan"}
                    </Button>
                </div>
            </form>
        </Card>
    </div>
</SidebarLayout>
