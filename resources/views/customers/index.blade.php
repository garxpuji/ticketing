@extends('layouts.app')

@section('title', 'Data Pelanggan')

@section('content')
@php
    $canCreateTicket = in_array($user->role, ['admin', 'operator'], true);
    $advancedCount = collect(['billing_node_id', 'status', 'odp_name'])->filter(fn ($key) => request()->filled($key))->count();
@endphp
<div class="space-y-3 sm:space-y-5">
    <div class="gn-surface p-3 sm:p-6 grid grid-cols-[1fr_auto] items-center sm:flex sm:flex-col sm:items-stretch lg:flex-row lg:items-center lg:justify-between gap-2 sm:gap-4">
        <div>
            <h1 class="gn-page-title">Data Pelanggan</h1>
            <p class="hidden sm:block text-xs sm:text-sm gn-muted mt-1">
                Direktori pelanggan tersinkronisasi dari seluruh node server billing Gayuhnet.
            </p>
        </div>
        <div class="contents sm:flex sm:flex-row items-stretch sm:items-center gap-2.5">
            @if($canCreateTicket)
            <button type="button" hidden data-mobile-toggle aria-expanded="false" aria-controls="customerSync"
                class="sm:hidden gn-btn-secondary text-xs px-2 min-h-11">
                <i class="fa-solid fa-rotate mr-1" aria-hidden="true"></i>
                Sinkron<span class="sr-only">isasi billing</span>
                <i class="fa-solid fa-chevron-down ml-1" aria-hidden="true"></i>
            </button>
            <form id="customerSync" action="{{ route('customers.syncBilling') }}" method="POST" class="col-span-full min-w-0 flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                @csrf
                <label for="syncTenantSelect" class="sr-only">Pilih server billing untuk sinkronisasi</label>
                <select id="syncTenantSelect" name="tenant_code" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <option value="all">Semua Server Billing</option>
                    @foreach($tenants as $t)
                        <option value="{{ $t->tenant_code }}" {{ $t->tenant_code === 'BILL-001' ? 'selected' : '' }}>
                            [{{ $t->tenant_code }}] {{ $t->name }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" data-loading-text="Menyinkronkan..." class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary shrink-0">
                    <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                    <span>Sinkronkan data</span>
                </button>
            </form>
            @endif
            <a href="{{ route('dashboard') }}" class="hidden sm:inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary shrink-0">
                <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
                <span>Dashboard</span>
            </a>
        </div>
    </div>

    @if($syncFailures->isNotEmpty())
    <details class="gn-surface p-3.5 text-xs">
        <summary class="cursor-pointer font-semibold" style="color: var(--gn-danger-ink);">
            Sinkronisasi terakhir gagal untuk {{ $syncFailures->count() }} server billing. Data pelanggannya mungkin sudah lama.
        </summary>
        <ul class="mt-2.5 space-y-1.5">
            @foreach($syncFailures as $code => $failure)
            <li><span class="font-mono font-semibold">{{ $code }}</span>: {{ $failure['message'] }} <span class="gn-muted tabular-nums">({{ \Illuminate\Support\Carbon::parse($failure['at'])->format('d/m/Y H:i') }})</span></li>
            @endforeach
        </ul>
    </details>
    @endif

    <div class="gn-customer-status grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <a href="{{ route('customers.index', request()->except(['status', 'page'])) }}"
           class="gn-surface p-4 transition-colors {{ !request()->filled('status') ? 'border-2 gn-border-navy' : '' }}">
            <div class="text-xs font-semibold gn-muted">Total</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ number_format($totalCustomers) }}</div>
            <div class="text-xs gn-muted mt-0.5">Tersinkron</div>
        </a>

        <a href="{{ route('customers.index', array_merge(request()->except('page'), ['status' => 'active'])) }}"
           class="gn-stat-card gn-stat-card-green p-4 {{ request('status') === 'active' ? 'is-selected' : '' }}">
            <div class="flex items-center gap-1.5 text-xs font-semibold gn-stat-label">
                <span class="w-2 h-2 rounded-full gn-stat-dot shrink-0" aria-hidden="true"></span>
                <span>Aktif</span>
            </div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums gn-stat-value">{{ number_format($activeCustomers) }}</div>
            <div class="text-xs gn-muted gn-stat-sub mt-0.5">Layanan aktif</div>
        </a>

        <a href="{{ route('customers.index', array_merge(request()->except('page'), ['status' => 'isolated'])) }}"
           class="gn-stat-card gn-stat-card-orange p-4 {{ request('status') === 'isolated' ? 'is-selected' : '' }}">
            <div class="flex items-center gap-1.5 text-xs font-semibold gn-stat-label">
                <span class="w-2 h-2 rounded-full gn-stat-dot shrink-0" aria-hidden="true"></span>
                <span>Isolir</span>
            </div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums gn-stat-value">{{ number_format($isolatedCustomers) }}</div>
            <div class="text-xs gn-muted gn-stat-sub mt-0.5">Terisolir</div>
        </a>

        <a href="{{ route('customers.index', array_merge(request()->except('page'), ['status' => 'inactive'])) }}"
           class="gn-stat-card gn-stat-card-red p-4 {{ request('status') === 'inactive' ? 'is-selected' : '' }}">
            <div class="flex items-center gap-1.5 text-xs font-semibold gn-stat-label">
                <span class="w-2 h-2 rounded-full gn-stat-dot shrink-0" aria-hidden="true"></span>
                <span>Nonaktif</span>
            </div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums gn-stat-value">{{ number_format($inactiveCustomers) }}</div>
            <div class="text-xs gn-muted gn-stat-sub mt-0.5">Berhenti langganan</div>
        </a>

        <a href="{{ route('customers.index', array_merge(request()->except('page'), ['status' => 'free'])) }}"
           class="col-span-2 sm:col-span-1 gn-stat-card gn-stat-card-blue p-4 {{ request('status') === 'free' ? 'is-selected' : '' }}">
            <div class="flex items-center gap-1.5 text-xs font-semibold gn-stat-label">
                <span class="w-2 h-2 rounded-full gn-stat-dot shrink-0" aria-hidden="true"></span>
                <span>Free</span>
            </div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums gn-stat-value">{{ number_format($freeCustomers) }}</div>
            <div class="text-xs gn-muted gn-stat-sub mt-0.5">Gratis / promo</div>
        </a>
    </div>

    <div class="gn-surface p-3 sm:p-5">
        <form action="{{ route('customers.index') }}" method="GET" class="space-y-3 sm:space-y-4">
            <div>
                <label for="customerGlobalSearch" class="block text-xs font-semibold mb-1.5">Pencarian pelanggan</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none"><i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i></span>
                    <input type="text" id="customerGlobalSearch" name="search" value="{{ request('search') }}"
                           placeholder="No. layanan, nama, telepon, IP, PPPoE, atau ODP..."
                           class="w-full pl-9 pr-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>
            <button type="button" hidden data-mobile-toggle aria-expanded="false" aria-controls="customerAdvanced"
                class="sm:hidden gn-btn-secondary text-xs min-h-11 w-full">
                Filter lanjutan @if($advancedCount) ({{ $advancedCount }} aktif) @endif
                <i class="fa-solid fa-chevron-down ml-1" aria-hidden="true"></i>
            </button>
            <div id="customerAdvanced" class="grid gap-3 sm:gap-4 sm:grid-cols-2 {{ $user->role !== 'technician' && !empty($odpList) && count($odpList) ? 'xl:grid-cols-3' : '' }}">
            @if($user->role !== 'technician')
            <div>
                <label for="customerBillingNodeFilter" class="block text-xs font-semibold mb-1.5">Server billing</label>
                <select id="customerBillingNodeFilter" name="billing_node_id" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <option value="">Semua Server</option>
                    @foreach($tenants as $t)
                        <option value="{{ $t->id }}" {{ request('billing_node_id') == $t->id ? 'selected' : '' }}>
                            [{{ $t->tenant_code }}] {{ $t->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            <div>
                <label for="customerStatusFilter" class="block text-xs font-semibold mb-1.5">Status langganan</label>
                <select id="customerStatusFilter" name="status" data-no-searchable class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="isolated" {{ request('status') === 'isolated' ? 'selected' : '' }}>Isolir</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                    <option value="free" {{ request('status') === 'free' ? 'selected' : '' }}>Free</option>
                </select>
            </div>

            @if(isset($odpList) && count($odpList) > 0)
            <div>
                <label for="customerOdpFilter" class="block text-xs font-semibold mb-1.5">Titik ODP</label>
                <select id="customerOdpFilter" name="odp_name" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <option value="">Semua Titik ODP</option>
                    @foreach($odpList as $odp)
                        <option value="{{ $odp }}" {{ request('odp_name') === $odp ? 'selected' : '' }}>{{ $odp }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            </div>

            <div class="col-span-full flex flex-wrap items-stretch sm:items-center justify-between sm:justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <a href="{{ route('customers.index') }}" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 sm:px-4 py-2 text-xs gn-btn-secondary">
                    Reset<span class="hidden sm:inline">&nbsp;Filter</span>
                </a>
                <button type="submit" data-loading-text="Mencari..." class="inline-flex items-center justify-center gap-1.5 min-h-[44px] sm:min-h-[40px] px-3 sm:px-5 py-2 text-xs gn-btn-primary">
                    <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                    <span>Cari<span class="hidden sm:inline"> Pelanggan</span></span>
                </button>
            </div>
        </form>
    </div>

    <div class="gn-surface overflow-hidden">
        <div class="p-4 sm:p-5 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="border-color: var(--gn-line);">
            <div>
                <h2 class="font-bold text-sm sm:text-base">Daftar Pelanggan</h2>
                <span class="text-xs gn-muted tabular-nums">Menampilkan {{ $customers->count() }} dari {{ number_format($customers->total()) }} pelanggan</span>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <div class="inline-flex items-center rounded-lg gn-surface-alt p-1 gap-0.5">
                    <span class="px-1 text-[11px] sm:text-xs sm:px-2 gn-muted font-medium">Layanan:</span>
                    <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'no_services', 'sort_dir' => 'asc']) }}"
                       class="inline-flex min-h-11 min-w-11 items-center justify-center sm:min-h-9 px-1.5 sm:px-2.5 py-1.5 rounded-md font-semibold {{ request('sort_by') === 'no_services' && request('sort_dir', 'asc') === 'asc' ? 'gn-btn-primary' : 'gn-muted' }}">
                        0-9
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'no_services', 'sort_dir' => 'desc']) }}"
                       class="inline-flex min-h-11 min-w-11 items-center justify-center sm:min-h-9 px-1.5 sm:px-2.5 py-1.5 rounded-md font-semibold {{ request('sort_by') === 'no_services' && request('sort_dir') === 'desc' ? 'gn-btn-primary' : 'gn-muted' }}">
                        9-0
                    </a>
                </div>

                <div class="inline-flex items-center rounded-lg gn-surface-alt p-1 gap-0.5">
                    <span class="px-1 text-[11px] sm:text-xs sm:px-2 gn-muted font-medium">Nama:</span>
                    <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'name', 'sort_dir' => 'asc']) }}"
                       class="inline-flex min-h-11 min-w-11 items-center justify-center sm:min-h-9 px-1.5 sm:px-2.5 py-1.5 rounded-md font-semibold {{ request('sort_by') === 'name' && request('sort_dir', 'asc') === 'asc' ? 'gn-btn-primary' : 'gn-muted' }}">
                        A-Z
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['sort_by' => 'name', 'sort_dir' => 'desc']) }}"
                       class="inline-flex min-h-11 min-w-11 items-center justify-center sm:min-h-9 px-1.5 sm:px-2.5 py-1.5 rounded-md font-semibold {{ request('sort_by') === 'name' && request('sort_dir') === 'desc' ? 'gn-btn-primary' : 'gn-muted' }}">
                        Z-A
                    </a>
                </div>

                @if(request('sort_by'))
                    <a href="{{ request()->fullUrlWithQuery(['sort_by' => null, 'sort_dir' => null]) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center sm:min-h-9 px-3 py-1.5 text-xs gn-btn-secondary">
                        Reset urutan
                    </a>
                @endif
            </div>
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b font-semibold gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                    <tr>
                        <th class="px-4 py-3 text-center w-12">No</th>
                        @if($user->role !== 'technician')
                        <th class="px-4 py-3">Billing</th>
                        @endif
                        <th class="px-4 py-3">No. Layanan & Jaringan</th>
                        <th class="px-4 py-3">Pelanggan</th>
                        <th class="px-4 py-3">Kontak & Alamat</th>
                        <th class="px-4 py-3">Paket</th>
                        <th class="px-4 py-3">ODP</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($customers as $index => $customer)
                        @php
                            $billing = $customer->billingNode ?? ($billingMap[$customer->billing_instance_id] ?? null);
                            $phoneClean = \App\Support\PhoneNumber::whatsapp($customer->phone);
                            $custStatus = strtolower($customer->status ?? 'active');
                        @endphp
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="px-4 py-3.5 text-center gn-muted tabular-nums">{{ $customers->firstItem() + $index }}</td>
                            @if($user->role !== 'technician')
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($billing)
                                    <span class="px-2 py-0.5 rounded-md font-mono font-semibold text-[11px]" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                                        {{ $billing->tenant_code }}
                                    </span>
                                @else
                                    <span class="gn-muted">-</span>
                                @endif
                            </td>
                            @endif
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="font-mono font-bold" style="color: var(--gn-navy-ink);">{{ $customer->no_services }}</div>
                                @if($customer->pppoe_user)
                                    <div class="mt-0.5 text-[11px] font-mono gn-muted truncate max-w-[150px]" title="PPPoE: {{ $customer->pppoe_user }}">{{ $customer->pppoe_user }}</div>
                                @endif
                                @if($customer->ip_address)
                                    <div class="mt-1 flex items-center gap-1">
                                        <span class="font-mono text-[11px] px-1.5 py-0.5 rounded gn-status-pending">{{ $customer->ip_address }}</span>
                                        <button type="button"
                                            data-ip="{{ $customer->ip_address }}"
                                            onclick="copyWithFeedback(this, this.dataset.ip, 'Alamat IP disalin')"
                                            aria-label="Salin IP {{ $customer->ip_address }}"
                                            class="p-1 gn-muted hover:opacity-80">
                                            <i class="fa-regular fa-copy text-[11px]" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold">{{ $customer->name ?? $customer->customer_name }}</div>
                                <div class="text-[11px] gn-muted font-mono">ID #{{ $customer->remote_customer_id ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3.5 max-w-xs">
                                <div class="font-medium">{{ $customer->phone ?? $customer->customer_phone ?? '-' }}</div>
                                <p class="line-clamp-1 gn-muted text-[11px] mt-0.5">{{ $customer->address ?? $customer->customer_address ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="font-semibold">{{ $customer->package_name ?? 'Regular' }}</div>
                                @if($customer->monthly_fee)
                                    <div class="text-[11px] gn-muted tabular-nums">Rp {{ number_format($customer->monthly_fee, 0, ',', '.') }}/bln</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($customer->odp_name)
                                    <span class="px-2 py-0.5 rounded-md font-mono text-[11px] gn-surface-alt">{{ $customer->odp_name }}</span>
                                @else
                                    <span class="gn-muted">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                @if($custStatus === 'active')
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Aktif</span>
                                @elseif($custStatus === 'isolated')
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-orange">Isolir</span>
                                @elseif($custStatus === 'free')
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Free</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if($phoneClean)
                                        <a href="https://wa.me/{{ $phoneClean }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1 text-[11px] gn-btn-secondary">
                                            <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WA
                                        </a>
                                    @endif
                                    @if($customer->latitude && $customer->longitude)
                                        <a href="https://www.google.com/maps/place/{{ $customer->latitude }},{{ $customer->longitude }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1 text-[11px] gn-btn-secondary">
                                            <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> Peta
                                        </a>
                                    @endif
                                    <button type="button"
                                            data-id="{{ $customer->id }}"
                                            data-name="{{ $customer->name ?? $customer->customer_name }}"
                                            data-no-services="{{ $customer->no_services }}"
                                            data-ip="{{ $customer->ip_address ?? '' }}"
                                            data-pppoe="{{ $customer->pppoe_user ?? '' }}"
                                            onclick="openPingModalFromEl(this)"
                                            class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1 text-[11px] gn-btn-secondary">
                                        <i class="fa-solid fa-signal text-[10px]" aria-hidden="true"></i> Ping
                                    </button>
                                    @if($canCreateTicket)
                                    <button type="button"
                                            data-no-services="{{ $customer->no_services }}"
                                            data-name="{{ $customer->name ?? $customer->customer_name }}"
                                            data-phone="{{ $customer->phone ?? $customer->customer_phone }}"
                                            data-address="{{ $customer->address ?? $customer->customer_address }}"
                                            data-billing-id="{{ $customer->billing_node_id ?? $customer->billing_instance_id }}"
                                            onclick="openCreateTicketFromEl(this)"
                                            class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1 text-[11px] gn-btn-primary">
                                        <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i> Tiket
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $user->role !== 'technician' ? '9' : '8' }}" class="px-4 py-12 text-center">
                                <p class="font-semibold text-sm">
                                    @if(request('search'))
                                        Tidak ditemukan pelanggan untuk "{{ request('search') }}".
                                    @else
                                        Belum ada data pelanggan tersinkronisasi.
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="block md:hidden divide-y" style="border-color: var(--gn-line);">
            @forelse($customers as $customer)
                @php
                    $billing = $customer->billingNode ?? ($billingMap[$customer->billing_instance_id] ?? null);
                    $phoneClean = \App\Support\PhoneNumber::whatsapp($customer->phone);
                    $custStatus = strtolower($customer->status ?? 'active');
                @endphp
                <div class="p-4 space-y-3 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono font-bold" style="color: var(--gn-navy-ink);">{{ $customer->no_services }}</span>
                        @if($custStatus === 'active')
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Aktif</span>
                        @elseif($custStatus === 'isolated')
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-orange">Isolir</span>
                        @elseif($custStatus === 'free')
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Free</span>
                        @else
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger">Nonaktif</span>
                        @endif
                    </div>

                    <div>
                        <div class="font-bold text-sm">{{ $customer->name ?? $customer->customer_name }}</div>
                        <div class="gn-muted mt-0.5">{{ $customer->phone ?? $customer->customer_phone ?? '-' }}</div>
                        <p class="gn-muted line-clamp-1 mt-0.5">{{ $customer->address ?? $customer->customer_address ?? '-' }}</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        @if($user->role !== 'technician' && $billing)
                            <span class="px-2 py-0.5 rounded font-mono font-semibold" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">{{ $billing->tenant_code }}</span>
                        @endif
                        <span class="px-2 py-0.5 rounded gn-surface-alt">{{ $customer->package_name ?? 'Regular' }}</span>
                        @if($customer->odp_name)
                            <span class="px-2 py-0.5 rounded font-mono gn-surface-alt">{{ $customer->odp_name }}</span>
                        @endif
                        @if($customer->ip_address)
                            <span class="px-2 py-0.5 rounded font-mono gn-status-pending">{{ $customer->ip_address }}</span>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-1">
                        @if($phoneClean)
                            <a href="https://wa.me/{{ $phoneClean }}" target="_blank" rel="noopener noreferrer" class="min-h-[44px] flex items-center justify-center gap-1.5 px-3 py-2 text-xs gn-btn-secondary">
                                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WA
                            </a>
                        @else
                            <button type="button" disabled class="min-h-[44px] flex items-center justify-center gap-1.5 px-3 py-2 text-xs gn-btn-secondary">
                                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WA
                            </button>
                        @endif

                        @if($customer->latitude && $customer->longitude)
                            <a href="https://www.google.com/maps/place/{{ $customer->latitude }},{{ $customer->longitude }}" target="_blank" rel="noopener noreferrer" class="min-h-[44px] flex items-center justify-center gap-1.5 px-3 py-2 text-xs gn-btn-secondary">
                                <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> Peta
                            </a>
                        @else
                            <button type="button" disabled class="min-h-[44px] flex items-center justify-center gap-1.5 px-3 py-2 text-xs gn-btn-secondary">
                                <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> Peta
                            </button>
                        @endif

                        <button type="button"
                                data-id="{{ $customer->id }}"
                                data-name="{{ $customer->name ?? $customer->customer_name }}"
                                data-no-services="{{ $customer->no_services }}"
                                data-ip="{{ $customer->ip_address ?? '' }}"
                                data-pppoe="{{ $customer->pppoe_user ?? '' }}"
                                onclick="openPingModalFromEl(this)"
                                class="{{ $canCreateTicket ? '' : 'col-span-full' }} min-h-[44px] flex items-center justify-center gap-1.5 px-3 py-2 text-xs gn-btn-secondary">
                            <i class="fa-solid fa-signal" aria-hidden="true"></i> Ping
                        </button>
                        @if($canCreateTicket)
                        <button type="button"
                                data-no-services="{{ $customer->no_services }}"
                                data-name="{{ $customer->name ?? $customer->customer_name }}"
                                data-phone="{{ $customer->phone ?? $customer->customer_phone }}"
                                data-address="{{ $customer->address ?? $customer->customer_address }}"
                                data-billing-id="{{ $customer->billing_node_id ?? $customer->billing_instance_id }}"
                                onclick="openCreateTicketFromEl(this)"
                                class="min-h-[44px] flex items-center justify-center gap-1.5 px-3 py-2 text-xs gn-btn-primary">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tiket
                        </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-xs gn-muted">Belum ada data pelanggan yang cocok.</div>
            @endforelse
        </div>

        @if($customers->hasPages())
            <div class="p-4 border-t" style="border-color: var(--gn-line);">
                {{ $customers->links() }}
            </div>
        @endif
    </div>
</div>

@if($canCreateTicket)
<dialog id="quickTicketModal" aria-modal="true" aria-labelledby="quickTicketTitle" class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="fixed inset-0 bg-slate-950/60" onclick="document.getElementById('quickTicketModal').close()"></div>
    <div class="relative gn-surface rounded-b-none sm:rounded-xl shadow-2xl w-full max-w-xl max-h-[90dvh] overflow-y-auto z-10">
        <div class="sticky top-0 border-b p-4 sm:p-5 flex items-center justify-between z-10" style="background-color: var(--gn-surface); border-color: var(--gn-line);">
            <div>
                <h2 id="quickTicketTitle" class="text-base font-bold">Buat Tiket Gangguan</h2>
                <p class="text-xs gn-muted">Data pelanggan terisi otomatis dari baris yang dipilih.</p>
            </div>
            <button type="button" onclick="document.getElementById('quickTicketModal').close()" aria-label="Tutup modal buat tiket" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('tickets.store') }}" method="POST" class="p-4 sm:p-5 space-y-3.5">
            @csrf
            <input type="hidden" name="billing_instance_id" id="qt_billing_id">

            <div>
                <label for="qt_customer_name" class="block text-xs font-semibold mb-1.5">Nama pelanggan</label>
                <input type="text" name="customer_name" id="qt_customer_name" required readonly class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="qt_no_services" class="block text-xs font-semibold mb-1.5">No. layanan</label>
                    <input type="text" name="no_services" id="qt_no_services" required readonly class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input font-mono font-bold text-xs">
                </div>
                <div>
                    <label for="qt_customer_phone" class="block text-xs font-semibold mb-1.5">No. telepon</label>
                    <input type="text" name="customer_phone" id="qt_customer_phone" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>

            <div>
                <label for="qt_customer_address" class="block text-xs font-semibold mb-1.5">Alamat</label>
                <textarea name="customer_address" id="qt_customer_address" rows="2" class="w-full px-3 py-2 gn-input text-xs"></textarea>
            </div>

            <div>
                <label for="qt_category_name" class="block text-xs font-semibold mb-1.5">Kategori gangguan</label>
                <input type="text" id="qt_category_name" name="category_name" placeholder="FO putus, ONT merah, internet lambat" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
            </div>

            <div>
                <label for="qt_problem_desc" class="block text-xs font-semibold mb-1.5">Deskripsi masalah <span style="color: var(--gn-danger-ink);">*</span></label>
                <textarea id="qt_problem_desc" name="problem_description" rows="3" required placeholder="Jelaskan laporan kendala pelanggan..." class="w-full px-3 py-2 gn-input text-xs"></textarea>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="document.getElementById('quickTicketModal').close()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Buat Tiket</button>
            </div>
        </form>
    </div>
</dialog>
@endif

<dialog id="pingDiagnosticModal" aria-modal="true" aria-labelledby="pingDialogTitle" class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="fixed inset-0 bg-slate-950/70" onclick="closePingModal()"></div>
    <div class="relative gn-surface rounded-b-none sm:rounded-xl shadow-2xl w-full max-w-xl max-h-[90dvh] overflow-y-auto z-10">
        <div class="sticky top-0 border-b p-4 sm:p-5 flex items-center justify-between z-10" style="background-color: var(--gn-surface); border-color: var(--gn-line);">
            <div class="min-w-0">
                <h2 id="pingDialogTitle" class="text-base font-bold flex items-center gap-2 flex-wrap">
                    <span>Diagnostic Ping</span>
                    <span id="ping_header_no_services" class="font-mono text-xs px-2 py-0.5 rounded gn-surface-alt"></span>
                </h2>
                <p id="ping_header_customer_name" class="text-xs gn-muted truncate mt-0.5"></p>
            </div>
            <button type="button" onclick="closePingModal()" aria-label="Tutup modal ping" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center shrink-0">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <div class="p-4 sm:p-5 space-y-4">
            <div class="gn-surface-alt p-3.5 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <div class="text-xs font-semibold gn-muted">Alamat IP (PPPoE / Queue MikroTik)</div>
                        <div class="flex items-center gap-2 mt-1 flex-wrap">
                            <span id="ping_display_ip" class="font-mono font-bold text-sm sm:text-base">-</span>
                            <button type="button" id="ping_copy_ip_btn" onclick="copyWithFeedback(this, currentPingIpAddress, 'Alamat IP disalin')" aria-label="Salin alamat IP" class="hidden p-1 gn-muted">
                                <i class="fa-regular fa-copy text-xs" aria-hidden="true"></i>
                            </button>
                            <span id="ping_ip_badge" class="hidden text-[11px] font-semibold px-2 py-0.5 rounded-md gn-status-close">MikroTik Live</span>
                        </div>
                    </div>
                    <button type="button" id="ping_btn_action" onclick="executePing()" class="w-full sm:w-auto min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary inline-flex items-center justify-center gap-1.5 shrink-0">
                        <i class="fa-solid fa-signal" id="ping_btn_icon" aria-hidden="true"></i>
                        <span id="ping_btn_text">Mulai Ping</span>
                    </button>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-2 border-t text-xs" style="border-color: var(--gn-line);">
                    <div>
                        <span class="gn-muted text-[11px] block">PPPoE / Static</span>
                        <span id="ping_target_pppoe" class="font-mono font-semibold truncate block">-</span>
                    </div>
                    <div>
                        <span class="gn-muted text-[11px] block">Router Gateway</span>
                        <span id="ping_target_router" class="font-semibold truncate block">-</span>
                    </div>
                    <div>
                        <span class="gn-muted text-[11px] block">Uptime Sesi</span>
                        <span id="ping_target_uptime" class="font-mono truncate block">-</span>
                    </div>
                    <div>
                        <span class="gn-muted text-[11px] block">Caller ID / MAC</span>
                        <span id="ping_target_caller" class="font-mono truncate block">-</span>
                    </div>
                </div>
            </div>

            <div id="ping_status_banner" aria-live="polite" class="p-3.5 rounded-lg border gn-surface-alt flex items-center gap-3">
                <div id="ping_status_icon_wrap" class="w-9 h-9 rounded-lg gn-surface flex items-center justify-center shrink-0">
                    <i id="ping_status_icon" class="fa-solid fa-circle-info text-base" aria-hidden="true"></i>
                </div>
                <div>
                    <div id="ping_status_title" class="font-bold text-xs sm:text-sm">Siap menguji konektivitas</div>
                    <div id="ping_status_subtitle" class="text-xs gn-muted">Tekan Mulai Ping untuk mengirim 3 paket ICMP echo.</div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div class="p-3 gn-surface-alt text-center">
                    <div class="text-[11px] font-semibold gn-muted">Latensi rata-rata</div>
                    <div id="ping_metric_latency" class="text-base sm:text-lg font-mono font-bold mt-1 tabular-nums">-</div>
                </div>
                <div class="p-3 gn-surface-alt text-center">
                    <div class="text-[11px] font-semibold gn-muted">Packet loss</div>
                    <div id="ping_metric_loss" class="text-base sm:text-lg font-mono font-bold mt-1 tabular-nums">-</div>
                </div>
                <div class="p-3 gn-surface-alt text-center">
                    <div class="text-[11px] font-semibold gn-muted">Min / Max</div>
                    <div id="ping_metric_minmax" class="text-xs sm:text-sm font-mono font-bold mt-1.5 tabular-nums truncate">-</div>
                </div>
            </div>

            <div class="space-y-1.5">
                <div class="flex items-center justify-between text-xs gn-muted">
                    <span class="font-semibold">Output ICMP</span>
                    <button type="button" onclick="copyWithFeedback(this, document.getElementById('ping_raw_output').innerText, 'Output ping disalin')" class="inline-flex items-center gap-1.5 underline font-semibold" style="color: var(--gn-navy-ink);">
                        <i class="fa-regular fa-copy" aria-hidden="true"></i>
                        Salin output
                    </button>
                </div>
                <div class="bg-[#0B1020] text-[#F1F5F9] p-3.5 rounded-lg border font-mono text-xs leading-relaxed overflow-x-auto min-h-[90px] max-h-48" style="border-color: var(--gn-line);">
                    <pre id="ping_raw_output" class="whitespace-pre-wrap">Menunggu pengujian...</pre>
                </div>
            </div>

            <div class="flex justify-end pt-2 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closePingModal()" class="w-full sm:w-auto min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</dialog>

<script>
let currentPingCustomerId = null;
let pingRun = 0;
let currentPingNoServices = '';
let currentPingIpAddress = '';
let currentPingPppoe = '';

@if($canCreateTicket)
function openCreateTicketForCustomer(noServices, name, phone, address, billingId) {
    document.getElementById('qt_no_services').value = noServices || '';
    document.getElementById('qt_customer_name').value = name || '';
    document.getElementById('qt_customer_phone').value = phone || '';
    document.getElementById('qt_customer_address').value = address || '';
    document.getElementById('qt_billing_id').value = billingId || '1';
    document.getElementById('quickTicketModal').showModal();
}
@endif

const copyResetTimers = new WeakMap();

function copySelectedText(button, text) {
    // Local HTTP installations may lack the asynchronous Clipboard API.
    const field = document.createElement('textarea');
    field.value = text;
    field.readOnly = true;
    field.className = 'fixed top-0 left-0 opacity-0 pointer-events-none';
    (button.closest('dialog') || document.body).appendChild(field);
    try {
        field.select();
        return document.execCommand('copy');
    } finally {
        field.remove();
        button.focus({ preventScroll: true });
    }
}

async function copyWithFeedback(button, text, message) {
    if (!text) return;
    const icon = button.querySelector('i');
    const restoreIcon = () => {
        icon.classList.remove('fa-solid', 'fa-check', 'gn-copy-success');
        icon.classList.add('fa-regular', 'fa-copy');
    };
    clearTimeout(copyResetTimers.get(button));
    restoreIcon();
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
        } else if (!copySelectedText(button, text)) {
            throw new Error('Copy unavailable');
        }
    } catch {
        window.showToast('Gagal menyalin. Pilih teks dan salin secara manual.', 'error');
        return;
    }

    icon.classList.remove('fa-regular', 'fa-copy');
    icon.classList.add('fa-solid', 'fa-check', 'gn-copy-success');
    copyResetTimers.set(button, setTimeout(restoreIcon, 1500));
    window.showToast(message, 'success');
}

function openPingModalFromEl(btn) {
    if (!btn) return;
    openPingModal(
        btn.dataset.id,
        btn.dataset.name || '',
        btn.dataset.noServices || '',
        btn.dataset.ip || '',
        btn.dataset.pppoe || ''
    );
}

@if($canCreateTicket)
function openCreateTicketFromEl(btn) {
    if (!btn) return;
    openCreateTicketForCustomer(
        btn.dataset.noServices || '',
        btn.dataset.name || '',
        btn.dataset.phone || '',
        btn.dataset.address || '',
        btn.dataset.billingId || ''
    );
}
@endif

function openPingModal(customerId, customerName, noServices, ipAddress, pppoeUser) {
    currentPingCustomerId = customerId;
    currentPingNoServices = noServices;
    currentPingIpAddress = ipAddress || '';
    currentPingPppoe = pppoeUser || '';

    document.getElementById('ping_header_no_services').innerText = noServices || '-';
    document.getElementById('ping_header_customer_name').innerText = customerName || 'Pelanggan';

    const displayIp = document.getElementById('ping_display_ip');
    const copyIpBtn = document.getElementById('ping_copy_ip_btn');
    const badge = document.getElementById('ping_ip_badge');

    if (ipAddress && ipAddress.trim() !== '') {
        displayIp.innerText = ipAddress;
        copyIpBtn.classList.remove('hidden');
        badge.classList.remove('hidden');
    } else {
        displayIp.innerText = 'Mencari dari MikroTik...';
        copyIpBtn.classList.add('hidden');
        badge.classList.add('hidden');
    }

    document.getElementById('ping_target_pppoe').innerText = pppoeUser || '-';
    document.getElementById('ping_target_router').innerText = '-';
    document.getElementById('ping_target_uptime').innerText = '-';
    document.getElementById('ping_target_caller').innerText = '-';

    resetPingUI();
    document.getElementById('pingDiagnosticModal').showModal();
    executePing();
}

function closePingModal() {
    document.getElementById('pingDiagnosticModal')?.close();
}

function setPingBanner(statusClass, iconClass, titleText, subtitleText) {
    const banner = document.getElementById('ping_status_banner');
    const icon = document.getElementById('ping_status_icon');
    const title = document.getElementById('ping_status_title');
    const subtitle = document.getElementById('ping_status_subtitle');
    banner.className = `p-3.5 rounded-lg border flex items-center gap-3 ${statusClass}`;
    banner.style.borderColor = statusClass === 'gn-surface-alt' ? 'var(--gn-line)' : 'currentColor';
    icon.className = `${iconClass} text-base`;
    title.innerText = titleText;
    subtitle.innerText = subtitleText;
}

function resetPingUI() {
    setPingBanner('gn-surface-alt', 'fa-solid fa-circle-info', 'Siap menguji konektivitas', 'Memeriksa sesi aktif MikroTik dan menguji ICMP echo...');
    document.getElementById('ping_metric_latency').innerText = '-';
    document.getElementById('ping_metric_loss').innerText = '-';
    document.getElementById('ping_metric_minmax').innerText = '-';
    document.getElementById('ping_raw_output').innerText = 'Menunggu proses pengujian...';

    const btn = document.getElementById('ping_btn_action');
    btn.disabled = false;
    document.getElementById('ping_btn_icon').className = 'fa-solid fa-signal';
    document.getElementById('ping_btn_text').innerText = 'Mulai Ping';
}

async function executePing() {
    if (!currentPingCustomerId) return;
    const run = ++pingRun;

    const btn = document.getElementById('ping_btn_action');
    const btnIcon = document.getElementById('ping_btn_icon');
    const btnText = document.getElementById('ping_btn_text');
    const rawOutput = document.getElementById('ping_raw_output');

    btn.disabled = true;
    btnIcon.className = 'fa-solid fa-spinner fa-spin';
    btnText.innerText = 'Memeriksa...';

    setPingBanner('gn-status-pending', 'fa-solid fa-arrows-rotate fa-spin', 'Memeriksa sesi MikroTik dan menjalankan ping...', 'Menghitung latensi dan packet loss pelanggan.');
    rawOutput.innerText = `Menghubungi router MikroTik untuk ${currentPingNoServices}...`;

    try {
        const response = await fetch(`/customers/${currentPingCustomerId}/ping`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Accept': 'application/json'
            }
        });

        const data = await response.json();
        // Another customer was opened while this ping was running.
        if (run !== pingRun) return;
        btn.disabled = false;
        btnIcon.className = 'fa-solid fa-rotate';
        btnText.innerText = 'Ping Ulang';

        if (data.status === 'offline_mikrotik') {
            setPingBanner('gn-status-danger', 'fa-solid fa-circle-xmark', 'Offline di MikroTik', data.message || 'Sesi PPPoE atau Queue tidak aktif di router.');
            document.getElementById('ping_display_ip').innerText = 'Tidak ada sesi aktif';
            document.getElementById('ping_copy_ip_btn').classList.add('hidden');
            document.getElementById('ping_ip_badge').classList.add('hidden');

            if (data.session) {
                document.getElementById('ping_target_pppoe').innerText = data.session.pppoe_user || data.session.user_mikrotik || '-';
                document.getElementById('ping_target_router').innerText = data.session.router_alias || '-';
                document.getElementById('ping_target_uptime').innerText = data.session.last_disconnect ? `Putus: ${data.session.last_disconnect}` : 'Offline';
                document.getElementById('ping_target_caller').innerText = data.session.caller_id || '-';
            }

            document.getElementById('ping_metric_latency').innerText = '-';
            document.getElementById('ping_metric_loss').innerText = '100%';
            document.getElementById('ping_metric_minmax').innerText = 'Offline';
            rawOutput.innerText = `Status: OFFLINE MIKROTIK\n${data.message}`;
            window.showToast('Pelanggan offline di MikroTik', 'error');
            return;
        }

        if (!response.ok || !data.success) {
            setPingBanner('gn-status-danger', 'fa-solid fa-triangle-exclamation', 'Pengujian Gagal', data.message || 'Terjadi kesalahan saat mengeksekusi ping.');
            rawOutput.innerText = data.message || 'Gagal menjalankan ping.';
            window.showToast(data.message || 'Gagal melakukan ping', 'error');
            return;
        }

        const routerUnchecked = data.session?.is_online === null;
        const lastIpNote = routerUnchecked ? ' Router tidak bisa diperiksa, jadi ping memakai IP terakhir yang tercatat dan bisa saja sudah berubah.' : '';

        if (data.customer && data.customer.ip_address) {
            currentPingIpAddress = data.customer.ip_address;
            document.getElementById('ping_display_ip').innerText = data.customer.ip_address;
            document.getElementById('ping_copy_ip_btn').classList.remove('hidden');
            document.getElementById('ping_ip_badge').classList.remove('hidden');
        }

        if (data.session) {
            document.getElementById('ping_target_pppoe').innerText = data.session.pppoe_user || data.session.user_mikrotik || currentPingPppoe || '-';
            document.getElementById('ping_target_router').innerText = data.session.router_alias || '-';
            document.getElementById('ping_target_uptime').innerText = data.session.uptime || (routerUnchecked ? 'Tidak bisa diperiksa' : 'Aktif');
            document.getElementById('ping_target_caller').innerText = data.session.caller_id || '-';
        }

        const res = data.result;
        rawOutput.innerText = res.raw_output || 'Tidak ada output mentah.';
        document.getElementById('ping_metric_latency').innerText = res.latency_ms !== null ? `${res.latency_ms} ms` : '-';
        document.getElementById('ping_metric_loss').innerText = res.packet_loss_pct !== null ? `${res.packet_loss_pct}%` : '-';
        document.getElementById('ping_metric_minmax').innerText = res.min_latency_ms !== null && res.max_latency_ms !== null
            ? `${res.min_latency_ms}ms / ${res.max_latency_ms}ms`
            : `${res.duration_ms} ms`;

        if (res.status === 'online') {
            setPingBanner('gn-status-close', 'fa-solid fa-circle-check', `Online: respon normal (${res.latency_ms ?? 0} ms)`, `Semua paket ICMP diterima (${res.packet_loss_pct ?? 0}% loss).${lastIpNote}`);
            window.showToast(`Online (${res.latency_ms ?? 0} ms)`, 'success');
        } else if (res.status === 'unstable') {
            setPingBanner('gn-status-process', 'fa-solid fa-triangle-exclamation', `Tidak stabil: packet loss ${res.packet_loss_pct}%`, 'Sebagian paket hilang atau redaman tinggi.' + lastIpNote);
            window.showToast(`Tidak stabil (${res.packet_loss_pct}% loss)`, 'warning');
        } else {
            setPingBanner('gn-status-danger', 'fa-solid fa-circle-xmark', 'Offline: request timed out (100% loss)', 'Tidak ada balasan dari perangkat pelanggan.' + lastIpNote);
            window.showToast('Offline (RTO / Unreachable)', 'error');
        }
    } catch (err) {
        if (run !== pingRun) return;
        btn.disabled = false;
        btnIcon.className = 'fa-solid fa-rotate';
        btnText.innerText = 'Ping Ulang';
        setPingBanner('gn-status-danger', 'fa-solid fa-triangle-exclamation', 'Koneksi Gagal', err.message || 'Gagal menghubungi server.');
        window.showToast('Koneksi server gagal', 'error');
    }
}
</script>
@endsection
