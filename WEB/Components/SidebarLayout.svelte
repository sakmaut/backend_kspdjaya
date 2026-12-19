<script>
    import { router } from "@inertiajs/svelte";
    import Badge from "./Badge.svelte";

    let { children, authUser = "" } = $props();

    let currentAuthUser = $derived(authUser || "admin");
    let currentPath = $state(
        typeof window !== "undefined" ? window.location.pathname : "/credits",
    );
    let isFullscreen = $state(false);
    let isSidebarOpen = $state(true);

    function logout() {
        router.post("/logout");
    }

    function isDashboardActive() {
        return currentPath === "/" || currentPath === "/dashboard";
    }

    function isCreditsActive() {
        return currentPath.startsWith("/credits");
    }

    function isUsersActive() {
        return currentPath.startsWith("/web/users");
    }

    function isMenusActive() {
        return currentPath.startsWith("/web/master-menus");
    }

    async function toggleFullscreen() {
        isFullscreen = !isFullscreen;
        if (typeof document === "undefined") return;

        try {
            if (isFullscreen && !document.fullscreenElement) {
                await document.documentElement.requestFullscreen?.();
            } else if (!isFullscreen && document.fullscreenElement) {
                await document.exitFullscreen?.();
            }
        } catch {
            // Fallback: layout-only fullscreen still works even if browser blocks Fullscreen API
        }
    }
</script>

<div class="flex h-screen w-full overflow-hidden font-sans bg-emerald-700">
    <!-- Left Sidebar (Collapsible: Icon Rail / Expanded with Labels) -->
    {#if !isFullscreen}
        <aside
            class="{isSidebarOpen
                ? 'w-56'
                : 'w-16'} flex-shrink-0 bg-emerald-700 text-emerald-50 flex flex-col justify-between py-5 transition-all duration-200 select-none"
        >
            <div class="flex flex-col gap-6 w-full {isSidebarOpen ? 'px-3' : 'items-center'}">
                <!-- Brand + Collapse Toggle -->
                <div class="flex items-center {isSidebarOpen ? 'justify-between px-1' : 'justify-center'}">
                    <a
                        href="/credits"
                        title="KSP Djaya"
                        class="flex items-center gap-2.5"
                    >
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-white/15 text-white font-bold text-sm tracking-tight hover:bg-white/25 transition-colors">
                            KD
                        </div>
                        {#if isSidebarOpen}
                            <div class="leading-tight">
                                <div class="text-sm font-bold text-white">KSP Djaya</div>
                                <div class="text-[11px] text-emerald-200">Dashboard WEB</div>
                            </div>
                        {/if}
                    </a>
                </div>

                <!-- Navigation Menu -->
                <nav class="flex flex-col gap-2 w-full {isSidebarOpen ? '' : 'items-center'}">
                    <a
                        href="/"
                        title="Dashboard"
                        class="flex items-center gap-3 rounded-2xl transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-11 w-11 justify-center'} {isDashboardActive()
                            ? 'bg-white text-emerald-700 font-semibold shadow-lg shadow-emerald-950/20'
                            : 'text-emerald-100 hover:bg-white/10 hover:text-white'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5 flex-shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"
                            />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="text-sm truncate">Dashboard</span>
                        {/if}
                    </a>

                    <a
                        href="/credits"
                        title="Credit / Pinjaman"
                        class="flex items-center gap-3 rounded-2xl transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-11 w-11 justify-center'} {isCreditsActive()
                            ? 'bg-white text-emerald-700 font-semibold shadow-lg shadow-emerald-950/20'
                            : 'text-emerald-100 hover:bg-white/10 hover:text-white'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5 flex-shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"
                            />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="text-sm truncate">Credit / Pinjaman</span>
                        {/if}
                    </a>

                    <a
                        href="/web/users"
                        title="Users & Access"
                        class="flex items-center gap-3 rounded-2xl transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-11 w-11 justify-center'} {isUsersActive()
                            ? 'bg-white text-emerald-700 font-semibold shadow-lg shadow-emerald-950/20'
                            : 'text-emerald-100 hover:bg-white/10 hover:text-white'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5 flex-shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"
                            />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="text-sm truncate">Users &amp; Access</span>
                        {/if}
                    </a>

                    <a
                        href="/web/master-menus"
                        title="Master Menu"
                        class="flex items-center gap-3 rounded-2xl transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-11 w-11 justify-center'} {isMenusActive()
                            ? 'bg-white text-emerald-700 font-semibold shadow-lg shadow-emerald-950/20'
                            : 'text-emerald-100 hover:bg-white/10 hover:text-white'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5 flex-shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M4 6h16M4 10h16M4 14h16M4 18h16"
                            />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="text-sm truncate">Master Menu</span>
                        {/if}
                    </a>
                </nav>
            </div>

            <!-- Bottom Logout -->
            <div class="w-full {isSidebarOpen ? 'px-3' : 'flex justify-center'}">
                <button
                    type="button"
                    onclick={logout}
                    title="Keluar ({currentAuthUser})"
                    class="flex items-center gap-3 rounded-xl text-emerald-100 hover:bg-white/15 hover:text-white transition-colors {isSidebarOpen
                        ? 'px-3.5 py-2.5 w-full'
                        : 'h-10 w-10 justify-center'}"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-5 w-5 flex-shrink-0"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"
                        />
                    </svg>
                    {#if isSidebarOpen}
                        <span class="text-sm font-medium">Keluar</span>
                    {/if}
                </button>
            </div>
        </aside>
    {/if}

    <!-- Main Content Panel (Only left side rounded when sidebar is visible) -->
    <div
        class="flex-1 flex flex-col min-w-0 overflow-hidden bg-slate-50/70 transition-all duration-200 {isFullscreen
            ? 'rounded-none'
            : 'rounded-l-3xl'}"
    >
            <!-- Top Bar -->
            <header
                class="h-14 bg-white border-b border-zinc-100 flex items-center justify-between px-4 sm:px-5 flex-shrink-0"
            >
                <div class="flex items-center gap-2.5">
                    {#if !isFullscreen}
                        <button
                            type="button"
                            onclick={() => (isSidebarOpen = !isSidebarOpen)}
                            title={isSidebarOpen ? "Perkecil Menu" : "Buka Menu"}
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-600 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-colors"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                class="h-4 w-4"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16"
                                />
                            </svg>
                        </button>
                    {/if}
                    <span class="text-sm font-semibold text-zinc-900">
                        KSP Djaya
                    </span>
                    <span class="text-xs text-zinc-400">·</span>
                    <span class="text-xs text-zinc-500">Data Credit</span>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        onclick={toggleFullscreen}
                        title={isFullscreen ? "Keluar Full Layar" : "Full Layar"}
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-700 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-colors"
                    >
                        {#if isFullscreen}
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                class="h-3.5 w-3.5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M9 9V4.5M9 9H4.5M9 9L3.75 3.75M9 15v4.5M9 15H4.5M9 15l-5.25 5.25M15 9h4.5M15 9V4.5M15 9l5.25-5.25M15 15h4.5M15 15v4.5m0-4.5l5.25 5.25"
                                />
                            </svg>
                            <span>Normal</span>
                        {:else}
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                class="h-3.5 w-3.5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"
                                />
                            </svg>
                            <span>Full Layar</span>
                        {/if}
                    </button>

                    <Badge
                        variant="outline"
                        class="gap-1.5 rounded-full py-1 px-2.5 text-xs font-medium border-emerald-200 bg-emerald-50 text-emerald-800"
                    >
                        <span
                            class="h-2 w-2 rounded-full bg-emerald-500 inline-block"
                        ></span>
                        {currentAuthUser}
                    </Badge>

                    {#if isFullscreen}
                        <button
                            type="button"
                            onclick={logout}
                            class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 hover:bg-rose-50 hover:text-rose-600 transition-colors"
                        >
                            Keluar
                        </button>
                    {/if}
                </div>
            </header>

            <!-- Scrollable Page Content -->
            <main class="flex-1 overflow-y-auto bg-slate-50/60 p-4 sm:p-6">
                {@render children?.()}
            </main>
        </div>
</div>
