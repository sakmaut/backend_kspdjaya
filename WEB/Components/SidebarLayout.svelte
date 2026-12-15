<script>
    import { router } from "@inertiajs/svelte";
    import Badge from "./Badge.svelte";
    import Button from "./Button.svelte";

    let { children, authUser = "" } = $props();

    let currentAuthUser = $derived(authUser || "admin");
    
    // Gunakan window.location.pathname untuk mendeteksi URL aktif secara aman di client-side
    let currentPath = $state(typeof window !== "undefined" ? window.location.pathname : "/credits");

    function logout() {
        router.post("/logout");
    }

    function isActive(url) {
        return currentPath === url || (currentPath === "/" && url === "/credits");
    }
</script>

<div class="flex h-screen bg-zinc-50 text-zinc-950 overflow-hidden font-sans">
    <!-- Sidebar -->
    <aside class="w-64 bg-zinc-900 text-zinc-100 flex flex-col flex-shrink-0 border-r border-zinc-800">
        <!-- Logo / Brand -->
        <div class="p-6 border-b border-zinc-800 flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white font-bold text-lg shadow-md shadow-indigo-900/50">
                KD
            </div>
            <div>
                <h1 class="text-base font-bold tracking-tight text-white">
                    KSP Djaya
                </h1>
                <p class="text-xs text-zinc-400">
                    Dashboard WEB
                </p>
            </div>
        </div>

        <!-- Navigation Menu -->
        <nav class="flex-1 px-4 py-6 space-y-1.5 overflow-y-auto">
            <p class="px-3 text-xs font-semibold uppercase tracking-wider text-zinc-500 mb-3">
                Menu Utama
            </p>
            
            <a
                href="/credits"
                class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors {isActive('/credits') || currentPath === '/' ? 'bg-indigo-600 text-white shadow-sm' : 'text-zinc-300 hover:bg-zinc-800/80 hover:text-white'}"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                </svg>
                Credit / Pinjaman
            </a>
        </nav>

        <!-- Sidebar Footer / User Info -->
        <div class="p-4 border-t border-zinc-800 bg-zinc-950/40">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center gap-2.5 overflow-hidden">
                    <div class="w-8 h-8 rounded-full bg-zinc-800 flex items-center justify-center text-xs font-bold text-zinc-200 border border-zinc-700">
                        {currentAuthUser.charAt(0).toUpperCase()}
                    </div>
                    <div class="truncate">
                        <p class="text-xs font-medium text-zinc-200 truncate">{currentAuthUser}</p>
                        <p class="text-[10px] text-emerald-400 flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span> Online
                        </p>
                    </div>
                </div>
            </div>
            <button
                onclick={logout}
                class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-xs font-medium bg-zinc-800 hover:bg-red-600/20 hover:text-red-400 text-zinc-300 border border-zinc-700/60 transition-colors"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
                Keluar
            </button>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <!-- Top Navigation Bar -->
        <header class="h-16 bg-white border-b border-zinc-200 flex items-center justify-between px-6 flex-shrink-0 z-10 shadow-xs">
            <div class="flex items-center gap-3">
                <h2 class="text-sm font-semibold text-zinc-800">
                    Sistem Koperasi Simpan Pinjam Djaya
                </h2>
            </div>
            <div class="flex items-center gap-3">
                <Badge variant="outline" class="gap-1.5 rounded-md py-1 px-2.5 text-xs font-medium border-zinc-200 bg-zinc-50">
                    <span class="h-2 w-2 rounded-full bg-emerald-500 inline-block"></span>
                    {currentAuthUser}
                </Badge>
            </div>
        </header>

        <!-- Scrollable Page Content -->
        <main class="flex-1 overflow-y-auto bg-zinc-50/50 p-6 lg:p-8">
            {@render children?.()}
        </main>
    </div>
</div>


