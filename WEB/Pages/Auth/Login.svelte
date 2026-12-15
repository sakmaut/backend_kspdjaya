<script>
    import { useForm } from '@inertiajs/svelte';
    import Card from '../../Components/Card.svelte';
    import Input from '../../Components/Input.svelte';
    import Button from '../../Components/Button.svelte';

    const form = useForm({
        username: '',
        password: '',
    });

    function submit(e) {
        e.preventDefault();
        form.post('/login', {
            onFinish: () => form.reset('password'),
        });
    }
</script>

<div class="flex min-h-screen items-center justify-center bg-zinc-50 px-4 py-12 text-zinc-950">
    <div class="w-full max-w-sm space-y-6">
        <div class="flex flex-col items-center text-center">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-zinc-900 text-sm font-semibold text-white">
                KD
            </div>
            <h1 class="mt-3 text-xl font-semibold tracking-tight text-zinc-950">KSP Djaya Web</h1>
            <p class="mt-1 text-sm text-zinc-500">Masuk untuk melihat data credit</p>
        </div>

        <Card class="p-6">
            <form onsubmit={submit} class="space-y-4">
                <div class="space-y-1.5">
                    <label for="username" class="block text-xs font-medium text-zinc-700">
                        Username
                    </label>
                    <Input
                        id="username"
                        type="text"
                        bind:value={form.username}
                        placeholder="admin"
                        autocomplete="username"
                        required
                    />
                    {#if form.errors.username}
                        <p class="text-xs text-rose-600">{form.errors.username}</p>
                    {/if}
                </div>

                <div class="space-y-1.5">
                    <label for="password" class="block text-xs font-medium text-zinc-700">
                        Password
                    </label>
                    <Input
                        id="password"
                        type="password"
                        bind:value={form.password}
                        placeholder="••••••••"
                        autocomplete="current-password"
                        required
                    />
                    {#if form.errors.password}
                        <p class="text-xs text-rose-600">{form.errors.password}</p>
                    {/if}
                </div>

                <Button type="submit" class="w-full" disabled={form.processing}>
                    {form.processing ? 'Memproses...' : 'Masuk'}
                </Button>
            </form>
        </Card>
    </div>
</div>
