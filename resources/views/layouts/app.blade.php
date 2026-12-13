<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Central Ticket Support & Issue Tracking System Gayuhnet">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@hasSection('title')@yield('title') - @endif{{ config('app.name', 'MANAGEMENT TICKET') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    @stack('styles')
</head>
<body class="min-h-screen antialiased flex transition-colors duration-150">
    <a href="#mainContent"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] px-4 py-2.5 gn-btn-primary text-xs">
        Langsung ke konten utama
    </a>

    @auth
    <aside id="desktopSidebar"
        aria-label="Navigasi utama"
        class="hidden lg:flex flex-col w-64 shrink-0 sticky top-0 h-dvh z-40 select-none border-r transition-[width] duration-150"
        style="background-color: var(--gn-surface); border-color: var(--gn-line);">
        <div class="h-14 px-4 flex items-center justify-between gap-2 border-b" style="border-color: var(--gn-line);">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 min-w-0 rounded-lg py-1" aria-label="Beranda Gayuhnet Central Ticketing">
                <img src="{{ asset('images/logo.png') }}" alt="Logo Gayuhnet" width="32" height="32" class="w-8 h-8 object-contain shrink-0">
                <div class="gn-sidebar-label min-w-0">
                    <span class="font-extrabold text-sm tracking-tight leading-tight block truncate">Gayuhnet</span>
                    <span class="text-[11px] font-semibold block truncate" style="color: var(--gn-orange-ink);">Central Ticketing</span>
                </div>
            </a>
            <button type="button"
                id="sidebarCollapseBtn"
                onclick="toggleDesktopSidebar()"
                aria-expanded="true"
                aria-controls="desktopSidebar"
                aria-label="Kecilkan sidebar"
                title="Kecilkan sidebar"
                class="w-9 h-9 rounded-lg gn-btn-secondary flex items-center justify-center shrink-0">
                <i id="sidebarCollapseIcon" class="fa-solid fa-angles-left text-xs" aria-hidden="true"></i>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
            <div>
                <div class="gn-sidebar-group-label text-[11px] font-semibold gn-muted px-3 mb-1.5">Operasional</div>
                <nav class="space-y-1" aria-label="Menu operasional">
                    <a href="{{ route('dashboard') }}"
                        title="Dashboard"
                        aria-label="Dashboard"
                        aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('dashboard') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-chart-pie text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Dashboard</span>
                    </a>

                    <a href="{{ route('tickets.index') }}"
                        title="Direktori Tiket"
                        aria-label="Direktori Tiket"
                        aria-current="{{ request()->routeIs('tickets.*') && !request()->filled('status') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('tickets.*') && !request()->filled('status') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-ticket text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Direktori Tiket</span>
                    </a>

                    @if(in_array(auth()->user()->role, ['admin', 'operator']))
                    <a href="{{ route('customers.index') }}"
                        title="Data Pelanggan"
                        aria-label="Data Pelanggan"
                        aria-current="{{ request()->routeIs('customers.*') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('customers.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-users text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Data Pelanggan</span>
                    </a>
                    @endif
                </nav>
            </div>

            <div>
                <div class="gn-sidebar-group-label text-[11px] font-semibold gn-muted px-3 mb-1.5">Jaringan & Peta</div>
                <nav class="space-y-1" aria-label="Menu jaringan dan peta">
                    <a href="{{ route('maps.index') }}"
                        title="Maps Pelanggan"
                        aria-label="Maps Pelanggan"
                        aria-current="{{ request()->routeIs('maps.index') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('maps.index') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-map-location-dot text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Maps Pelanggan</span>
                    </a>

                    <a href="{{ route('odp.index') }}"
                        title="Maps ODP"
                        aria-label="Maps ODP"
                        aria-current="{{ request()->routeIs('odp.*') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('odp.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-network-wired text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Maps ODP</span>
                    </a>
                </nav>
            </div>

            @if(in_array(auth()->user()->role, ['admin', 'operator']))
            <div>
                <div class="gn-sidebar-group-label text-[11px] font-semibold gn-muted px-3 mb-1.5">Administrasi</div>
                <nav class="space-y-1" aria-label="Menu administrasi">
                    @if(auth()->user()->role === 'admin')
                    <a href="{{ route('users.index') }}"
                        title="Kelola User"
                        aria-label="Kelola User"
                        aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('users.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-user-gear text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Kelola User</span>
                    </a>

                    <a href="{{ route('technician-groups.index') }}"
                        title="Grup Teknisi"
                        aria-label="Grup Teknisi"
                        aria-current="{{ request()->routeIs('technician-groups.*') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('technician-groups.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-users-gear text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Grup Teknisi</span>
                    </a>

                    <a href="{{ route('backups.index') }}"
                        title="Backup Database"
                        aria-label="Backup Database"
                        aria-current="{{ request()->routeIs('backups.*') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('backups.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-database text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Backup Database</span>
                    </a>
                    @endif

                    <a href="{{ route('activities.index') }}"
                        title="Log Aktivitas"
                        aria-label="Log Aktivitas"
                        aria-current="{{ request()->routeIs('activities.*') ? 'page' : 'false' }}"
                        class="gn-nav-item flex items-center gap-3 min-h-[40px] px-3 py-2 text-sm font-medium {{ request()->routeIs('activities.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-clock-rotate-left text-sm w-5 text-center shrink-0" aria-hidden="true"></i>
                        <span class="gn-sidebar-label truncate">Log Aktivitas</span>
                    </a>
                </nav>
            </div>
            @endif

            <div class="gn-sidebar-label">
                <div class="text-[11px] font-semibold gn-muted px-3 mb-1.5">Status Tiket</div>
                <nav class="space-y-1" aria-label="Pintasan status tiket">
                    <a href="{{ route('tickets.index', ['status' => 'pending']) }}"
                        class="gn-nav-item flex items-center justify-between min-h-[38px] px-3 py-2 text-xs font-medium {{ request('status') === 'pending' ? 'is-active' : '' }}">
                        <span class="flex items-center gap-2.5">
                            <span class="w-2 h-2 rounded-full bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span>
                            <span>Pending</span>
                        </span>
                        <i class="fa-solid fa-chevron-right text-[10px]" aria-hidden="true"></i>
                    </a>

                    <a href="{{ route('tickets.index', ['status' => 'process']) }}"
                        class="gn-nav-item flex items-center justify-between min-h-[38px] px-3 py-2 text-xs font-medium {{ request('status') === 'process' ? 'is-active' : '' }}">
                        <span class="flex items-center gap-2.5">
                            <span class="w-2 h-2 rounded-full bg-amber-600 dark:bg-amber-400" aria-hidden="true"></span>
                            <span>Dalam Proses</span>
                        </span>
                        <i class="fa-solid fa-chevron-right text-[10px]" aria-hidden="true"></i>
                    </a>

                    <a href="{{ route('tickets.index', ['status' => 'close']) }}"
                        class="gn-nav-item flex items-center justify-between min-h-[38px] px-3 py-2 text-xs font-medium {{ request('status') === 'close' ? 'is-active' : '' }}">
                        <span class="flex items-center gap-2.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-700 dark:bg-emerald-400" aria-hidden="true"></span>
                            <span>Selesai</span>
                        </span>
                        <i class="fa-solid fa-chevron-right text-[10px]" aria-hidden="true"></i>
                    </a>
                </nav>
            </div>
        </div>

        <div class="p-3 border-t" style="border-color: var(--gn-line); background-color: var(--gn-surface-alt);">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-lg text-white font-bold text-sm flex items-center justify-center shrink-0" style="background-color: var(--gn-navy);">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </div>
                    <div class="gn-sidebar-user-meta min-w-0">
                        <div class="text-xs font-bold truncate">{{ auth()->user()->name }}</div>
                        <div class="text-[11px] gn-muted capitalize">{{ auth()->user()->role }}</div>
                    </div>
                </div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" title="Keluar" aria-label="Keluar dari akun"
                        class="w-9 h-9 rounded-lg flex items-center justify-center transition-colors gn-btn-secondary">
                        <i class="fa-solid fa-right-from-bracket text-xs" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div id="mobileMenuBackdrop"
        onclick="closeMobileMenu()"
        class="fixed inset-0 bg-slate-950/60 z-50 opacity-0 pointer-events-none transition-opacity duration-200 lg:hidden"
        aria-hidden="true"></div>

    <aside id="mobileMenuDrawer"
        class="fixed inset-y-0 left-0 w-72 sm:w-80 max-w-[85vw] border-r z-50 flex flex-col shadow-2xl transform -translate-x-full transition-transform duration-200 ease-out lg:hidden select-none"
        style="background-color: var(--gn-surface); border-color: var(--gn-line);"
        role="dialog"
        aria-modal="true"
        aria-label="Navigasi menu mobile">
        <div class="h-14 px-4 flex items-center justify-between border-b shrink-0" style="border-color: var(--gn-line);">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 rounded-lg py-1">
                <img src="{{ asset('images/logo.png') }}" alt="Logo Gayuhnet" width="32" height="32" class="w-8 h-8 object-contain">
                <div>
                    <span class="font-extrabold text-sm leading-tight block">Gayuhnet</span>
                    <span class="text-[11px] font-semibold block" style="color: var(--gn-orange-ink);">Central Ticketing</span>
                </div>
            </a>
            <button type="button"
                id="mobileMenuCloseBtn"
                onclick="closeMobileMenu()"
                class="min-w-[44px] min-h-[44px] rounded-lg gn-btn-secondary flex items-center justify-center"
                aria-label="Tutup menu navigasi">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <div class="p-4 border-b shrink-0" style="border-color: var(--gn-line); background-color: var(--gn-surface-alt);">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg text-white font-bold text-sm flex items-center justify-center shrink-0" style="background-color: var(--gn-navy);">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <div class="text-sm font-bold truncate">{{ auth()->user()->name }}</div>
                    <div class="text-xs gn-muted capitalize">{{ auth()->user()->role }}</div>
                </div>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
            <div>
                <div class="text-[11px] font-semibold gn-muted px-3 mb-1.5">Operasional</div>
                <nav class="space-y-1">
                    <a href="{{ route('dashboard') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('dashboard') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-chart-pie text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Dashboard</span>
                    </a>
                    <a href="{{ route('tickets.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('tickets.*') && !request()->filled('status') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-ticket text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Direktori Tiket</span>
                    </a>
                    @if(in_array(auth()->user()->role, ['admin', 'operator']))
                    <a href="{{ route('customers.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('customers.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-users text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Data Pelanggan</span>
                    </a>
                    @endif
                </nav>
            </div>

            <div>
                <div class="text-[11px] font-semibold gn-muted px-3 mb-1.5">Jaringan & Peta</div>
                <nav class="space-y-1">
                    <a href="{{ route('maps.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('maps.index') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-map-location-dot text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Maps Pelanggan</span>
                    </a>
                    <a href="{{ route('odp.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('odp.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-network-wired text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Maps ODP</span>
                    </a>
                </nav>
            </div>

            @if(in_array(auth()->user()->role, ['admin', 'operator']))
            <div>
                <div class="text-[11px] font-semibold gn-muted px-3 mb-1.5">Administrasi</div>
                <nav class="space-y-1">
                    @if(auth()->user()->role === 'admin')
                    <a href="{{ route('users.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('users.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-user-gear text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Kelola User</span>
                    </a>
                    <a href="{{ route('technician-groups.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('technician-groups.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-users-gear text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Grup Teknisi</span>
                    </a>
                    <a href="{{ route('backups.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('backups.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-database text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Backup Database</span>
                    </a>
                    @endif
                    <a href="{{ route('activities.index') }}" class="gn-nav-item flex items-center gap-3 min-h-[44px] px-3 py-2 text-sm font-medium {{ request()->routeIs('activities.*') ? 'is-active' : '' }}">
                        <i class="fa-solid fa-clock-rotate-left text-sm w-5 text-center" aria-hidden="true"></i>
                        <span>Log Aktivitas</span>
                    </a>
                </nav>
            </div>
            @endif

            <div>
                <div class="text-[11px] font-semibold gn-muted px-3 mb-1.5">Status Tiket</div>
                <nav class="space-y-1">
                    <a href="{{ route('tickets.index', ['status' => 'pending']) }}" class="gn-nav-item flex items-center justify-between min-h-[44px] px-3 py-2 text-sm font-medium {{ request('status') === 'pending' ? 'is-active' : '' }}">
                        <span class="flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span><span>Pending</span></span>
                        <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
                    </a>
                    <a href="{{ route('tickets.index', ['status' => 'process']) }}" class="gn-nav-item flex items-center justify-between min-h-[44px] px-3 py-2 text-sm font-medium {{ request('status') === 'process' ? 'is-active' : '' }}">
                        <span class="flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-amber-600 dark:bg-amber-400" aria-hidden="true"></span><span>Dalam Proses</span></span>
                        <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
                    </a>
                    <a href="{{ route('tickets.index', ['status' => 'close']) }}" class="gn-nav-item flex items-center justify-between min-h-[44px] px-3 py-2 text-sm font-medium {{ request('status') === 'close' ? 'is-active' : '' }}">
                        <span class="flex items-center gap-2.5"><span class="w-2 h-2 rounded-full bg-emerald-700 dark:bg-emerald-400" aria-hidden="true"></span><span>Selesai</span></span>
                        <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
                    </a>
                </nav>
            </div>
        </div>

        <div class="p-4 border-t shrink-0" style="border-color: var(--gn-line); background-color: var(--gn-surface-alt);">
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="w-full min-h-[44px] flex items-center justify-center gap-2 px-4 py-2 text-xs gn-btn-danger">
                    <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                    <span>Keluar dari Sistem</span>
                </button>
            </form>
        </div>
    </aside>
    @endauth

    <div class="flex-1 flex flex-col min-w-0 min-h-screen">
        <header class="sticky top-0 z-30 h-14 border-b px-3.5 sm:px-6 lg:px-8 flex items-center justify-between gap-2 transition-colors"
            style="background-color: var(--gn-surface); border-color: var(--gn-line);">
            <div class="flex items-center gap-2.5 min-w-0">
                @auth
                <button type="button"
                    onclick="openMobileMenu(this)"
                    id="mobileMenuBtn"
                    class="lg:hidden inline-flex items-center gap-1.5 min-h-[44px] px-3 rounded-lg gn-btn-secondary text-xs shrink-0"
                    aria-label="Buka menu navigasi"
                    aria-expanded="false"
                    aria-controls="mobileMenuDrawer">
                    <i class="fa-solid fa-bars text-xs" aria-hidden="true"></i>
                    <span>Menu</span>
                </button>
                @endauth

                <div class="flex items-center gap-2 text-xs gn-muted font-medium min-w-0">
                    <span class="hidden sm:inline shrink-0">Gayuhnet</span>
                    <span class="hidden sm:inline shrink-0" aria-hidden="true">/</span>
                    <span class="font-bold text-sm truncate" style="color: var(--gn-ink);">
                        @if(request()->routeIs('dashboard'))
                            Dashboard
                        @elseif(request()->routeIs('tickets.index'))
                            Direktori Tiket
                        @elseif(request()->routeIs('tickets.show'))
                            Detail Tiket
                        @elseif(request()->routeIs('maps.*'))
                            Maps Pelanggan
                        @elseif(request()->routeIs('odp.*'))
                            Maps ODP
                        @elseif(request()->routeIs('customers.*'))
                            Data Pelanggan
                        @elseif(request()->routeIs('users.*'))
                            Kelola User
                        @elseif(request()->routeIs('technician-groups.*'))
                            Grup Teknisi
                        @elseif(request()->routeIs('backups.*'))
                            Backup Database
                        @elseif(request()->routeIs('activities.*'))
                            Log Aktivitas
                        @else
                            {{ config('app.name') }}
                        @endif
                    </span>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <form action="{{ route('tickets.index') }}" method="GET" class="hidden md:flex items-center relative">
                    <label for="globalTicketSearch" class="sr-only">Cari tiket atau pelanggan</label>
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                    </span>
                    <input type="text"
                        id="globalTicketSearch"
                        name="search"
                        value="{{ request('search') }}"
                        placeholder="Cari tiket, pelanggan..."
                        class="w-52 lg:w-64 pl-8 pr-12 py-1.5 min-h-[38px] gn-input text-xs">
                    <span class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
                        <kbd class="text-[10px] font-mono px-1.5 py-0.5 rounded border gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">Ctrl K</kbd>
                    </span>
                </form>

                <button type="button"
                    onclick="toggleFullscreen()"
                    id="fullscreenToggleBtn"
                    class="hidden sm:flex min-w-[40px] min-h-[40px] items-center justify-center gn-btn-secondary"
                    title="Layar penuh"
                    aria-label="Aktifkan atau keluar dari layar penuh">
                    <i class="fa-solid fa-expand text-xs" id="fullscreenIcon" aria-hidden="true"></i>
                </button>

                <button type="button"
                    onclick="toggleTheme()"
                    id="themeToggleBtn"
                    class="flex min-w-[44px] min-h-[44px] sm:min-w-[40px] sm:min-h-[40px] items-center justify-center gn-btn-secondary"
                    title="Ganti tema terang atau gelap"
                    aria-label="Ganti tema terang atau gelap">
                    <i class="fa-solid fa-moon text-xs block dark:hidden" aria-hidden="true"></i>
                    <i class="fa-solid fa-sun text-xs hidden dark:block" style="color: var(--gn-orange);" aria-hidden="true"></i>
                </button>
            </div>
        </header>

        <main id="mainContent" tabindex="-1" class="flex-1 w-full px-3.5 sm:px-6 lg:px-8 py-4 sm:py-6 pb-24 lg:pb-6 focus:outline-none">
            @if(session('success'))
                <div role="status" class="mb-4 p-3.5 rounded-xl border gn-status-close flex items-center justify-between gap-3" style="border-color: currentColor;">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="fa-solid fa-circle-check text-base shrink-0" aria-hidden="true"></i>
                        <span class="text-xs sm:text-sm font-semibold">{{ session('success') }}</span>
                    </div>
                    <button type="button" onclick="this.parentElement.remove()" aria-label="Tutup pesan sukses" class="min-w-[36px] min-h-[36px] rounded-lg flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-xmark text-xs" aria-hidden="true"></i>
                    </button>
                </div>
            @endif

            @if(session('error'))
                <div role="alert" class="mb-4 p-3.5 rounded-xl border gn-status-danger flex items-center justify-between gap-3" style="border-color: currentColor;">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i class="fa-solid fa-triangle-exclamation text-base shrink-0" aria-hidden="true"></i>
                        <span class="text-xs sm:text-sm font-semibold">{{ session('error') }}</span>
                    </div>
                    <button type="button" onclick="this.parentElement.remove()" aria-label="Tutup pesan kesalahan" class="min-w-[36px] min-h-[36px] rounded-lg flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-xmark text-xs" aria-hidden="true"></i>
                    </button>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="hidden lg:block border-t py-3.5 px-6 text-center text-xs gn-muted" style="border-color: var(--gn-line); background-color: var(--gn-surface);">
            &copy; {{ date('Y') }} Gayuhnet Central Ticketing.
        </footer>

        @auth
        <nav aria-label="Navigasi bawah mobile"
            class="lg:hidden fixed inset-x-0 bottom-0 z-30 border-t gn-mobile-bottom-nav px-2 pt-1.5"
            style="background-color: var(--gn-surface); border-color: var(--gn-line);">
            <div class="grid grid-cols-4 gap-1">
                <a href="{{ route('dashboard') }}"
                    aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}"
                    class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-lg text-[11px] font-semibold transition-colors {{ request()->routeIs('dashboard') ? 'gn-nav-item is-active' : 'gn-muted' }}">
                    <i class="fa-solid fa-chart-pie text-sm" aria-hidden="true"></i>
                    <span>Dashboard</span>
                </a>
                <a href="{{ route('tickets.index') }}"
                    aria-current="{{ request()->routeIs('tickets.*') ? 'page' : 'false' }}"
                    class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-lg text-[11px] font-semibold transition-colors {{ request()->routeIs('tickets.*') ? 'gn-nav-item is-active' : 'gn-muted' }}">
                    <i class="fa-solid fa-ticket text-sm" aria-hidden="true"></i>
                    <span>Tiket</span>
                </a>
                <a href="{{ route('maps.index') }}"
                    aria-current="{{ request()->routeIs('maps.*') || request()->routeIs('odp.*') ? 'page' : 'false' }}"
                    class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-lg text-[11px] font-semibold transition-colors {{ request()->routeIs('maps.*') || request()->routeIs('odp.*') ? 'gn-nav-item is-active' : 'gn-muted' }}">
                    <i class="fa-solid fa-map-location-dot text-sm" aria-hidden="true"></i>
                    <span>Peta</span>
                </a>
                <button type="button"
                    onclick="openMobileMenu(this)"
                    aria-controls="mobileMenuDrawer"
                    class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-lg text-[11px] font-semibold gn-muted transition-colors">
                    <i class="fa-solid fa-bars text-sm" aria-hidden="true"></i>
                    <span>Lainnya</span>
                </button>
            </div>
        </nav>
        @endauth
    </div>

    <script>
        let lastMobileMenuTrigger = null;

        function toggleTheme() {
            if (document.documentElement.classList.contains('dark')) {
                document.documentElement.classList.remove('dark');
                localStorage.setItem('theme', 'light');
            } else {
                document.documentElement.classList.add('dark');
                localStorage.setItem('theme', 'dark');
            }
        }

        function applyDesktopSidebarState(collapsed) {
            const sidebar = document.getElementById('desktopSidebar');
            const btn = document.getElementById('sidebarCollapseBtn');
            const icon = document.getElementById('sidebarCollapseIcon');
            if (!sidebar || !btn || !icon) return;

            sidebar.classList.toggle('gn-sidebar-collapsed', collapsed);
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            btn.setAttribute('aria-label', collapsed ? 'Perlebar sidebar' : 'Kecilkan sidebar');
            btn.setAttribute('title', collapsed ? 'Perlebar sidebar' : 'Kecilkan sidebar');
            icon.classList.toggle('fa-angles-left', !collapsed);
            icon.classList.toggle('fa-angles-right', collapsed);
        }

        function toggleDesktopSidebar() {
            const sidebar = document.getElementById('desktopSidebar');
            if (!sidebar) return;
            const nextCollapsed = !sidebar.classList.contains('gn-sidebar-collapsed');
            applyDesktopSidebarState(nextCollapsed);
            localStorage.setItem('sidebarCollapsed', nextCollapsed ? '1' : '0');
        }

        function toggleFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(() => {});
            } else if (document.exitFullscreen) {
                document.exitFullscreen();
            }
        }

        document.addEventListener('fullscreenchange', () => {
            const icon = document.getElementById('fullscreenIcon');
            if (!icon) return;
            icon.classList.toggle('fa-expand', !document.fullscreenElement);
            icon.classList.toggle('fa-compress', !!document.fullscreenElement);
        });

        function openMobileMenu(trigger) {
            const drawer = document.getElementById('mobileMenuDrawer');
            const backdrop = document.getElementById('mobileMenuBackdrop');
            const btn = document.getElementById('mobileMenuBtn');
            if (!drawer || !backdrop) return;

            lastMobileMenuTrigger = trigger || btn || document.activeElement;
            drawer.classList.remove('-translate-x-full');
            drawer.classList.add('translate-x-0');
            backdrop.classList.remove('opacity-0', 'pointer-events-none');
            backdrop.classList.add('opacity-100');

            if (btn) btn.setAttribute('aria-expanded', 'true');
            document.body.classList.add('overflow-hidden');

            const closeBtn = document.getElementById('mobileMenuCloseBtn');
            if (closeBtn) closeBtn.focus();
        }

        function closeMobileMenu() {
            const drawer = document.getElementById('mobileMenuDrawer');
            const backdrop = document.getElementById('mobileMenuBackdrop');
            const btn = document.getElementById('mobileMenuBtn');
            if (!drawer || !backdrop || !drawer.classList.contains('translate-x-0')) return;

            drawer.classList.remove('translate-x-0');
            drawer.classList.add('-translate-x-full');
            backdrop.classList.remove('opacity-100');
            backdrop.classList.add('opacity-0', 'pointer-events-none');

            if (btn) btn.setAttribute('aria-expanded', 'false');
            document.body.classList.remove('overflow-hidden');

            if (lastMobileMenuTrigger && typeof lastMobileMenuTrigger.focus === 'function') {
                lastMobileMenuTrigger.focus();
                lastMobileMenuTrigger = null;
            }
        }

        function toggleMobileMenu(trigger) {
            const drawer = document.getElementById('mobileMenuDrawer');
            if (!drawer) return;
            if (drawer.classList.contains('translate-x-0')) {
                closeMobileMenu();
            } else {
                openMobileMenu(trigger);
            }
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeMobileMenu();
                if (typeof window.closeConfirmModal === 'function') {
                    window.closeConfirmModal();
                }
            }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                const searchInput = document.getElementById('globalTicketSearch') || document.querySelector('input[name="search"]');
                if (searchInput) searchInput.focus();
            }
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth >= 1024) {
                closeMobileMenu();
            }
        });

        document.addEventListener('DOMContentLoaded', () => {
            if (localStorage.getItem('sidebarCollapsed') === '1') {
                applyDesktopSidebarState(true);
            }
            document.querySelectorAll('#mobileMenuDrawer a').forEach(link => {
                link.addEventListener('click', () => closeMobileMenu());
            });
        });
    </script>

    <div id="globalToastContainer" aria-live="polite" class="fixed bottom-20 lg:bottom-5 right-4 z-50 flex flex-col gap-2 max-w-sm pointer-events-none"></div>

    <div id="globalConfirmModal"
        class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs"
        role="dialog"
        aria-modal="true"
        aria-labelledby="globalConfirmTitle">
        <div class="gn-surface max-w-md w-full p-5 sm:p-6 shadow-2xl space-y-4">
            <div class="flex items-start gap-3">
                <div id="globalConfirmIconWrapper" class="w-10 h-10 rounded-lg gn-status-danger flex items-center justify-center text-base shrink-0">
                    <i id="globalConfirmIcon" class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h3 id="globalConfirmTitle" class="text-sm sm:text-base font-bold">Konfirmasi Tindakan</h3>
                    <p id="globalConfirmMessage" class="text-xs gn-muted mt-1">Apakah Anda yakin ingin melanjutkan tindakan ini?</p>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeConfirmModal()" class="min-h-[44px] sm:min-h-[38px] px-4 py-2 text-xs gn-btn-secondary">
                    Batal
                </button>
                <button type="button" id="globalConfirmBtn" class="min-h-[44px] sm:min-h-[38px] px-4 py-2 text-xs gn-btn-danger">
                    Ya, Lanjutkan
                </button>
            </div>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
