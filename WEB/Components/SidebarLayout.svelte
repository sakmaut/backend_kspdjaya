<script>
    import { inertia, page, router } from "@inertiajs/svelte";

    let { children, authUser = "" } = $props();

    let isSuperadmin = $derived(Boolean(page.props.isSuperadmin));
    let allowedWebRoutes = $derived(page.props.allowedWebRoutes ?? []);
    const canAccess = (routePath) => isSuperadmin || allowedWebRoutes.includes(routePath);

    let currentAuthUser = $derived(authUser || page.props.authUser || "admin");
    let currentPath = $derived(
        (page.url || (typeof window !== "undefined" ? window.location.pathname : "/")).split("?")[0],
    );
    let isFullscreen = $state(false);
    let isSidebarOpen = $state(true);
    let isMobileMenuOpen = $state(false);

    const todayLabel = new Intl.DateTimeFormat("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    }).format(new Date());

    function logout() {
        router.post("/logout");
    }

    function isDashboardActive() {
        return currentPath === "/" || currentPath === "/dashboard";
    }

    function isCreditsActive() {
        return currentPath.startsWith("/credits");
    }

    function isMonitoringOrdersActive() {
        return currentPath.startsWith("/monitoring/orders");
    }

    function isUsersActive() {
        return currentPath.startsWith("/web/users");
    }

    function isMenusActive() {
        return currentPath.startsWith("/web/master-menus");
    }

    function isMasterProductsActive() {
        return currentPath.startsWith("/web/master-products");
    }

    function isFormSettingsActive() {
        return currentPath.startsWith("/web/settings/form-fields");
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
            // Fallback: layout-only fullscreen
        }
    }
</script>

<div
    class="flex h-screen w-full overflow-hidden font-sans bg-white text-zinc-900"
>
    <!-- Mobile Drawer Backdrop -->
    {#if !isFullscreen && isMobileMenuOpen}
        <div
            class="fixed inset-0 z-40 bg-zinc-900/40 backdrop-blur-xs md:hidden"
            role="presentation"
            onclick={() => (isMobileMenuOpen = false)}
        ></div>
    {/if}

    <!-- Clean White Left Sidebar (Desktop collapsible + Mobile slide-over drawer) -->
    {#if !isFullscreen}
        <aside
            class="fixed inset-y-0 left-0 z-50 md:static md:z-auto {isMobileMenuOpen
                ? 'translate-x-0 w-64'
                : '-translate-x-full md:translate-x-0'} {isSidebarOpen
                ? 'md:w-56'
                : 'md:w-16'} flex-shrink-0 bg-white border-r border-zinc-100 flex flex-col justify-between py-5 transition-all duration-200 select-none"
        >
            <div
                class="flex flex-col gap-7 w-full {isSidebarOpen
                    ? 'px-4'
                    : 'items-center'}"
            >
                <!-- Brand -->
                <a
                    href="/"
                    use:inertia
                    title="KSP Djaya"
                    class="flex items-center gap-2.5 {isSidebarOpen
                        ? 'px-1'
                        : 'justify-center'}"
                >
                    <div
                        class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white font-bold text-xs tracking-tight shadow-sm"
                    >
                        KD
                    </div>
                    {#if isSidebarOpen}
                        <span
                            class="text-base font-bold tracking-tight text-zinc-900"
                        >
                            KSP Djaya
                        </span>
                    {/if}
                </a>

                <!-- Navigation Menu -->
                <nav
                    class="flex flex-col gap-1.5 w-full {isSidebarOpen
                        ? ''
                        : 'items-center'}"
                >
                    <a
                        href="/"
                        use:inertia
                        title="Dashboard"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isDashboardActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-4 w-4 flex-shrink-0"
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
                            <span class="truncate">Dashboard</span>
                        {/if}
                    </a>

                    {#if canAccess("/credits")}
                    <a
                        href="/credits"
                        use:inertia
                        title="Credit / Pinjaman"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isCreditsActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-4 w-4 flex-shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"
                            />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="truncate">Credit</span>
                        {/if}
                    </a>
                    {/if}

                    {#if canAccess("/monitoring/orders")}
                    <a
                        href="/monitoring/orders"
                        use:inertia
                        title="Cek Orders"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isMonitoringOrdersActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-4 w-4 flex-shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                            />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="truncate">Cek Orders</span>
                        {/if}
                    </a>
                    {/if}

                    {#if canAccess("/web/users")}
                    <a
                        href="/web/users"
                        use:inertia
                        title="Users & Access"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isUsersActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-4 w-4 flex-shrink-0"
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
                            <span class="truncate">Users</span>
                        {/if}
                    </a>
                    {/if}

                    {#if canAccess("/web/master-menus")}
                    <a
                        href="/web/master-menus"
                        use:inertia
                        title="Master Menu"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isMenusActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-4 w-4 flex-shrink-0"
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
                            <span class="truncate">Master Menu</span>
                        {/if}
                    </a>
                    {/if}

                    {#if canAccess("/web/master-products")}
                    <a
                        href="/web/master-products"
                        use:inertia
                        title="Master Product"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isMasterProductsActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="truncate">Master Product</span>
                        {/if}
                    </a>
                    {/if}

                    {#if canAccess("/web/settings/form-fields")}
                    <a
                        href="/web/settings/form-fields"
                        use:inertia
                        title="Form Settings"
                        class="flex items-center gap-3 rounded-xl text-[13px] font-medium transition-all {isSidebarOpen
                            ? 'px-3.5 py-2.5 w-full'
                            : 'h-10 w-10 justify-center'} {isFormSettingsActive()
                            ? 'bg-emerald-700 text-white shadow-sm shadow-emerald-700/20'
                            : 'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-900'}"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        {#if isSidebarOpen}
                            <span class="truncate">Form Settings</span>
                        {/if}
                    </a>
                    {/if}
                </nav>
            </div>

            <!-- Bottom Logout -->
            <div
                class="w-full {isSidebarOpen ? 'px-4' : 'flex justify-center'}"
            >
                <button
                    type="button"
                    onclick={logout}
                    title="Log Out ({currentAuthUser})"
                    class="flex items-center gap-3 rounded-xl text-[13px] font-medium text-zinc-500 hover:bg-rose-50 hover:text-rose-600 transition-colors {isSidebarOpen
                        ? 'px-3.5 py-2.5 w-full'
                        : 'h-10 w-10 justify-center'}"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-4 w-4 flex-shrink-0"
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
                        <span>Log Out</span>
                    {/if}
                </button>
            </div>
        </aside>
    {/if}

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden bg-[#f8fafc]">
        <!-- Top Bar -->
        <header
            class="h-14 bg-white/80 backdrop-blur-xs border-b border-zinc-100 flex items-center justify-between px-3 sm:px-5 flex-shrink-0"
        >
            <div class="flex items-center gap-2 sm:gap-3">
                {#if !isFullscreen}
                    <!-- Mobile Drawer Toggle -->
                    <button
                        type="button"
                        onclick={() => (isMobileMenuOpen = !isMobileMenuOpen)}
                        title="Buka Menu"
                        class="inline-flex md:hidden h-8 w-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white text-zinc-500 hover:bg-emerald-50 hover:text-emerald-700 transition-colors"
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
                    <!-- Desktop Collapse Toggle -->
                    <button
                        type="button"
                        onclick={() => (isSidebarOpen = !isSidebarOpen)}
                        title={isSidebarOpen ? "Perkecil Menu" : "Buka Menu"}
                        class="hidden md:inline-flex h-8 w-8 items-center justify-center rounded-lg border border-zinc-200/80 bg-white text-zinc-500 hover:bg-emerald-50 hover:text-emerald-700 transition-colors"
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
                <div
                    class="flex items-center gap-2 text-xs font-medium text-zinc-600"
                >
                    <span
                        class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-emerald-50 text-emerald-700"
                    >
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
                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                            />
                        </svg>
                    </span>
                    <span class="hidden sm:inline">{todayLabel}</span>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    onclick={toggleFullscreen}
                    title={isFullscreen ? "Keluar Full Layar" : "Full Layar"}
                    class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-2.5 sm:px-3 py-1.5 text-xs font-medium text-zinc-600 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-colors"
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
                        <span class="hidden sm:inline">Normal</span>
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
                        <span class="hidden sm:inline">Full Layar</span>
                    {/if}
                </button>

                <div
                    class="flex items-center gap-2 rounded-full border border-zinc-200/80 bg-white pl-1.5 pr-2.5 sm:pr-3 py-1"
                >
                    <div
                        class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-700 text-[11px] font-bold text-white"
                    >
                        {currentAuthUser.charAt(0).toUpperCase()}
                    </div>
                    <span
                        class="hidden sm:inline text-xs font-medium text-zinc-700"
                    >
                        {currentAuthUser}
                    </span>
                </div>
            </div>
        </header>

        <!-- Scrollable Page Content -->
        <main class="flex-1 overflow-y-auto p-3">
            {@render children?.()}
        </main>
    </div>
</div>
