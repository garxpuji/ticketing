@extends('layouts.app')

@section('title', 'Peta Lokasi Pelanggan')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css"/>
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css"/>
@endpush

@section('content')
<div class="space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Peta Lokasi Pelanggan</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                Sebaran koordinat GPS pelanggan dan area cakupan dari server billing Gayuhnet.
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg gn-status-close text-xs font-semibold tabular-nums">
                <span>Ditandai: <strong>{{ number_format($markedCount) }}</strong></span>
            </div>
            @if(in_array($user->role, ['admin', 'operator']))
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg gn-status-process text-xs font-semibold tabular-nums">
                <span>Belum ditandai: <strong>{{ number_format($unmarkedCount) }}</strong></span>
            </div>
            @endif
        </div>
    </div>

    @php
        $activeBillingId = request('billing_node_id');
        $activeBilling = $activeBillingId && isset($billingMap[$activeBillingId]) ? $billingMap[$activeBillingId] : null;
    @endphp

    <div class="gn-surface p-4 sm:p-5 space-y-3.5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                @if($user->role !== 'technician')
                <div class="relative inline-block text-left w-full sm:w-auto" id="billingCombobox">
                    <button type="button"
                            id="billingComboboxBtn"
                            onclick="toggleBillingDropdown()"
                            class="billing-combobox-btn w-full sm:w-64"
                            aria-haspopup="listbox"
                            aria-expanded="false"
                            aria-label="Filter berdasarkan server billing"
                            title="Filter berdasarkan Server Billing">
                        <div class="flex items-center gap-2 truncate min-w-0">
                            <i class="fa-solid fa-server text-xs shrink-0" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                            <span id="billingComboboxLabel" class="truncate font-semibold">
                                {{ $activeBilling ? '[' . $activeBilling->tenant_code . '] ' . $activeBilling->name : 'Semua Server Billing' }}
                            </span>
                        </div>
                        <i class="fa-solid fa-chevron-down text-[10px] gn-muted shrink-0 ml-1 transition-transform duration-200" id="billingComboboxChevron" aria-hidden="true"></i>
                    </button>

                    <div id="billingComboboxMenu"
                         class="hidden billing-dropdown-menu"
                         role="listbox">
                        <div class="p-2.5 border-b" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                            <label for="billingSearchInput" class="sr-only">Cari server billing</label>
                            <div class="relative flex items-center">
                                <i class="fa-solid fa-magnifying-glass absolute left-2.5 gn-muted text-xs pointer-events-none" aria-hidden="true"></i>
                                <input type="text"
                                       id="billingSearchInput"
                                       placeholder="Cari server billing atau kode..."
                                       autocomplete="off"
                                       oninput="filterBillingList(this.value)"
                                       onkeydown="handleBillingSearchKeydown(event)"
                                       class="w-full pl-7 pr-8 py-1.5 min-h-[38px] gn-input text-xs font-medium">
                                <button type="button"
                                        id="clearBillingSearchBtn"
                                        onclick="clearBillingSearch()"
                                        aria-label="Bersihkan pencarian billing"
                                        class="hidden absolute right-2 gn-muted text-xs p-1">
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div id="billingOptionsList" class="max-h-60 overflow-y-auto py-1">
                            <button type="button"
                                    class="billing-option-row w-full text-left {{ !$activeBillingId ? 'font-bold gn-option-active' : '' }}"
                                    data-id=""
                                    data-label="Semua Server Billing"
                                    data-search="semua server billing all default"
                                    onclick="selectBillingOption(this.dataset.id, this.dataset.label)">
                                <span class="flex items-center gap-2">
                                    <i class="fa-solid fa-network-wired text-[11px] gn-muted" aria-hidden="true"></i>
                                    <span>Semua Server Billing</span>
                                </span>
                                @if(!$activeBillingId)
                                    <i class="fa-solid fa-check text-xs" aria-hidden="true"></i>
                                @endif
                            </button>

                            @foreach($billingInstances as $b)
                                <button type="button"
                                        class="billing-option-row w-full text-left {{ $activeBillingId == $b->id ? 'font-bold gn-option-active' : '' }}"
                                        data-id="{{ $b->id }}"
                                        data-label="[{{ $b->tenant_code }}] {{ $b->name }}"
                                        data-search="{{ strtolower($b->tenant_code . ' ' . $b->name) }}"
                                        onclick="selectBillingOption(this.dataset.id, this.dataset.label)">
                                    <span class="flex items-center gap-2 truncate min-w-0">
                                        <span class="px-1.5 py-0.5 rounded font-mono text-[10px] font-bold shrink-0 gn-surface-alt">
                                            {{ $b->tenant_code }}
                                        </span>
                                        <span class="truncate">{{ $b->name }}</span>
                                    </span>
                                    @if($activeBillingId == $b->id)
                                        <i class="fa-solid fa-check text-xs shrink-0" aria-hidden="true"></i>
                                    @endif
                                </button>
                            @endforeach
                        </div>

                        <div id="billingNoResults" class="hidden p-4 text-center text-xs gn-muted">
                            Tidak ada server billing yang cocok.
                        </div>
                    </div>
                </div>

                <span class="w-px h-6 hidden sm:inline-block" style="background-color: var(--gn-line);" aria-hidden="true"></span>
                @endif

                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-semibold gn-muted mr-0.5 hidden xl:inline">Status:</span>

                    <a href="{{ route('maps.index', array_merge(request()->except(['status', 'unmarked_status', 'unmarked_search', 'unmarked_page']), ['status' => 'all'])) }}"
                       class="map-status-pill {{ !request('status') || request('status') === 'all' ? 'pill-active-all' : 'pill-inactive' }}">
                        Semua <span class="opacity-85 font-normal tabular-nums">({{ number_format($statusCounts['all']) }})</span>
                    </a>

                    <a href="{{ route('maps.index', array_merge(request()->except(['status', 'unmarked_status', 'unmarked_search', 'unmarked_page']), ['status' => 'active'])) }}"
                       class="map-status-pill {{ request('status') === 'active' ? 'pill-active-active' : 'pill-inactive' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ request('status') === 'active' ? 'bg-white' : 'bg-[#15803d]' }}" aria-hidden="true"></span>
                        Aktif <span class="opacity-85 font-normal tabular-nums">({{ number_format($statusCounts['active']) }})</span>
                    </a>

                    <a href="{{ route('maps.index', array_merge(request()->except(['status', 'unmarked_status', 'unmarked_search', 'unmarked_page']), ['status' => 'isolated'])) }}"
                       class="map-status-pill {{ request('status') === 'isolated' ? 'pill-active-isolated' : 'pill-inactive' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ request('status') === 'isolated' ? 'bg-white' : 'bg-[#b45309]' }}" aria-hidden="true"></span>
                        Isolir <span class="opacity-85 font-normal tabular-nums">({{ number_format($statusCounts['isolated']) }})</span>
                    </a>

                    <a href="{{ route('maps.index', array_merge(request()->except(['status', 'unmarked_status', 'unmarked_search', 'unmarked_page']), ['status' => 'inactive'])) }}"
                       class="map-status-pill {{ request('status') === 'inactive' ? 'pill-active-inactive' : 'pill-inactive' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ request('status') === 'inactive' ? 'bg-white' : 'bg-[#be123c]' }}" aria-hidden="true"></span>
                        Nonaktif <span class="opacity-85 font-normal tabular-nums">({{ number_format($statusCounts['inactive']) }})</span>
                    </a>

                    <a href="{{ route('maps.index', array_merge(request()->except(['status', 'unmarked_status', 'unmarked_search', 'unmarked_page']), ['status' => 'free'])) }}"
                       class="map-status-pill {{ request('status') === 'free' ? 'pill-active-free' : 'pill-inactive' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ request('status') === 'free' ? 'bg-white' : 'bg-[#0369a1]' }}" aria-hidden="true"></span>
                        Free <span class="opacity-85 font-normal tabular-nums">({{ number_format($statusCounts['free']) }})</span>
                    </a>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0 ml-auto lg:ml-0">
                <button type="button" onclick="centerMapOnMarkers()" class="map-action-btn" title="Pusatkan peta ke seluruh titik pelanggan">
                    <i class="fa-solid fa-crosshairs" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                    <span>Pusatkan</span>
                </button>

                <button type="button" onclick="locateUserPosition()" class="map-action-btn" title="Deteksi posisi GPS perangkat saya">
                    <i class="fa-solid fa-location-arrow" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                    <span>Lokasi Saya</span>
                </button>

                <button type="button" onclick="toggleSatelliteLayer()" id="satelliteToggleBtn" class="map-action-btn" title="Ganti tampilan peta satelit / default">
                    <i class="fa-solid fa-layer-group" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                    <span id="layerNameText">Satelit</span>
                </button>

                @if(in_array($user->role, ['admin', 'operator']))
                <form action="{{ route('customers.syncBilling') }}" method="POST" class="inline">
                    @csrf
                    @php
                        $syncTenant = $activeBilling ? $activeBilling->tenant_code : 'all';
                    @endphp
                    <input type="hidden" name="tenant_code" value="{{ $syncTenant }}">
                    <button type="submit" class="map-action-btn btn-sync" title="Sinkronisasi data pelanggan dari server billing">
                        <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                        <span>Sync Tabel</span>
                    </button>
                </form>
                @endif
            </div>
        </div>

        <div class="pt-3 border-t flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="border-color: var(--gn-line);">
            <div class="relative w-full sm:w-80 md:w-96 lg:w-[420px] shrink-0">
                <label for="mapSearchInput" class="sr-only">Cari nama pelanggan di peta</label>
                <div class="relative flex items-center">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 gn-muted text-xs pointer-events-none" aria-hidden="true"></i>
                    <input type="text"
                           id="mapSearchInput"
                           placeholder="Cari nama pelanggan di peta (Enter untuk filter)..."
                           autocomplete="off"
                           class="map-search-input-field">

                    <button type="button"
                            id="clearMapSearchBtn"
                            onclick="clearMapSearch()"
                            aria-label="Bersihkan pencarian peta"
                            class="hidden absolute right-2.5 gn-muted text-xs p-1.5 rounded-md"
                            title="Bersihkan pencarian">
                        <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
                    </button>
                </div>

                <div id="mapSearchResults" class="hidden absolute left-0 right-0 top-full mt-1.5 max-h-80 overflow-y-auto gn-surface shadow-2xl z-50 divide-y" style="border-color: var(--gn-line);">
                </div>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
                <div id="activeFilterBadge" class="hidden items-center gap-2 text-xs">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg font-semibold text-xs" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                        <i class="fa-solid fa-filter text-[10px]" aria-hidden="true"></i>
                        <span id="activeFilterText">Menampilkan hasil filter</span>
                    </span>
                    <button type="button" onclick="clearMapFilter()" class="min-h-[34px] px-2.5 py-1 text-xs gn-btn-secondary">
                        Reset Filter
                    </button>
                </div>

                <div id="mapInfoText" class="text-xs gn-muted flex items-center gap-1.5">
                    <i class="fa-solid fa-map-pin text-[11px]" style="color: var(--gn-orange);" aria-hidden="true"></i>
                    <span>Menampilkan <strong class="font-semibold tabular-nums" style="color: var(--gn-ink);">{{ number_format($markedCount) }}</strong> titik pelanggan di peta</span>
                </div>
            </div>
        </div>
    </div>

    <div class="gn-surface overflow-hidden relative">
        <div id="customerMap"
             data-can-edit="{{ in_array($user->role, ['admin', 'operator']) ? 'true' : 'false' }}"
             data-is-technician="{{ $user->role === 'technician' ? 'true' : 'false' }}"
             class="w-full h-[460px] sm:h-[580px] z-10"></div>
        <div class="absolute bottom-4 left-4 z-20 gn-surface p-3 shadow-md text-[11px] space-y-1.5">
            <div class="font-bold mb-1">Keterangan status</div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-2.5 h-2.5 rounded-full bg-[#15803d]" aria-hidden="true"></span>
                <span>Aktif</span>
            </div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-2.5 h-2.5 rounded-full bg-[#b45309]" aria-hidden="true"></span>
                <span>Isolir</span>
            </div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-2.5 h-2.5 rounded-full bg-[#be123c]" aria-hidden="true"></span>
                <span>Nonaktif</span>
            </div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-2.5 h-2.5 rounded-full bg-[#0369a1]" aria-hidden="true"></span>
                <span>Free / promo</span>
            </div>
        </div>
    </div>

    @if(in_array($user->role, ['admin', 'operator']))
    <div class="gn-surface overflow-hidden">
        <div class="p-4 sm:p-5 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="border-color: var(--gn-line);">
            <div>
                <h2 class="font-bold text-sm sm:text-base flex items-center gap-2 flex-wrap">
                    <span>Pelanggan Belum Ditandai di Peta</span>
                    <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold gn-status-process tabular-nums">
                        {{ number_format($unmarkedCount) }} pelanggan
                    </span>
                </h2>
                <p class="text-xs gn-muted mt-0.5">
                    Klik Tandai untuk menyimpan koordinat GPS pelanggan.
                </p>
            </div>
        </div>

        <div class="p-4 border-b" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
            <form action="{{ route('maps.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                @if(request('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                @endif
                @if(request('billing_node_id'))
                    <input type="hidden" name="billing_node_id" value="{{ request('billing_node_id') }}">
                @endif

                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-semibold gn-muted mr-1">Status:</span>
                    <a href="{{ request()->fullUrlWithQuery(['unmarked_status' => 'all', 'unmarked_page' => 1]) }}"
                       class="map-status-pill {{ !request('unmarked_status') || request('unmarked_status') === 'all' ? 'pill-active-all' : 'pill-inactive' }}">
                        Semua @if(isset($unmarkedStatusCounts['all']))<span class="opacity-85 font-normal tabular-nums">({{ number_format($unmarkedStatusCounts['all']) }})</span>@endif
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['unmarked_status' => 'active', 'unmarked_page' => 1]) }}"
                       class="map-status-pill {{ request('unmarked_status') === 'active' ? 'pill-active-active' : 'pill-inactive' }}">
                        Aktif @if(isset($unmarkedStatusCounts['active']))<span class="opacity-85 font-normal tabular-nums">({{ number_format($unmarkedStatusCounts['active']) }})</span>@endif
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['unmarked_status' => 'isolated', 'unmarked_page' => 1]) }}"
                       class="map-status-pill {{ request('unmarked_status') === 'isolated' ? 'pill-active-isolated' : 'pill-inactive' }}">
                        Isolir @if(isset($unmarkedStatusCounts['isolated']))<span class="opacity-85 font-normal tabular-nums">({{ number_format($unmarkedStatusCounts['isolated']) }})</span>@endif
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['unmarked_status' => 'inactive', 'unmarked_page' => 1]) }}"
                       class="map-status-pill {{ request('unmarked_status') === 'inactive' ? 'pill-active-inactive' : 'pill-inactive' }}">
                        Nonaktif @if(isset($unmarkedStatusCounts['inactive']))<span class="opacity-85 font-normal tabular-nums">({{ number_format($unmarkedStatusCounts['inactive']) }})</span>@endif
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['unmarked_status' => 'free', 'unmarked_page' => 1]) }}"
                       class="map-status-pill {{ request('unmarked_status') === 'free' ? 'pill-active-free' : 'pill-inactive' }}">
                        Free @if(isset($unmarkedStatusCounts['free']))<span class="opacity-85 font-normal tabular-nums">({{ number_format($unmarkedStatusCounts['free']) }})</span>@endif
                    </a>
                </div>

                <div class="flex items-center gap-2">
                    <label for="unmarkedSearchInput" class="sr-only">Cari pelanggan belum ditandai</label>
                    <div class="relative flex-1 sm:w-64">
                        <input type="text" id="unmarkedSearchInput" name="unmarked_search" value="{{ request('unmarked_search') }}" placeholder="Cari nama, no layanan, alamat..."
                               class="w-full pl-8 pr-3 py-1.5 min-h-[42px] sm:min-h-[38px] gn-input text-xs">
                        <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 gn-muted text-xs pointer-events-none" aria-hidden="true"></i>
                    </div>
                    <button type="submit" class="min-h-[42px] sm:min-h-[38px] px-3.5 py-1.5 text-xs gn-btn-primary">
                        Cari
                    </button>
                    @if(request('unmarked_search') || request('unmarked_status'))
                    <a href="{{ route('maps.index', request()->only(['status', 'billing_node_id'])) }}" class="min-h-[42px] sm:min-h-[38px] px-3 py-1.5 text-xs gn-btn-secondary inline-flex items-center">
                        Reset
                    </a>
                    @endif
                </div>
            </form>
        </div>

        <div class="md:hidden divide-y" style="border-color: var(--gn-line);">
            @forelse($unmarkedCustomers as $customer)
                @php
                    $phoneClean = $customer->phone ? preg_replace('/[^0-9]/', '', $customer->phone) : null;
                    if ($phoneClean && str_starts_with($phoneClean, '0')) {
                        $phoneClean = '62' . substr($phoneClean, 1);
                    }
                    $cStatus = strtolower($customer->status ?? 'active');
                @endphp
                <div class="p-4 space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold text-sm">{{ $customer->name }}</div>
                            <div class="font-mono font-bold text-xs mt-0.5" style="color: var(--gn-navy-ink);">{{ $customer->no_services }}</div>
                        </div>
                        @if($cStatus === 'active')
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Aktif</span>
                        @elseif($cStatus === 'isolated')
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-process">Isolir</span>
                        @elseif($cStatus === 'free')
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Free</span>
                        @else
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger">Nonaktif</span>
                        @endif
                    </div>
                    @if($customer->address)
                        <p class="text-xs gn-muted">{{ $customer->address }}</p>
                    @endif
                    <div class="flex items-center justify-between gap-2 pt-1">
                        @if($phoneClean)
                            <a href="https://wa.me/{{ $phoneClean }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 text-xs font-mono font-semibold" style="color: var(--gn-navy-ink);">
                                <i class="fa-brands fa-whatsapp text-sm" aria-hidden="true"></i>
                                <span>+{{ $phoneClean }}</span>
                            </a>
                        @else
                            <span class="text-xs gn-muted">Tanpa nomor WA</span>
                        @endif
                        <button type="button"
                                data-id="{{ $customer->id }}"
                                data-name="{{ $customer->name }}"
                                data-no-services="{{ $customer->no_services }}"
                                data-address="{{ $customer->address ?? '' }}"
                                onclick="openTandaiModalFromEl(this)"
                                class="min-h-[40px] px-3 py-1.5 text-xs gn-btn-primary inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-location-crosshairs text-xs" aria-hidden="true"></i>
                            <span>Tandai</span>
                        </button>
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-xs gn-muted">
                    Semua pelanggan sudah memiliki titik koordinat GPS di peta.
                </div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="gn-surface-alt border-b text-[11px] font-semibold gn-muted" style="border-color: var(--gn-line);">
                    <tr>
                        <th class="px-4 py-3 text-center w-12">No</th>
                        <th class="px-4 py-3">No. Layanan</th>
                        <th class="px-4 py-3">Nama Pelanggan</th>
                        <th class="px-4 py-3">No. Telepon</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3">Area / ODP</th>
                        <th class="px-4 py-3">Alamat</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($unmarkedCustomers as $index => $customer)
                        @php
                            $phoneClean = $customer->phone ? preg_replace('/[^0-9]/', '', $customer->phone) : null;
                            if ($phoneClean && str_starts_with($phoneClean, '0')) {
                                $phoneClean = '62' . substr($phoneClean, 1);
                            }
                            $cStatus = strtolower($customer->status ?? 'active');
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors">
                            <td class="px-4 py-3.5 text-center font-medium gn-muted tabular-nums">
                                {{ $unmarkedCustomers->firstItem() + $index }}.
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="font-mono font-bold text-xs" style="color: var(--gn-navy-ink);">{{ $customer->no_services }}</span>
                            </td>
                            <td class="px-4 py-3.5 font-semibold">
                                {{ $customer->name }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($phoneClean)
                                    <a href="https://wa.me/{{ $phoneClean }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-mono text-xs font-semibold hover:underline" style="color: var(--gn-navy-ink);">
                                        <i class="fa-brands fa-whatsapp text-sm" aria-hidden="true"></i>
                                        <span>+{{ $phoneClean }}</span>
                                    </a>
                                @else
                                    <span class="gn-muted">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                @if($cStatus === 'active')
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Aktif</span>
                                @elseif($cStatus === 'isolated')
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-process">Isolir</span>
                                @elseif($cStatus === 'free')
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Free</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($customer->odp_name)
                                    <span class="inline-flex items-center gap-1 text-[11px] font-mono px-2 py-0.5 rounded-md gn-surface-alt">
                                        <i class="fa-solid fa-sitemap text-[9px]" aria-hidden="true"></i> {{ $customer->odp_name }}
                                    </span>
                                @else
                                    <span class="gn-muted">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 max-w-xs truncate gn-muted text-[11px]" title="{{ $customer->address }}">
                                {{ $customer->address ?? '-' }}
                            </td>
                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                <button type="button"
                                        data-id="{{ $customer->id }}"
                                        data-name="{{ $customer->name }}"
                                        data-no-services="{{ $customer->no_services }}"
                                        data-address="{{ $customer->address ?? '' }}"
                                        onclick="openTandaiModalFromEl(this)"
                                        class="min-h-[34px] px-3 py-1 text-xs gn-btn-secondary inline-flex items-center gap-1.5 mx-auto">
                                    <i class="fa-solid fa-location-crosshairs text-xs" style="color: var(--gn-orange);" aria-hidden="true"></i>
                                    <span>Tandai</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center gn-muted">
                                Semua pelanggan sudah memiliki titik koordinat GPS di peta.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($unmarkedCustomers->hasPages())
        <div class="p-4 border-t" style="border-color: var(--gn-line); background-color: var(--gn-surface-alt);">
            {{ $unmarkedCustomers->links() }}
        </div>
        @endif
    </div>
</div>

<div id="tandaiModal" role="dialog" aria-modal="true" aria-labelledby="tandaiModalTitle" onclick="if(event.target === this) closeTandaiModal()" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60">
    <div class="gn-surface w-full max-w-lg shadow-2xl p-5 space-y-4">
        <div class="flex items-center justify-between border-b pb-3" style="border-color: var(--gn-line);">
            <h2 id="tandaiModalTitle" class="font-bold text-base">Tandai Titik GPS Pelanggan</h2>
            <button type="button" onclick="closeTandaiModal()" aria-label="Tutup modal tandai koordinat" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form id="tandaiForm" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label for="modalCustomerName" class="block text-xs font-semibold mb-1">Nama pelanggan</label>
                <input type="text" id="modalCustomerName" readonly class="w-full px-3 py-2 min-h-[40px] gn-input text-xs font-semibold">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="modalNoServices" class="block text-xs font-semibold mb-1">No. layanan</label>
                    <input type="text" id="modalNoServices" readonly class="w-full px-3 py-2 min-h-[40px] gn-input text-xs font-mono font-bold">
                </div>
                <div>
                    <label for="modalCustomerAddress" class="block text-xs font-semibold mb-1">Alamat</label>
                    <input type="text" id="modalCustomerAddress" readonly class="w-full px-3 py-2 min-h-[40px] gn-input text-xs truncate">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="modalLatitude" class="block text-xs font-semibold mb-1">Latitude (lintang) *</label>
                    <input type="text" name="latitude" id="modalLatitude" required placeholder="-6.123456" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-mono">
                </div>
                <div>
                    <label for="modalLongitude" class="block text-xs font-semibold mb-1">Longitude (bujur) *</label>
                    <input type="text" name="longitude" id="modalLongitude" required placeholder="106.123456" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-mono">
                </div>
            </div>

            <div class="p-3 rounded-lg text-xs" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                Anda bisa menyalin koordinat dari Google Maps (contoh: <code>-6.133934, 106.675079</code>) ke kolom di atas.
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeTandaiModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Simpan Koordinat</button>
            </div>
        </form>
    </div>
</div>

<div id="editCoordinatesModal" role="dialog" aria-modal="true" aria-labelledby="editCoordsTitle" onclick="if(event.target === this) closeEditModal()" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60">
    <div class="gn-surface w-full max-w-lg shadow-2xl p-5 space-y-4">
        <div class="flex items-center justify-between border-b pb-3" style="border-color: var(--gn-line);">
            <h2 id="editCoordsTitle" class="font-bold text-base">Edit Koordinat GPS Pelanggan</h2>
            <button type="button" onclick="closeEditModal()" aria-label="Tutup modal edit koordinat" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form id="editCoordinatesForm" onsubmit="handleEditCoordinatesSubmit(event)" class="space-y-3.5">
            <input type="hidden" id="editCustomerId" value="">

            <div class="gn-surface-alt p-3 space-y-1 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-sm" id="editCustomerName">-</span>
                    <span class="font-mono font-bold" style="color: var(--gn-navy-ink);" id="editCustomerNoServices">-</span>
                </div>
                <div class="gn-muted truncate" id="editCustomerAddressRow">
                    <span id="editCustomerAddress">-</span>
                </div>
            </div>

            <div>
                <label for="editSmartPasteInput" class="block text-xs font-semibold mb-1">Tempel link atau koordinat Google Maps</label>
                <input type="text" id="editSmartPasteInput" oninput="handleSmartPaste(this.value)" placeholder="-6.133934, 106.675079 atau tautan Google Maps..."
                       class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-mono">
                <div id="smartPasteFeedback" class="hidden mt-1.5 px-2.5 py-1 rounded text-xs font-semibold gn-status-close">
                    Koordinat berhasil diekstrak otomatis.
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="editModalLatitude" class="block text-xs font-semibold mb-1">Latitude (lintang) *</label>
                    <input type="text" name="latitude" id="editModalLatitude" required placeholder="-6.123456" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-mono">
                </div>
                <div>
                    <label for="editModalLongitude" class="block text-xs font-semibold mb-1">Longitude (bujur) *</label>
                    <input type="text" name="longitude" id="editModalLongitude" required placeholder="106.123456" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-mono">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <button type="button" onclick="startPickingOnMap()" class="min-h-[44px] sm:min-h-[40px] px-3 py-2 text-xs gn-btn-secondary inline-flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-crosshairs" aria-hidden="true"></i>
                    <span>Pilih di Peta</span>
                </button>
                <button type="button" onclick="useCurrentLocationForEdit()" class="min-h-[44px] sm:min-h-[40px] px-3 py-2 text-xs gn-btn-secondary inline-flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-location-arrow" aria-hidden="true"></i>
                    <span>Lokasi Saya</span>
                </button>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeEditModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" id="saveEditCoordsBtn" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Simpan Koordinat</button>
            </div>
        </form>
    </div>
</div>

<div id="pickingBanner" class="hidden fixed top-16 inset-x-4 sm:inset-x-0 sm:mx-auto sm:w-fit z-50 px-4 py-3 rounded-xl shadow-2xl border flex items-center gap-3" style="background-color: var(--gn-navy); color: #ffffff; border-color: var(--gn-orange);">
    <i class="fa-solid fa-map-pin text-sm shrink-0" style="color: var(--gn-orange);" aria-hidden="true"></i>
    <div class="text-xs">
        <div class="font-bold">Mode pemilihan titik aktif</div>
        <div class="opacity-90">Klik lokasi baru di peta untuk mengisi koordinat pelanggan.</div>
    </div>
    <button type="button" onclick="cancelPickingOnMap()" class="min-h-[36px] px-3 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-white text-xs font-semibold ml-2 shrink-0">
        Batal
    </button>
</div>
@endif

<script type="application/json" id="customersData">
    @json($markedCustomers)
</script>
<script type="application/json" id="billingMapData">
    @json($billingMap)
</script>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>

<script>
let map = null;
let markerClusterGroup = null;
let osmLayer = null;
let satelliteLayer = null;
let currentLayerType = 'osm';
let isPickingCoordinates = false;
let pickingClickListener = null;

const mapEl = document.getElementById('customerMap');
const canEditCoordinates = mapEl?.dataset.canEdit === 'true';
const isTechnician = mapEl?.dataset.isTechnician === 'true';
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

const customerMarkersMap = new Map();
const customersDataMap = new Map();
let customersList = [];
let bMap = {};
let searchDebounceTimer = null;

document.addEventListener('DOMContentLoaded', function() {
    initCustomerMap();
    initMapSearch();
});

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

function buildPopupContent(cust) {
    const lat = parseFloat(cust.latitude);
    const lng = parseFloat(cust.longitude);
    const statusClass = (cust.status || 'active').toLowerCase();

    let phoneClean = cust.phone ? String(cust.phone).replace(/[^0-9]/g, '') : '';
    if (phoneClean && phoneClean.startsWith('0')) {
        phoneClean = '62' + phoneClean.substring(1);
    }

    const safeNoServices = escapeHtml(cust.no_services);
    const safeName = escapeHtml(cust.name);
    const safeAddress = escapeHtml(cust.address || '-');
    const safeStatus = escapeHtml(cust.status || 'Aktif');
    const safeOdp = escapeHtml(cust.odp_name || '');
    const tenantTag = cust.billing_node_id && bMap[cust.billing_node_id]
        ? `[${escapeHtml(bMap[cust.billing_node_id].tenant_code)}]`
        : '';

    const statusBadgeClass = statusClass === 'active'
        ? 'gn-status-close'
        : statusClass === 'isolated'
            ? 'gn-status-process'
            : statusClass === 'free'
                ? 'gn-status-pending'
                : 'gn-status-danger';

    return `
        <div class="p-3.5 space-y-2 text-xs font-sans min-w-[240px]">
            <div class="flex items-center justify-between border-b pb-2" style="border-color: var(--gn-line);">
                <span class="font-mono font-bold text-xs" style="color: var(--gn-navy-ink);">
                    ${safeNoServices} ${tenantTag ? `<span class="gn-muted font-normal text-[10px] ml-1">${tenantTag}</span>` : ''}
                </span>
                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold ${statusBadgeClass}">${safeStatus}</span>
            </div>
            <div>
                <div class="font-bold text-sm">${safeName}</div>
                <div class="text-[11px] gn-muted mt-0.5">${safeAddress}</div>
            </div>
            ${safeOdp ? `
            <div class="inline-flex items-center gap-1 text-[10px] font-mono gn-surface-alt px-2 py-0.5 rounded">
                <i class="fa-solid fa-sitemap" aria-hidden="true"></i> ${safeOdp}
            </div>` : ''}
            <div class="pt-2 border-t flex items-center gap-1.5 flex-wrap" style="border-color: var(--gn-line);">
                ${phoneClean ? `
                <a href="https://wa.me/${encodeURIComponent(phoneClean)}" target="_blank" rel="noopener noreferrer" class="popup-wa-btn flex-1 py-1.5 px-2 rounded-lg text-[11px] font-semibold flex items-center justify-center gap-1.5 text-center">
                    <i class="fa-brands fa-whatsapp text-sm" aria-hidden="true"></i> <span>WA</span>
                </a>` : ''}
                <a href="https://www.google.com/maps/place/${encodeURIComponent(lat)},${encodeURIComponent(lng)}" target="_blank" rel="noopener noreferrer" class="popup-maps-btn py-1.5 px-2.5 rounded-lg text-[11px] font-semibold flex items-center justify-center gap-1.5 border" style="border-color: var(--gn-control-border);">
                    <i class="fa-solid fa-location-arrow" aria-hidden="true"></i> <span>Maps</span>
                </a>
                ${canEditCoordinates ? `
                <button type="button" onclick="openEditModal(${cust.id})" class="popup-edit-btn py-1.5 px-2.5 rounded-lg text-[11px] font-semibold flex items-center justify-center gap-1.5 text-center" title="Edit Titik Koordinat GPS Pelanggan">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> <span>Edit Titik</span>
                </button>` : ''}
            </div>
        </div>
    `;
}

function initCustomerMap() {
    const mapContainer = document.getElementById('customerMap');
    if (!mapContainer || typeof L === 'undefined') return;

    const defaultLat = -6.175392;
    const defaultLng = 106.827153;
    const defaultZoom = 11;

    map = L.map('customerMap', {
        zoomControl: true,
        attributionControl: true
    }).setView([defaultLat, defaultLng], defaultZoom);

    osmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 19,
        attribution: '&copy; Esri, Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community'
    });

    markerClusterGroup = L.markerClusterGroup({
        maxClusterRadius: 50,
        spiderfyOnMaxZoom: true,
        showCoverageOnHover: false,
        zoomToBoundsOnClick: true
    });

    const dataElement = document.getElementById('customersData');
    customersList = dataElement ? JSON.parse(dataElement.textContent || '[]') : [];

    const bMapElement = document.getElementById('billingMapData');
    bMap = bMapElement ? JSON.parse(bMapElement.textContent || '{}') : {};

    const bounds = [];

    customersList.forEach(cust => {
        let lat = parseFloat(cust.latitude);
        let lng = parseFloat(cust.longitude);

        if (isNaN(lat) || isNaN(lng)) return;

        // Legacy billing records occasionally store latitude and longitude inverted.
        if (lat > 6 && lat <= 141 && lng >= -11 && lng <= 6) {
            const temp = lat;
            lat = lng;
            lng = temp;
        }

        if (lat >= -11 && lat <= 6 && lng >= 95 && lng <= 141) {
            bounds.push([lat, lng]);
        }

        const statusClass = (cust.status || 'active').toLowerCase();

        const pinIcon = L.divIcon({
            className: 'custom-div-icon',
            html: `<div class="custom-map-pin ${statusClass}" style="width: 26px; height: 26px;"><i class="fa-solid fa-user text-[10px]"></i></div>`,
            iconSize: [26, 26],
            iconAnchor: [13, 13],
            popupAnchor: [0, -14]
        });

        const marker = L.marker([lat, lng], { icon: pinIcon });
        marker.bindPopup(buildPopupContent(cust));

        customerMarkersMap.set(Number(cust.id), marker);
        customersDataMap.set(Number(cust.id), cust);

        markerClusterGroup.addLayer(marker);
    });

    map.addLayer(markerClusterGroup);

    if (bounds.length > 0) {
        map.fitBounds(bounds, { padding: [40, 40], maxZoom: 15 });
    } else {
        map.setView([defaultLat, defaultLng], defaultZoom);
    }
}

function toggleBillingDropdown() {
    const menu = document.getElementById('billingComboboxMenu');
    const btn = document.getElementById('billingComboboxBtn');
    const chevron = document.getElementById('billingComboboxChevron');
    const input = document.getElementById('billingSearchInput');
    if (!menu) return;

    const isHidden = menu.classList.contains('hidden');
    if (isHidden) {
        menu.classList.remove('hidden');
        if (btn) btn.setAttribute('aria-expanded', 'true');
        if (chevron) chevron.style.transform = 'rotate(180deg)';
        if (input) {
            input.value = '';
            filterBillingList('');
            setTimeout(() => input.focus(), 50);
        }
    } else {
        closeBillingDropdown();
    }
}

function closeBillingDropdown() {
    const menu = document.getElementById('billingComboboxMenu');
    const btn = document.getElementById('billingComboboxBtn');
    const chevron = document.getElementById('billingComboboxChevron');
    if (menu) menu.classList.add('hidden');
    if (btn) btn.setAttribute('aria-expanded', 'false');
    if (chevron) chevron.style.transform = 'rotate(0deg)';
}

function filterBillingList(query) {
    const q = (query || '').toLowerCase().trim();
    const rows = document.querySelectorAll('#billingOptionsList .billing-option-row');
    const noResults = document.getElementById('billingNoResults');
    const clearBtn = document.getElementById('clearBillingSearchBtn');

    if (clearBtn) {
        if (q.length > 0) {
            clearBtn.classList.remove('hidden');
        } else {
            clearBtn.classList.add('hidden');
        }
    }

    let matchCount = 0;
    rows.forEach(row => {
        const searchText = row.getAttribute('data-search') || '';
        if (!q || searchText.includes(q)) {
            row.style.display = 'flex';
            matchCount++;
        } else {
            row.style.display = 'none';
        }
    });

    if (noResults) {
        if (matchCount === 0) {
            noResults.classList.remove('hidden');
        } else {
            noResults.classList.add('hidden');
        }
    }
}

function clearBillingSearch() {
    const input = document.getElementById('billingSearchInput');
    if (input) {
        input.value = '';
        input.focus();
        filterBillingList('');
    }
}

function handleBillingSearchKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        closeBillingDropdown();
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const firstVisible = Array.from(document.querySelectorAll('#billingOptionsList .billing-option-row')).find(row => row.style.display !== 'none');
        if (firstVisible) {
            firstVisible.click();
        }
    }
}

function selectBillingOption(id, label) {
    closeBillingDropdown();
    const currentUrl = new URL(window.location.href);
    if (id) {
        currentUrl.searchParams.set('billing_node_id', id);
    } else {
        currentUrl.searchParams.delete('billing_node_id');
    }
    currentUrl.searchParams.delete('unmarked_page');
    window.location.href = currentUrl.toString();
}

document.addEventListener('click', function(e) {
    const combobox = document.getElementById('billingCombobox');
    if (combobox && !combobox.contains(e.target)) {
        closeBillingDropdown();
    }
});

function initMapSearch() {
    const searchInput = document.getElementById('mapSearchInput');
    const resultsContainer = document.getElementById('mapSearchResults');
    const clearBtn = document.getElementById('clearMapSearchBtn');

    if (!searchInput) return;

    searchInput.addEventListener('input', function(e) {
        clearTimeout(searchDebounceTimer);
        const query = e.target.value.trim();

        if (query.length > 0) {
            if (clearBtn) clearBtn.classList.remove('hidden');
        } else {
            if (clearBtn) clearBtn.classList.add('hidden');
            if (resultsContainer) resultsContainer.classList.add('hidden');
            return;
        }

        searchDebounceTimer = setTimeout(() => {
            performMarkedCustomerSearch(query);
        }, 150);
    });

    searchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const query = searchInput.value.trim();
            if (query) {
                filterMarkersOnMap(query);
            }
        } else if (e.key === 'Escape') {
            if (resultsContainer) resultsContainer.classList.add('hidden');
        }
    });

    document.addEventListener('click', function(e) {
        if (resultsContainer && !resultsContainer.contains(e.target) && e.target !== searchInput) {
            resultsContainer.classList.add('hidden');
        }
    });
}

function highlightMatchText(text, query) {
    if (!text || !query) return escapeHtml(text || '');
    const escapedText = escapeHtml(text);
    const escapedQuery = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const regex = new RegExp(`(${escapedQuery})`, 'gi');
    return escapedText.replace(regex, '<mark class="rounded px-0.5 font-bold" style="background-color: var(--gn-orange-tint); color: var(--gn-orange-ink);">$1</mark>');
}

function performMarkedCustomerSearch(query) {
    const resultsContainer = document.getElementById('mapSearchResults');
    if (!resultsContainer) return;

    const q = query.toLowerCase();
    const matches = [];

    for (const cust of customersList) {
        const name = (cust.name || '').toLowerCase();
        const noServices = (cust.no_services || '').toLowerCase();
        const address = (cust.address || '').toLowerCase();
        const odp = (cust.odp_name || '').toLowerCase();

        if (name.includes(q) || noServices.includes(q) || address.includes(q) || odp.includes(q)) {
            matches.push(cust);
            if (matches.length >= 12) break;
        }
    }

    if (matches.length === 0) {
        resultsContainer.innerHTML = `
            <div class="p-4 text-center gn-muted text-xs">
                <div class="font-semibold">Tidak ada pelanggan ditandai yang cocok</div>
                <div class="text-[11px] mt-0.5">Cari dengan nama, nomor layanan, alamat, atau ODP.</div>
            </div>
        `;
        resultsContainer.classList.remove('hidden');
        return;
    }

    let html = `
        <div class="px-3 py-2 gn-surface-alt text-[11px] font-semibold gn-muted flex items-center justify-between border-b" style="border-color: var(--gn-line);">
            <span>Ditemukan ${matches.length} pelanggan</span>
            <span style="color: var(--gn-navy-ink);">Klik untuk pusatkan</span>
        </div>
    `;

    matches.forEach(cust => {
        const statusClass = (cust.status || 'active').toLowerCase();
        const tenantTag = cust.billing_node_id && bMap[cust.billing_node_id]
            ? `[${escapeHtml(bMap[cust.billing_node_id].tenant_code)}]`
            : '';

        const highlightedName = highlightMatchText(cust.name, query);
        const highlightedNoServices = highlightMatchText(cust.no_services, query);
        const statusBadgeClass = statusClass === 'active'
            ? 'gn-status-close'
            : statusClass === 'isolated'
                ? 'gn-status-process'
                : statusClass === 'free'
                    ? 'gn-status-pending'
                    : 'gn-status-danger';

        html += `
            <button type="button" onclick="selectCustomerFromSearch(${cust.id})" class="w-full text-left p-2.5 hover:bg-black/[0.03] dark:hover:bg-white/[0.04] transition-colors flex items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="font-bold text-xs">${highlightedName}</span>
                        <span class="font-mono text-[10px] font-bold" style="color: var(--gn-navy-ink);">${highlightedNoServices}</span>
                        ${tenantTag ? `<span class="text-[10px] gn-muted font-mono">${tenantTag}</span>` : ''}
                    </div>
                    <div class="text-[11px] gn-muted truncate mt-0.5">
                        ${escapeHtml(cust.address || '-')}
                    </div>
                </div>
                <div class="flex flex-col items-end gap-1 shrink-0">
                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold ${statusBadgeClass}">${escapeHtml(cust.status || 'Aktif')}</span>
                    ${cust.odp_name ? `<span class="text-[10px] font-mono gn-surface-alt px-1.5 rounded">${escapeHtml(cust.odp_name)}</span>` : ''}
                </div>
            </button>
        `;
    });

    resultsContainer.innerHTML = html;
    resultsContainer.classList.remove('hidden');
}

function selectCustomerFromSearch(customerId) {
    const cust = customersDataMap.get(Number(customerId));
    const marker = customerMarkersMap.get(Number(customerId));
    const resultsContainer = document.getElementById('mapSearchResults');
    if (resultsContainer) resultsContainer.classList.add('hidden');

    if (!cust || !marker || !map || !markerClusterGroup) return;

    const lat = parseFloat(cust.latitude);
    const lng = parseFloat(cust.longitude);
    if (isNaN(lat) || isNaN(lng)) return;

    map.flyTo([lat, lng], 18, { animate: true, duration: 1.0 });

    markerClusterGroup.zoomToShowLayer(marker, function() {
        marker.openPopup();

        const iconEl = marker.getElement();
        if (iconEl) {
            const pinDiv = iconEl.querySelector('.custom-map-pin');
            if (pinDiv) {
                pinDiv.classList.add('marker-highlight-pulse');
                setTimeout(() => pinDiv.classList.remove('marker-highlight-pulse'), 2200);
            }
        }
    });

    const searchInput = document.getElementById('mapSearchInput');
    if (searchInput) {
        searchInput.value = cust.name;
    }
}

function filterMarkersOnMap(query) {
    if (!query) {
        clearMapFilter();
        return;
    }

    const q = query.toLowerCase();
    markerClusterGroup.clearLayers();
    const bounds = [];
    let matchCount = 0;

    customersList.forEach(cust => {
        const name = (cust.name || '').toLowerCase();
        const noServices = (cust.no_services || '').toLowerCase();
        const address = (cust.address || '').toLowerCase();
        const odp = (cust.odp_name || '').toLowerCase();

        if (name.includes(q) || noServices.includes(q) || address.includes(q) || odp.includes(q)) {
            const marker = customerMarkersMap.get(Number(cust.id));
            if (marker) {
                markerClusterGroup.addLayer(marker);
                let lat = parseFloat(cust.latitude);
                let lng = parseFloat(cust.longitude);
                if (lat > 6 && lat <= 141 && lng >= -11 && lng <= 6) {
                    const temp = lat;
                    lat = lng;
                    lng = temp;
                }
                if (!isNaN(lat) && !isNaN(lng) && lat >= -11 && lat <= 6 && lng >= 95 && lng <= 141) {
                    bounds.push([lat, lng]);
                }
                matchCount++;
            }
        }
    });

    const badge = document.getElementById('activeFilterBadge');
    const badgeText = document.getElementById('activeFilterText');
    const infoText = document.getElementById('mapInfoText');
    if (badge && badgeText) {
        badgeText.textContent = `Menampilkan ${matchCount} pelanggan ("${query}")`;
        badge.classList.remove('hidden');
        badge.classList.add('inline-flex');
    }
    if (infoText) {
        infoText.classList.add('hidden');
    }

    const resultsContainer = document.getElementById('mapSearchResults');
    if (resultsContainer) resultsContainer.classList.add('hidden');

    if (bounds.length > 0) {
        map.fitBounds(bounds, { padding: [50, 50], maxZoom: 17 });
    } else {
        showMapToast('Tidak ada pelanggan yang cocok dengan kata kunci: ' + query, 'error');
    }
}

function clearMapSearch() {
    clearMapFilter();
}

function clearMapFilter() {
    markerClusterGroup.clearLayers();
    const bounds = [];

    customersList.forEach(cust => {
        const marker = customerMarkersMap.get(Number(cust.id));
        if (marker) {
            markerClusterGroup.addLayer(marker);
            let lat = parseFloat(cust.latitude);
            let lng = parseFloat(cust.longitude);
            if (lat > 6 && lat <= 141 && lng >= -11 && lng <= 6) {
                const temp = lat;
                lat = lng;
                lng = temp;
            }
            if (!isNaN(lat) && !isNaN(lng) && lat >= -11 && lat <= 6 && lng >= 95 && lng <= 141) {
                bounds.push([lat, lng]);
            }
        }
    });

    const badge = document.getElementById('activeFilterBadge');
    const infoText = document.getElementById('mapInfoText');
    if (badge) {
        badge.classList.add('hidden');
        badge.classList.remove('inline-flex');
    }
    if (infoText) {
        infoText.classList.remove('hidden');
    }

    const searchInput = document.getElementById('mapSearchInput');
    if (searchInput) searchInput.value = '';

    const clearBtn = document.getElementById('clearMapSearchBtn');
    if (clearBtn) clearBtn.classList.add('hidden');

    const resultsContainer = document.getElementById('mapSearchResults');
    if (resultsContainer) resultsContainer.classList.add('hidden');

    if (bounds.length > 0) {
        map.fitBounds(bounds, { padding: [40, 40], maxZoom: 15 });
    }
}

function parseCoordinatesInput(input) {
    if (!input || typeof input !== 'string') return null;
    const trimmed = input.trim();

    const atMatch = trimmed.match(/@(-?\d+\.\d+),\s*(-?\d+\.\d+)/);
    if (atMatch) {
        return { lat: parseFloat(atMatch[1]), lng: parseFloat(atMatch[2]) };
    }

    const qMatch = trimmed.match(/[?&](?:q|query|ll)=(-?\d+\.\d+),\s*(-?\d+\.\d+)/);
    if (qMatch) {
        return { lat: parseFloat(qMatch[1]), lng: parseFloat(qMatch[2]) };
    }

    const pairMatch = trimmed.match(/(-?\d+\.\d+)[\s,]+(-?\d+\.\d+)/);
    if (pairMatch) {
        const lat = parseFloat(pairMatch[1]);
        const lng = parseFloat(pairMatch[2]);
        if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
            return { lat, lng };
        }
    }

    return null;
}

function handleSmartPaste(value) {
    const feedback = document.getElementById('smartPasteFeedback');
    const coords = parseCoordinatesInput(value);

    if (coords) {
        document.getElementById('editModalLatitude').value = coords.lat.toFixed(6);
        document.getElementById('editModalLongitude').value = coords.lng.toFixed(6);
        if (feedback) feedback.classList.remove('hidden');
    } else {
        if (feedback) feedback.classList.add('hidden');
    }
}

function openEditModal(customerId) {
    const cust = customersDataMap.get(Number(customerId));
    const modal = document.getElementById('editCoordinatesModal');
    if (!cust || !modal) return;

    if (map) map.closePopup();

    document.getElementById('editCustomerId').value = cust.id;
    document.getElementById('editCustomerName').textContent = cust.name;
    document.getElementById('editCustomerNoServices').textContent = cust.no_services;
    document.getElementById('editCustomerAddress').textContent = cust.address || '-';
    document.getElementById('editModalLatitude').value = cust.latitude || '';
    document.getElementById('editModalLongitude').value = cust.longitude || '';

    const smartPasteInput = document.getElementById('editSmartPasteInput');
    if (smartPasteInput) smartPasteInput.value = '';
    const feedback = document.getElementById('smartPasteFeedback');
    if (feedback) feedback.classList.add('hidden');

    modal.classList.remove('hidden');
}

function closeEditModal() {
    const modal = document.getElementById('editCoordinatesModal');
    if (modal) modal.classList.add('hidden');

    stopPickingMode();

    const idInput = document.getElementById('editCustomerId');
    if (idInput) idInput.value = '';
    const smartPasteInput = document.getElementById('editSmartPasteInput');
    if (smartPasteInput) smartPasteInput.value = '';
    const feedback = document.getElementById('smartPasteFeedback');
    if (feedback) feedback.classList.add('hidden');
}

function stopPickingMode() {
    const banner = document.getElementById('pickingBanner');
    const mapContainer = document.getElementById('customerMap');

    if (banner) banner.classList.add('hidden');
    if (mapContainer) mapContainer.classList.remove('cursor-crosshair-map');

    if (map && pickingClickListener) {
        map.off('click', pickingClickListener);
        pickingClickListener = null;
    }

    isPickingCoordinates = false;
}

function startPickingOnMap() {
    const modal = document.getElementById('editCoordinatesModal');
    const banner = document.getElementById('pickingBanner');
    const mapContainer = document.getElementById('customerMap');

    if (modal) modal.classList.add('hidden');
    if (banner) banner.classList.remove('hidden');
    if (mapContainer) mapContainer.classList.add('cursor-crosshair-map');

    isPickingCoordinates = true;

    if (map) {
        pickingClickListener = function(e) {
            const clickedLat = e.latlng.lat.toFixed(6);
            const clickedLng = e.latlng.lng.toFixed(6);

            document.getElementById('editModalLatitude').value = clickedLat;
            document.getElementById('editModalLongitude').value = clickedLng;

            stopPickingMode();

            if (modal) modal.classList.remove('hidden');
            showMapToast('Koordinat ' + clickedLat + ', ' + clickedLng + ' dipilih dari peta.', 'success');
        };

        map.once('click', pickingClickListener);
    }
}

function cancelPickingOnMap() {
    stopPickingMode();
    const modal = document.getElementById('editCoordinatesModal');
    if (modal && document.getElementById('editCustomerId').value) {
        modal.classList.remove('hidden');
    }
}

function useCurrentLocationForEdit() {
    if (!navigator.geolocation) {
        showMapToast('Browser tidak mendukung geolokasi.', 'error');
        return;
    }

    navigator.geolocation.getCurrentPosition(
        pos => {
            const lat = pos.coords.latitude.toFixed(6);
            const lng = pos.coords.longitude.toFixed(6);
            document.getElementById('editModalLatitude').value = lat;
            document.getElementById('editModalLongitude').value = lng;
            showMapToast('Koordinat posisi saat ini diterapkan.', 'success');
        },
        err => {
            showMapToast('Gagal mendeteksi lokasi: ' + err.message, 'error');
        }
    );
}

function handleEditCoordinatesSubmit(event) {
    event.preventDefault();

    const customerId = document.getElementById('editCustomerId').value;
    const latStr = document.getElementById('editModalLatitude').value.trim();
    const lngStr = document.getElementById('editModalLongitude').value.trim();

    const lat = parseFloat(latStr);
    const lng = parseFloat(lngStr);

    if (isNaN(lat) || lat < -90 || lat > 90) {
        showMapToast('Latitude tidak valid. Masukkan angka antara -90 dan 90.', 'error');
        return;
    }

    if (isNaN(lng) || lng < -180 || lng > 180) {
        showMapToast('Longitude tidak valid. Masukkan angka antara -180 dan 180.', 'error');
        return;
    }

    const saveBtn = document.getElementById('saveEditCoordsBtn');
    const originalBtnHtml = saveBtn ? saveBtn.innerHTML : '';
    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> <span>Menyimpan...</span>';
    }

    fetch(`/customers/${customerId}/coordinates`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
            latitude: lat,
            longitude: lng
        })
    })
    .then(async response => {
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(data.message || 'Gagal menyimpan koordinat pelanggan.');
        }
        return data;
    })
    .then(data => {
        const cust = customersDataMap.get(Number(customerId));
        if (cust) {
            cust.latitude = String(lat);
            cust.longitude = String(lng);
        }

        const marker = customerMarkersMap.get(Number(customerId));
        if (marker && markerClusterGroup) {
            markerClusterGroup.removeLayer(marker);
            marker.setLatLng([lat, lng]);
            marker.setPopupContent(buildPopupContent(cust));
            markerClusterGroup.addLayer(marker);

            closeEditModal();

            map.flyTo([lat, lng], 18, { animate: true, duration: 1.0 });

            markerClusterGroup.zoomToShowLayer(marker, function() {
                marker.openPopup();
                const iconEl = marker.getElement();
                if (iconEl) {
                    const pinDiv = iconEl.querySelector('.custom-map-pin');
                    if (pinDiv) {
                        pinDiv.classList.add('marker-highlight-pulse');
                        setTimeout(() => pinDiv.classList.remove('marker-highlight-pulse'), 2200);
                    }
                }
            });
        } else {
            closeEditModal();
        }

        showMapToast(`Titik GPS untuk ${cust ? cust.name : 'pelanggan'} diperbarui.`, 'success');
    })
    .catch(error => {
        showMapToast(error.message, 'error');
    })
    .finally(() => {
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = originalBtnHtml;
        }
    });
}

function showMapToast(message, type = 'success') {
    if (typeof window.showToast === 'function') {
        window.showToast(message, type);
    }
}

function centerMapOnMarkers() {
    if (!map) return;
    const validBounds = [];
    customersDataMap.forEach(cust => {
        let lat = parseFloat(cust.latitude);
        let lng = parseFloat(cust.longitude);
        if (lat > 6 && lat <= 141 && lng >= -11 && lng <= 6) {
            const temp = lat;
            lat = lng;
            lng = temp;
        }
        if (!isNaN(lat) && !isNaN(lng) && lat >= -11 && lat <= 6 && lng >= 95 && lng <= 141) {
            validBounds.push([lat, lng]);
        }
    });

    if (validBounds.length > 0) {
        map.fitBounds(validBounds, { padding: [40, 40], maxZoom: 15 });
    } else if (markerClusterGroup && markerClusterGroup.getBounds().isValid()) {
        map.fitBounds(markerClusterGroup.getBounds(), { padding: [40, 40], maxZoom: 15 });
    } else {
        map.setView([-6.175392, 106.827153], 12);
    }
}

function locateUserPosition() {
    if (!navigator.geolocation) {
        showMapToast('Browser tidak mendukung geolokasi.', 'error');
        return;
    }

    navigator.geolocation.getCurrentPosition(
        position => {
            const userLat = position.coords.latitude;
            const userLng = position.coords.longitude;

            if (map) {
                map.setView([userLat, userLng], 16);

                const userPin = L.divIcon({
                    className: 'custom-user-icon',
                    html: `<div style="width: 18px; height: 18px; background-color: #1E2B7A; border: 3px solid white; border-radius: 50%; box-shadow: 0 0 10px rgba(30, 43, 122, 0.7);"></div>`,
                    iconSize: [18, 18],
                    iconAnchor: [9, 9]
                });

                L.marker([userLat, userLng], { icon: userPin })
                    .addTo(map)
                    .bindPopup('<div class="p-2 text-xs font-bold">Posisi Anda Saat Ini</div>')
                    .openPopup();
            }
        },
        err => {
            showMapToast('Tidak dapat mendeteksi lokasi: ' + err.message, 'error');
        }
    );
}

function toggleSatelliteLayer() {
    if (!map) return;
    const btn = document.getElementById('satelliteToggleBtn');
    const btnText = document.getElementById('layerNameText');

    if (currentLayerType === 'osm') {
        map.removeLayer(osmLayer);
        satelliteLayer.addTo(map);
        currentLayerType = 'satellite';
        if (btnText) btnText.textContent = 'Peta Jalan';
        if (btn) btn.classList.add('btn-active');
    } else {
        map.removeLayer(satelliteLayer);
        osmLayer.addTo(map);
        currentLayerType = 'osm';
        if (btnText) btnText.textContent = 'Satelit';
        if (btn) btn.classList.remove('btn-active');
    }
}

function openTandaiModalFromEl(btn) {
    if (!btn) return;
    openTandaiModal(
        btn.getAttribute('data-id'),
        btn.getAttribute('data-name'),
        btn.getAttribute('data-no-services'),
        btn.getAttribute('data-address')
    );
}

function openTandaiModal(id, name, noServices, address) {
    const modal = document.getElementById('tandaiModal');
    const form = document.getElementById('tandaiForm');

    if (modal && form) {
        form.action = '/customers/' + id + '/coordinates';
        document.getElementById('modalCustomerName').value = name;
        document.getElementById('modalNoServices').value = noServices;
        document.getElementById('modalCustomerAddress').value = address;
        document.getElementById('modalLatitude').value = '';
        document.getElementById('modalLongitude').value = '';
        modal.classList.remove('hidden');
    }
}

function closeTandaiModal() {
    const modal = document.getElementById('tandaiModal');
    if (modal) modal.classList.add('hidden');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeBillingDropdown();
        closeTandaiModal();
        closeEditModal();
        const resultsContainer = document.getElementById('mapSearchResults');
        if (resultsContainer) resultsContainer.classList.add('hidden');
    }
});

if (window.location.hash) {
    history.replaceState(null, '', window.location.pathname + window.location.search);
}

try {
    sessionStorage.removeItem('maps_scroll_pos');
} catch (e) {}

// Prevent browser scroll restoration from jumping past the map canvas after filter reloads.
if ('scrollRestoration' in history) {
    history.scrollRestoration = 'manual';
}
window.scrollTo(0, 0);
document.addEventListener('DOMContentLoaded', function() {
    window.scrollTo(0, 0);
});
</script>
@endpush
