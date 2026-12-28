@extends('layouts.app')

@section('title', 'Peta ODP & Infrastruktur Jaringan')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css"/>
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css"/>
<style>
    .custom-odp-pin {
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        color: #ffffff;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.35);
        border: 2px solid #ffffff;
        font-size: 11px;
        transition: transform 0.15s ease;
    }
    .custom-odp-pin:hover {
        transform: scale(1.12);
    }
    .custom-odp-pin.active { background-color: #15803d; }
    .custom-odp-pin.full { background-color: #b45309; }
    .custom-odp-pin.maintenance { background-color: #0369a1; }
    .custom-odp-pin.damaged { background-color: #be123c; }

    .map-picking-mode {
        cursor: crosshair !important;
    }

    .modal-backdrop {
        background-color: rgba(11, 16, 32, 0.68);
    }
</style>
@endpush

@section('content')
<div class="space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Peta ODP & Port Splitter</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                Sebaran titik ODP fiber optik, kapasitas port splitter, dan dokumentasi foto lapangan.
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-semibold tabular-nums" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                <span>Total ODP: <strong>{{ number_format($totalOdps) }}</strong></span>
            </div>
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg gn-status-pending text-xs font-semibold tabular-nums">
                <span>Port: <strong>{{ number_format($totalUsedPorts) }}/{{ number_format($totalCapacity) }}</strong> ({{ $overallPortOccupancy }}%)</span>
            </div>
        </div>
    </div>

    <div class="gn-surface p-4 space-y-3 sm:space-y-0 sm:flex sm:items-center sm:justify-between sm:gap-4">
        <div class="flex flex-wrap items-center gap-2">
            @if($user->role !== 'technician')
            <form method="GET" action="{{ route('odp.index') }}" class="inline-flex items-center">
                @if(request('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                @endif
                <label for="odpBillingSelect" class="sr-only">Filter server billing</label>
                <select id="odpBillingSelect" name="billing_node_id" onchange="this.form.submit()" class="px-3 py-1.5 min-h-[40px] gn-input text-xs font-semibold">
                    <option value="">Semua Server Billing</option>
                    @foreach($billingInstances as $b)
                        <option value="{{ $b->id }}" {{ request('billing_node_id') == $b->id ? 'selected' : '' }}>
                            [{{ $b->tenant_code }}] {{ $b->name }}
                        </option>
                    @endforeach
                </select>
            </form>
            @endif

            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('odp.index', array_merge(request()->except(['status', 'page']), ['status' => 'all'])) }}"
                   class="map-status-pill {{ !request('status') || request('status') === 'all' ? 'pill-active-all' : 'pill-inactive' }}">
                    Semua <span class="opacity-85 tabular-nums">({{ number_format($statusCounts['all']) }})</span>
                </a>
                <a href="{{ route('odp.index', array_merge(request()->except(['status', 'page']), ['status' => 'active'])) }}"
                   class="map-status-pill {{ request('status') === 'active' ? 'pill-active-active' : 'pill-inactive' }}">
                    Tersedia <span class="opacity-85 tabular-nums">({{ number_format($statusCounts['active']) }})</span>
                </a>
                <a href="{{ route('odp.index', array_merge(request()->except(['status', 'page']), ['status' => 'full'])) }}"
                   class="map-status-pill {{ request('status') === 'full' ? 'pill-active-isolated' : 'pill-inactive' }}">
                    Penuh <span class="opacity-85 tabular-nums">({{ number_format($statusCounts['full']) }})</span>
                </a>
                <a href="{{ route('odp.index', array_merge(request()->except(['status', 'page']), ['status' => 'maintenance'])) }}"
                   class="map-status-pill {{ request('status') === 'maintenance' ? 'pill-active-free' : 'pill-inactive' }}">
                    Maintenance <span class="opacity-85 tabular-nums">({{ number_format($statusCounts['maintenance']) }})</span>
                </a>
                <a href="{{ route('odp.index', array_merge(request()->except(['status', 'page']), ['status' => 'damaged'])) }}"
                   class="map-status-pill {{ request('status') === 'damaged' ? 'pill-active-inactive' : 'pill-inactive' }}">
                    Gangguan <span class="opacity-85 tabular-nums">({{ number_format($statusCounts['damaged']) }})</span>
                </a>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="centerOdpMapOnMarkers()" class="map-action-btn">
                <i class="fa-solid fa-crosshairs" aria-hidden="true"></i>
                <span>Pusatkan</span>
            </button>
            <button type="button" onclick="locateUserPositionOdp()" class="map-action-btn">
                <i class="fa-solid fa-location-arrow" aria-hidden="true"></i>
                <span>Lokasi Saya</span>
            </button>
            <button type="button" onclick="toggleOdpSatelliteLayer()" id="satelliteToggleBtnOdp" class="map-action-btn">
                <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                <span id="layerNameTextOdp">Satelit</span>
            </button>

            @if(in_array($user->role, ['admin', 'operator']))
            <button type="button" onclick="triggerOdpSync()" id="btnSyncBillingOdp" class="map-action-btn">
                <i class="fa-solid fa-arrows-rotate" id="iconSyncBillingOdp" aria-hidden="true"></i>
                <span id="textSyncBillingOdp">Sinkronkan billing</span>
            </button>
            <button type="button" onclick="openAddOdpModal()" class="map-action-btn btn-sync">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                <span>Tambah ODP</span>
            </button>
            @endif
        </div>
    </div>

    <div id="pickingNotification" class="hidden p-3.5 rounded-xl border flex items-center justify-between gap-3" style="background-color: var(--gn-navy); color: #ffffff; border-color: var(--gn-orange);">
        <div class="flex items-center gap-2.5 text-xs font-semibold">
            <i class="fa-solid fa-crosshairs text-sm" style="color: var(--gn-orange);" aria-hidden="true"></i>
            <span>Mode pilih titik aktif: klik pada peta di lokasi fisik ODP untuk mengisi koordinat otomatis.</span>
        </div>
        <button type="button" onclick="cancelMapPicking()" class="min-h-[36px] px-3 py-1 bg-white/15 hover:bg-white/25 text-white rounded-lg text-xs font-semibold shrink-0">
            Batal
        </button>
    </div>

    <div class="gn-surface overflow-hidden relative">
        <div id="odpMap"
             data-is-technician="{{ $user->role === 'technician' ? 'true' : 'false' }}"
             data-sync-url="{{ route('odp.sync') }}"
             data-billing-node-id="{{ request('billing_node_id') ?? '' }}"
             class="w-full h-[460px] sm:h-[600px] z-10"></div>

        <div class="absolute bottom-4 left-4 z-20 gn-surface p-3 shadow-md text-[11px] space-y-1.5">
            <div class="font-bold mb-1">Status ODP</div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-3 h-3 rounded bg-[#15803d]" aria-hidden="true"></span>
                <span>Tersedia (port kosong)</span>
            </div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-3 h-3 rounded bg-[#b45309]" aria-hidden="true"></span>
                <span>Penuh</span>
            </div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-3 h-3 rounded bg-[#0369a1]" aria-hidden="true"></span>
                <span>Maintenance</span>
            </div>
            <div class="flex items-center gap-2 gn-muted">
                <span class="w-3 h-3 rounded bg-[#be123c]" aria-hidden="true"></span>
                <span>Gangguan / rusak</span>
            </div>
        </div>
    </div>

    <div class="gn-surface overflow-hidden">
        <div class="p-4 sm:p-5 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="border-color: var(--gn-line);">
            <div>
                <h2 class="font-bold text-sm sm:text-base flex items-center gap-2 flex-wrap">
                    <span>Daftar Master Data ODP</span>
                    <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold tabular-nums" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                        {{ $odpList->total() }} ODP
                    </span>
                </h2>
                <p class="text-xs gn-muted mt-0.5">Kelola titik ODP, kapasitas port splitter, dan foto fisik lapangan.</p>
            </div>

            <form action="{{ route('odp.index') }}" method="GET" class="flex flex-wrap items-center gap-2">
                @if(request('status'))
                    <input type="hidden" name="status" value="{{ request('status') }}">
                @endif
                @if(request('billing_node_id'))
                    <input type="hidden" name="billing_node_id" value="{{ request('billing_node_id') }}">
                @endif

                <div class="relative">
                    <label for="odpSortSelect" class="sr-only">Urutkan data ODP</label>
                    <select id="odpSortSelect" name="sort" data-no-searchable onchange="this.form.submit()" class="pl-8 pr-3 py-1.5 min-h-[42px] sm:min-h-[38px] gn-input text-xs font-semibold">
                        <option value="name_asc" {{ ($sortBy === 'name' && $sortDir === 'asc') ? 'selected' : '' }}>
                            Nama ODP: A-Z
                        </option>
                        <option value="name_desc" {{ ($sortBy === 'name' && $sortDir === 'desc') ? 'selected' : '' }}>
                            Nama ODP: Z-A
                        </option>
                        <option value="code_odp_asc" {{ ($sortBy === 'code_odp' && $sortDir === 'asc') ? 'selected' : '' }}>
                            Kode ODP: A-Z
                        </option>
                        <option value="code_odp_desc" {{ ($sortBy === 'code_odp' && $sortDir === 'desc') ? 'selected' : '' }}>
                            Kode ODP: Z-A
                        </option>
                        <option value="updated_at_desc" {{ ($sortBy === 'updated_at') ? 'selected' : '' }}>
                            Terbaru Diperbarui
                        </option>
                    </select>
                    <i class="fa-solid fa-arrow-down-short-wide absolute left-2.5 top-1/2 -translate-y-1/2 gn-muted text-xs pointer-events-none" aria-hidden="true"></i>
                </div>

                <div class="relative w-full sm:w-60">
                    <label for="odpSearchInput" class="sr-only">Cari kode ODP, alamat, atau nama</label>
                    <input type="text" id="odpSearchInput" name="search" value="{{ request('search') }}" placeholder="Cari kode ODP, alamat, nama..."
                           class="w-full pl-8 pr-3 py-1.5 min-h-[42px] sm:min-h-[38px] gn-input text-xs">
                    <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 gn-muted text-xs pointer-events-none" aria-hidden="true"></i>
                </div>
                <button type="submit" class="min-h-[42px] sm:min-h-[38px] px-3.5 py-1.5 text-xs gn-btn-primary">
                    Cari
                </button>
                @if(request('search') || request('sort') || request('sort_by'))
                <a href="{{ route('odp.index', request()->only(['status', 'billing_node_id'])) }}" class="min-h-[42px] sm:min-h-[38px] px-3 py-1.5 text-xs gn-btn-secondary inline-flex items-center" title="Reset pencarian dan urutan">
                    Reset
                </a>
                @endif
            </form>
        </div>

        <div class="md:hidden divide-y" style="border-color: var(--gn-line);">
            @forelse($odpList as $odp)
                @php
                    $rawLat = trim(trim((string)$odp->latitude), '"\'');
                    $rawLng = trim(trim((string)$odp->longitude), '"\'');
                    $cleanLat = filter_var(rtrim($rawLat, ','), FILTER_VALIDATE_FLOAT);
                    $cleanLng = filter_var(rtrim($rawLng, ','), FILTER_VALIDATE_FLOAT);
                @endphp
                <div class="p-4 space-y-3">
                    <div class="flex items-start gap-3">
                        @if($odp->photo_url)
                            <button type="button" aria-label="Lihat foto {{ $odp->code_odp }}" class="w-12 h-12 rounded-lg overflow-hidden border gn-border-control shrink-0" data-url="{{ $odp->photo_url }}" data-code="{{ $odp->code_odp }}" onclick="openLightbox(this.dataset.url, this.dataset.code)">
                                <img src="{{ $odp->photo_url }}" alt="Foto {{ $odp->code_odp }}" width="48" height="48" class="w-full h-full object-cover">
                            </button>
                        @else
                            <button type="button" aria-label="Unggah foto {{ $odp->code_odp }}" class="w-12 h-12 rounded-lg gn-btn-secondary flex flex-col items-center justify-center text-[10px] shrink-0" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="openUploadPhotoModal(this.dataset.id, this.dataset.code)">
                                <i class="fa-solid fa-camera text-xs" aria-hidden="true"></i>
                                <span>Foto</span>
                            </button>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold font-mono text-sm truncate">{{ $odp->code_odp }}</span>
                                @if($odp->status === 'active')
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-close shrink-0">Tersedia</span>
                                @elseif($odp->status === 'full')
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-process shrink-0">Penuh</span>
                                @elseif($odp->status === 'maintenance')
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending shrink-0">Maintenance</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger shrink-0">Gangguan</span>
                                @endif
                            </div>
                            @if($odp->name)
                                <div class="text-xs gn-muted">{{ $odp->name }}</div>
                            @endif
                            @if($odp->address)
                                <div class="text-[11px] gn-muted mt-0.5">{{ $odp->address }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs font-semibold tabular-nums">
                            <span>{{ $odp->used_ports }}/{{ $odp->total_ports }} Port</span>
                            <span>{{ $odp->occupancy_percentage }}%</span>
                        </div>
                        <div class="w-full h-2 rounded-full overflow-hidden gn-surface-alt">
                            <div class="odp-progress-bar h-full rounded-full {{ $odp->occupancy_percentage >= 100 ? 'gn-fill-orange' : 'gn-fill-navy' }}" style="width: {{ min(100, (int)$odp->occupancy_percentage) }}%"></div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="button" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="openOdpPortsModal(this.dataset.id, this.dataset.code)" class="min-h-[40px] px-3 py-1.5 text-xs gn-btn-primary inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-plug text-xs" aria-hidden="true"></i>
                            <span>Port ({{ $odp->customers_count }})</span>
                        </button>
                        @if($cleanLat !== false && $cleanLng !== false && ($cleanLat != 0 || $cleanLng != 0))
                        <button type="button" data-lat="{{ $cleanLat }}" data-lng="{{ $cleanLng }}" data-code="{{ $odp->code_odp }}" onclick="flyToOdpCoordinates(this.dataset.lat, this.dataset.lng, this.dataset.code)" class="min-h-[40px] px-3 py-1.5 text-xs gn-btn-secondary inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-location-crosshairs text-xs" aria-hidden="true"></i>
                            <span>Peta</span>
                        </button>
                        @endif
                        @if(in_array($user->role, ['admin', 'operator']))
                        <button type="button" data-odp="{{ base64_encode(json_encode($odp)) }}" onclick="openEditOdpModal(this)" class="min-h-[40px] px-3 py-1.5 text-xs gn-btn-secondary">
                            Edit
                        </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-xs gn-muted">
                    Belum ada data ODP yang tersimpan.
                </div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="gn-surface-alt border-b text-[11px] font-semibold gn-muted" style="border-color: var(--gn-line);">
                    <tr>
                        <th class="px-4 py-3 text-center w-12">No</th>
                        <th class="px-4 py-3">Foto</th>
                        <th class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <a href="{{ route('odp.index', array_merge(request()->query(), [
                                    'sort_by' => 'name',
                                    'sort_dir' => ($sortBy === 'name' && $sortDir === 'asc') ? 'desc' : 'asc'
                                ])) }}" class="inline-flex items-center gap-1 font-bold hover:underline {{ $sortBy === 'name' ? 'gn-text-navy' : '' }}" title="Urutkan berdasarkan Nama ODP">
                                    <span>Nama & Kode ODP</span>
                                    @if($sortBy === 'name')
                                        <i class="fa-solid fa-arrow-{{ $sortDir === 'asc' ? 'up-a-z' : 'down-z-a' }} text-xs" aria-hidden="true"></i>
                                    @else
                                        <i class="fa-solid fa-sort text-[10px] opacity-60" aria-hidden="true"></i>
                                    @endif
                                </a>
                                <a href="{{ route('odp.index', array_merge(request()->query(), [
                                    'sort_by' => 'code_odp',
                                    'sort_dir' => ($sortBy === 'code_odp' && $sortDir === 'asc') ? 'desc' : 'asc'
                                ])) }}" class="px-1.5 py-0.5 rounded text-[10px] font-mono border {{ $sortBy === 'code_odp' ? 'gn-option-active gn-border-navy' : 'gn-border-control' }}" title="Urutkan Kode ODP">
                                    Kode {{ $sortBy === 'code_odp' ? strtoupper($sortDir) : '' }}
                                </a>
                            </div>
                        </th>
                        @if($user->role !== 'technician')
                        <th class="px-4 py-3">Server Billing</th>
                        @endif
                        <th class="px-4 py-3">Kapasitas Port</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3">Pelanggan Terhubung</th>
                        <th class="px-4 py-3">Koordinat GPS</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($odpList as $index => $odp)
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors">
                        <td class="px-4 py-3 text-center font-mono gn-muted text-[11px] tabular-nums">
                            {{ $odpList->firstItem() + $index }}
                        </td>
                        <td class="px-4 py-3">
                            @if($odp->photo_url)
                                <button type="button" aria-label="Lihat foto {{ $odp->code_odp }}" class="relative group w-11 h-11 rounded-lg overflow-hidden border gn-border-control block" data-url="{{ $odp->photo_url }}" data-code="{{ $odp->code_odp }}" onclick="openLightbox(this.dataset.url, this.dataset.code)">
                                    <img src="{{ $odp->photo_url }}" alt="Foto {{ $odp->code_odp }}" width="44" height="44" class="w-full h-full object-cover">
                                </button>
                            @else
                                <button type="button" aria-label="Unggah foto {{ $odp->code_odp }}" class="w-11 h-11 rounded-lg gn-btn-secondary flex flex-col items-center justify-center text-[10px]" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="openUploadPhotoModal(this.dataset.id, this.dataset.code)">
                                    <i class="fa-solid fa-camera text-xs" aria-hidden="true"></i>
                                    <span>Foto</span>
                                </button>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold flex items-center gap-1.5">
                                <i class="fa-solid fa-network-wired text-xs" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                                <span class="font-mono">{{ $odp->code_odp }}</span>
                            </div>
                            @if($odp->name)
                                <div class="text-[11px] gn-muted">{{ $odp->name }}</div>
                            @endif
                            @if($odp->address)
                                <div class="text-[11px] gn-muted truncate max-w-xs">{{ $odp->address }}</div>
                            @endif
                        </td>
                        @if($user->role !== 'technician')
                        <td class="px-4 py-3">
                            @if(!empty($odp->connected_billing_nodes) && count($odp->connected_billing_nodes) > 0)
                                <div class="flex flex-wrap gap-1 max-w-xs">
                                    @foreach($odp->connected_billing_nodes as $bNode)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold gn-surface-alt border" style="border-color: var(--gn-line);" title="{{ $bNode->name }}">
                                            [{{ $bNode->tenant_code }}] {{ \Illuminate\Support\Str::limit($bNode->name, 18) }}
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <span class="gn-muted text-[11px]">-</span>
                            @endif
                        </td>
                        @endif

                        <td class="px-4 py-3">
                            <div class="w-36">
                                <div class="flex items-center justify-between text-[11px] mb-1 font-semibold tabular-nums">
                                    <span>{{ $odp->used_ports }}/{{ $odp->total_ports }} Port</span>
                                    <span class="{{ $odp->occupancy_percentage >= 100 ? 'font-bold gn-text-orange' : 'gn-muted' }}">{{ $odp->occupancy_percentage }}%</span>
                                </div>
                                <div class="w-full h-2 rounded-full overflow-hidden gn-surface-alt">
                                    <div class="odp-progress-bar h-full rounded-full {{ $odp->occupancy_percentage >= 100 ? 'gn-fill-orange' : 'gn-fill-navy' }}" style="width: {{ min(100, (int)$odp->occupancy_percentage) }}%"></div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            @if($odp->status === 'active')
                                <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Tersedia</span>
                            @elseif($odp->status === 'full')
                                <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-process">Penuh</span>
                            @elseif($odp->status === 'maintenance')
                                <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Maintenance</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger">Gangguan</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-medium">
                            <button type="button" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="openOdpPortsModal(this.dataset.id, this.dataset.code)" class="min-h-[34px] inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] gn-btn-secondary tabular-nums" title="Kelola Pelanggan & Port ODP">
                                <i class="fa-solid fa-users text-[10px]" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                                <span>{{ $odp->customers_count }} Pelanggan</span>
                            </button>
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px] gn-muted">
                            @php
                                $rawLat = trim(trim((string)$odp->latitude), '"\'');
                                $rawLng = trim(trim((string)$odp->longitude), '"\'');
                                $cleanLat = filter_var(rtrim($rawLat, ','), FILTER_VALIDATE_FLOAT);
                                $cleanLng = filter_var(rtrim($rawLng, ','), FILTER_VALIDATE_FLOAT);
                            @endphp
                            @if($cleanLat !== false && $cleanLng !== false && ($cleanLat != 0 || $cleanLng != 0))
                                <div class="flex items-center gap-1.5">
                                    <span>{{ round($cleanLat, 5) }}, {{ round($cleanLng, 5) }}</span>
                                    <a href="https://www.google.com/maps?q={{ $cleanLat }},{{ $cleanLng }}" target="_blank" rel="noopener noreferrer" class="text-xs hover:underline" style="color: var(--gn-navy-ink);" aria-label="Buka koordinat {{ $odp->code_odp }} di Google Maps" title="Buka di Google Maps">
                                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    </a>
                                </div>
                            @elseif(!empty($odp->latitude) && !empty($odp->longitude) && $odp->latitude !== '0' && $odp->longitude !== '0')
                                <div class="flex items-center gap-1.5">
                                    <span class="truncate max-w-[130px]" title="{{ $odp->latitude }}, {{ $odp->longitude }}">{{ $odp->latitude }}, {{ $odp->longitude }}</span>
                                    <a href="https://www.google.com/maps?q={{ urlencode($odp->latitude . ',' . $odp->longitude) }}" target="_blank" rel="noopener noreferrer" class="text-xs hover:underline" style="color: var(--gn-navy-ink);" aria-label="Buka koordinat {{ $odp->code_odp }} di Google Maps" title="Buka di Google Maps">
                                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    </a>
                                </div>
                            @else
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-danger">Belum ada</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <button type="button" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="openOdpPortsModal(this.dataset.id, this.dataset.code)" aria-label="Kelola port {{ $odp->code_odp }}" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-secondary flex items-center justify-center" title="Daftar Pelanggan Terpasang di Port">
                                    <i class="fa-solid fa-plug text-xs gn-text-navy" aria-hidden="true"></i>
                                </button>

                                @if($cleanLat !== false && $cleanLng !== false && ($cleanLat != 0 || $cleanLng != 0))
                                <button type="button" data-lat="{{ $cleanLat }}" data-lng="{{ $cleanLng }}" data-code="{{ $odp->code_odp }}" onclick="flyToOdpCoordinates(this.dataset.lat, this.dataset.lng, this.dataset.code)" aria-label="Lihat {{ $odp->code_odp }} di peta" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-secondary flex items-center justify-center" title="Lihat di Peta">
                                    <i class="fa-solid fa-location-crosshairs text-xs gn-text-navy" aria-hidden="true"></i>
                                </button>
                                @endif

                                <button type="button" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="openUploadPhotoModal(this.dataset.id, this.dataset.code)" aria-label="Unggah foto {{ $odp->code_odp }}" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-secondary flex items-center justify-center" title="Unggah / Ganti Foto ODP">
                                    <i class="fa-solid fa-camera text-xs gn-text-navy" aria-hidden="true"></i>
                                </button>

                                @if(in_array($user->role, ['admin', 'operator']))
                                <button type="button" data-odp="{{ base64_encode(json_encode($odp)) }}" onclick="openEditOdpModal(this)" aria-label="Edit {{ $odp->code_odp }}" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-secondary flex items-center justify-center" title="Edit Data ODP">
                                    <i class="fa-solid fa-pen-to-square text-xs gn-text-orange" aria-hidden="true"></i>
                                </button>
                                @endif

                                @if($user->role === 'admin')
                                <form action="{{ route('odp.destroy', $odp->id) }}" method="POST" id="deleteOdpForm-{{ $odp->id }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" data-id="{{ $odp->id }}" data-code="{{ $odp->code_odp }}" onclick="confirmDeleteOdp(this.dataset.id, this.dataset.code)" aria-label="Hapus {{ $odp->code_odp }}" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-danger flex items-center justify-center" title="Hapus ODP">
                                        <i class="fa-solid fa-trash text-xs" aria-hidden="true"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $user->role !== 'technician' ? '9' : '8' }}" class="px-4 py-8 text-center gn-muted">
                            Belum ada data ODP yang tersimpan. Klik tombol <strong>Tambah ODP</strong> untuk menambahkan data.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            <script>
                const capacityObserver = new IntersectionObserver(entries => {
                    for (const entry of entries) {
                        if (!entry.isIntersecting) continue;
                        entry.target.classList.add('is-visible');
                        capacityObserver.unobserve(entry.target);
                    }
                });
                document.querySelectorAll('.odp-progress-bar').forEach(bar => capacityObserver.observe(bar));
            </script>
        </div>

        @if($odpList->hasPages())
        <div class="p-4 border-t" style="border-color: var(--gn-line);">
            {{ $odpList->links() }}
        </div>
        @endif
    </div>
</div>

@if(in_array($user->role, ['admin', 'operator']))
<dialog id="addOdpModal" aria-modal="true" aria-labelledby="addOdpModalTitle" onclick="if(event.target === this) closeAddOdpModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto modal-backdrop">
    <div class="gn-surface max-w-xl w-full p-5 sm:p-6 shadow-2xl relative my-8">
        <div class="flex items-center justify-between pb-3 border-b" style="border-color: var(--gn-line);">
            <h2 id="addOdpModalTitle" class="font-bold text-base">Tambah Data ODP Baru</h2>
            <button type="button" onclick="closeAddOdpModal()" aria-label="Tutup modal tambah ODP" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('odp.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 mt-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="addCodeOdp" class="block text-xs font-semibold mb-1">Kode ODP *</label>
                    <input type="text" id="addCodeOdp" name="code_odp" required placeholder="Contoh: ODP-TNG-W6-01" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs font-mono">
                </div>
                <div>
                    <label for="addNameOdp" class="block text-xs font-semibold mb-1">Nama / Deskripsi ODP</label>
                    <input type="text" id="addNameOdp" name="name" placeholder="Contoh: ODP Depan Masjid Nurul Huda" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <span class="block text-xs font-semibold">Koordinat GPS *</span>
                    <button type="button" onclick="startPickingCoordinatesOnMap('add')" class="text-xs font-semibold hover:underline flex items-center gap-1" style="color: var(--gn-navy-ink);">
                        <i class="fa-solid fa-map-pin" aria-hidden="true"></i> Klik Titik di Peta
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="addOdpLat" class="sr-only">Latitude ODP</label>
                        <input type="text" name="latitude" id="addOdpLat" required placeholder="Latitude (-6.123456)" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs font-mono">
                    </div>
                    <div>
                        <label for="addOdpLng" class="sr-only">Longitude ODP</label>
                        <input type="text" name="longitude" id="addOdpLng" required placeholder="Longitude (106.123456)" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs font-mono">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="addTotalPorts" class="block text-xs font-semibold mb-1">Kapasitas Port *</label>
                    <input type="number" id="addTotalPorts" name="total_ports" value="16" min="1" max="256" required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                </div>
                <div>
                    <label for="addUsedPorts" class="block text-xs font-semibold mb-1">Port Terpakai</label>
                    <input type="number" id="addUsedPorts" name="used_ports" value="0" min="0" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                </div>
                <div>
                    <label for="addStatusOdp" class="block text-xs font-semibold mb-1">Status ODP *</label>
                    <select id="addStatusOdp" name="status" data-no-searchable required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                        <option value="active">Tersedia (Active)</option>
                        <option value="full">Penuh (Full)</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="damaged">Gangguan / Rusak</option>
                    </select>
                </div>
            </div>

            <div>
                <span class="block text-xs font-semibold mb-1">Foto Fisik ODP (Maks 5MB)</span>
                <div class="border-2 border-dashed rounded-xl p-4 text-center" style="border-color: var(--gn-control-border);">
                    <input type="file" name="photo" id="addOdpPhotoInput" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewOdpImage(this, 'addPhotoPreview')" class="hidden">
                    <label for="addOdpPhotoInput" class="cursor-pointer flex flex-col items-center justify-center">
                        <i class="fa-solid fa-cloud-arrow-up text-2xl gn-muted mb-1" aria-hidden="true"></i>
                        <span class="text-xs font-semibold">Pilih Berkas Foto</span>
                        <span class="text-[11px] gn-muted mt-0.5">Format JPG, PNG, WEBP hingga 5MB</span>
                    </label>
                    <div id="addPhotoPreview" class="hidden mt-3 max-h-40 overflow-hidden rounded-xl border" style="border-color: var(--gn-line);">
                        <img src="" alt="Preview Foto" class="w-full h-auto object-cover max-h-40">
                    </div>
                </div>
            </div>

            <div>
                <label for="addAddressOdp" class="block text-xs font-semibold mb-1">Alamat / Patokan Tiang</label>
                <textarea id="addAddressOdp" name="address" rows="2" placeholder="Contoh: Jl. Ki Hajar Dewantara No. 12, tiang sebelah pohon beringin" class="w-full px-3 py-2 gn-input text-xs"></textarea>
            </div>

            <div>
                <label for="addNotesOdp" class="block text-xs font-semibold mb-1">Catatan Teknis / Redaman</label>
                <input type="text" id="addNotesOdp" name="notes" placeholder="Contoh: Redaman -19.5 dBm, Splitter 1:8" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-4 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeAddOdpModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Batal
                </button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary inline-flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span>Simpan ODP</span>
                </button>
            </div>
        </form>
    </div>
</dialog>

<dialog id="editOdpModal" aria-modal="true" aria-labelledby="editOdpModalTitle" onclick="if(event.target === this) closeEditOdpModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto modal-backdrop">
    <div class="gn-surface max-w-xl w-full p-5 sm:p-6 shadow-2xl relative my-8">
        <div class="flex items-center justify-between pb-3 border-b" style="border-color: var(--gn-line);">
            <h2 id="editOdpModalTitle" class="font-bold text-base">
                Edit Data ODP: <span id="editModalCodeHeader" class="font-mono" style="color: var(--gn-navy-ink);"></span>
            </h2>
            <button type="button" onclick="closeEditOdpModal()" aria-label="Tutup modal edit ODP" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form id="editOdpForm" method="POST" enctype="multipart/form-data" class="space-y-4 mt-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="editCodeOdp" class="block text-xs font-semibold mb-1">Kode ODP *</label>
                    <input type="text" name="code_odp" id="editCodeOdp" required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs font-mono">
                </div>
                <div>
                    <label for="editName" class="block text-xs font-semibold mb-1">Nama / Deskripsi ODP</label>
                    <input type="text" name="name" id="editName" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <span class="block text-xs font-semibold">Koordinat GPS *</span>
                    <button type="button" onclick="startPickingCoordinatesOnMap('edit')" class="text-xs font-semibold hover:underline flex items-center gap-1" style="color: var(--gn-navy-ink);">
                        <i class="fa-solid fa-map-pin" aria-hidden="true"></i> Klik Titik di Peta
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="editLatitude" class="sr-only">Latitude ODP</label>
                        <input type="text" name="latitude" id="editLatitude" required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs font-mono">
                    </div>
                    <div>
                        <label for="editLongitude" class="sr-only">Longitude ODP</label>
                        <input type="text" name="longitude" id="editLongitude" required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs font-mono">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="editTotalPorts" class="block text-xs font-semibold mb-1">Kapasitas Port *</label>
                    <input type="number" name="total_ports" id="editTotalPorts" min="1" max="256" required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                </div>
                <div>
                    <label for="editUsedPorts" class="block text-xs font-semibold mb-1">Port Terpakai</label>
                    <input type="number" name="used_ports" id="editUsedPorts" min="0" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                </div>
                <div>
                    <label for="editStatus" class="block text-xs font-semibold mb-1">Status ODP *</label>
                    <select name="status" id="editStatus" data-no-searchable required class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                        <option value="active">Tersedia (Active)</option>
                        <option value="full">Penuh (Full)</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="damaged">Gangguan / Rusak</option>
                    </select>
                </div>
            </div>

            <div>
                <span class="block text-xs font-semibold mb-1">Perbarui Foto Fisik ODP</span>
                <div class="border-2 border-dashed rounded-xl p-4 text-center" style="border-color: var(--gn-control-border);">
                    <input type="file" name="photo" id="editOdpPhotoInput" accept="image/jpeg,image/png,image/jpg,image/webp" onchange="previewOdpImage(this, 'editPhotoPreview')" class="hidden">
                    <label for="editOdpPhotoInput" class="cursor-pointer flex flex-col items-center justify-center">
                        <i class="fa-solid fa-cloud-arrow-up text-2xl gn-muted mb-1" aria-hidden="true"></i>
                        <span class="text-xs font-semibold">Pilih Berkas Foto Baru</span>
                    </label>
                    <div id="editPhotoPreview" class="hidden mt-3 max-h-40 overflow-hidden rounded-xl border" style="border-color: var(--gn-line);">
                        <img src="" alt="Preview Foto" class="w-full h-auto object-cover max-h-40">
                    </div>
                </div>
            </div>

            <div>
                <label for="editAddress" class="block text-xs font-semibold mb-1">Alamat / Patokan Tiang</label>
                <textarea name="address" id="editAddress" rows="2" class="w-full px-3 py-2 gn-input text-xs"></textarea>
            </div>

            <div>
                <label for="editNotes" class="block text-xs font-semibold mb-1">Catatan Teknis / Redaman</label>
                <input type="text" name="notes" id="editNotes" class="w-full px-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-4 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeEditOdpModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Batal
                </button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary inline-flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</dialog>
@endif

<dialog id="uploadPhotoModal" aria-modal="true" aria-labelledby="uploadPhotoModalTitle" onclick="if(event.target === this) closeUploadPhotoModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto modal-backdrop">
    <div class="gn-surface max-w-md w-full p-5 sm:p-6 shadow-2xl relative">
        <div class="flex items-center justify-between pb-3 border-b" style="border-color: var(--gn-line);">
            <h2 id="uploadPhotoModalTitle" class="font-bold text-base">
                Unggah Foto ODP: <span id="uploadPhotoCodeHeader" class="font-mono" style="color: var(--gn-navy-ink);"></span>
            </h2>
            <button type="button" onclick="closeUploadPhotoModal()" aria-label="Tutup modal unggah foto" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form id="uploadPhotoForm" method="POST" enctype="multipart/form-data" class="space-y-4 mt-4">
            @csrf
            <div>
                <span class="block text-xs font-semibold mb-2">Ambil Foto Fisik Kotak ODP</span>
                <div class="border-2 border-dashed rounded-xl p-6 text-center" style="border-color: var(--gn-control-border);">
                    <input type="file" name="photo" id="quickPhotoInput" accept="image/*" capture="environment" required onchange="previewOdpImage(this, 'quickPhotoPreview')" class="hidden">
                    <label for="quickPhotoInput" class="cursor-pointer flex flex-col items-center justify-center">
                        <div class="w-12 h-12 rounded-full flex items-center justify-center text-xl mb-2" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                            <i class="fa-solid fa-camera-retro" aria-hidden="true"></i>
                        </div>
                        <span class="text-xs font-bold">Klik untuk Buka Kamera atau Pilih Berkas</span>
                        <span class="text-[11px] gn-muted mt-1">Format JPG, PNG, WEBP (Maksimal 5MB)</span>
                    </label>
                    <div id="quickPhotoPreview" class="hidden mt-3 max-h-56 overflow-hidden rounded-xl border" style="border-color: var(--gn-line);">
                        <img src="" alt="Preview Foto" class="w-full h-auto object-cover max-h-56">
                    </div>
                </div>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeUploadPhotoModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Batal
                </button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary inline-flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                    <span>Simpan Foto ODP</span>
                </button>
            </div>
        </form>
    </div>
</dialog>

<dialog oncancel="closeLightbox()" id="odpLightboxModal" aria-modal="true" aria-label="Pratinjau foto ODP" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/85" onclick="closeLightbox()">
    <div class="relative max-w-4xl max-h-[90dvh] flex flex-col items-center" onclick="event.stopPropagation()">
        <button type="button" onclick="closeLightbox()" class="self-end mb-2 min-h-[40px] px-3 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white text-xs font-semibold">
            Tutup
        </button>
        <img id="lightboxImage" src="" alt="Foto ODP" class="max-w-full max-h-[78dvh] rounded-xl shadow-2xl object-contain border border-white/20">
        <div class="mt-3 text-center text-white">
            <div id="lightboxCaption" class="text-sm font-bold font-mono"></div>
            <a id="lightboxDownloadBtn" href="" download class="inline-flex items-center gap-1.5 text-xs underline mt-1.5" style="color: var(--gn-orange);">
                <i class="fa-solid fa-download" aria-hidden="true"></i> Unduh Foto Asli
            </a>
        </div>
    </div>
</dialog>

<dialog oncancel="closeOdpPortsModal()" id="odpPortsModal" aria-modal="true" aria-labelledby="odpPortsModalTitle" onclick="if(event.target === this) closeOdpPortsModal()" data-can-edit="{{ in_array($user->role, ['admin', 'operator']) ? 'true' : 'false' }}" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto modal-backdrop">
    <div class="gn-surface max-w-3xl w-full p-5 sm:p-6 shadow-2xl relative my-8 max-h-[90dvh] sm:flex sm:flex-col">
        <div class="flex items-center justify-between pb-3 border-b shrink-0" style="border-color: var(--gn-line);">
            <div>
                <h2 id="odpPortsModalTitle" class="font-bold text-base sm:text-lg">Daftar Pelanggan Terpasang</h2>
                <div class="flex items-center gap-2 mt-1 text-xs gn-muted flex-wrap">
                    <span id="portsModalOdpCode" class="font-bold font-mono px-2 py-0.5 rounded-md" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);"></span>
                    <span id="portsModalBilling" class="font-semibold"></span>
                    <span id="portsModalCapacity" class="font-semibold tabular-nums" style="color: var(--gn-navy-ink);"></span>
                </div>
            </div>
            <button type="button" onclick="closeOdpPortsModal()" aria-label="Tutup modal daftar port" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <div id="portsModalRoleNotice" class="hidden mt-3 px-3 py-2 rounded-lg gn-status-process text-xs flex items-center gap-2">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            <span>Mode baca (Teknisi): Anda hanya dapat melihat daftar port dan status pelanggan.</span>
        </div>

        <div id="portsModalLoading" class="py-12 text-center gn-muted">
            <i class="fa-solid fa-circle-notch fa-spin text-2xl mb-2" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
            <p class="text-xs">Memuat data port dan pelanggan...</p>
        </div>

        <div id="portsModalContent" class="hidden mt-4 overflow-y-auto flex-1 border rounded-xl" style="border-color: var(--gn-line);">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="gn-surface-alt sticky top-0 border-b text-[11px] font-semibold gn-muted" style="border-color: var(--gn-line);">
                    <tr>
                        <th class="py-3 px-4 w-20 text-center">No Port</th>
                        <th class="py-3 px-4">Nama Pelanggan</th>
                        <th class="py-3 px-4 w-32 text-center">Status</th>
                        <th class="py-3 px-4 w-28 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="portsTableBody" class="divide-y" style="border-color: var(--gn-line);">
                </tbody>
            </table>
        </div>

        <div id="unassignedCustomersSection" class="hidden mt-3 p-3 rounded-xl gn-status-process text-xs">
            <div class="font-bold flex items-center gap-1.5 mb-1">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <span>Pelanggan terhubung ke ODP ini tetapi belum memiliki nomor port:</span>
            </div>
            <div id="unassignedCustomersList" class="flex flex-wrap gap-1.5 mt-1.5"></div>
        </div>

        <div class="flex items-center justify-between pt-4 mt-3 border-t shrink-0" style="border-color: var(--gn-line);">
            <div class="text-[11px] gn-muted">
                Status pelanggan tersinkron otomatis dari Node Billing.
            </div>
            <button type="button" onclick="closeOdpPortsModal()" class="min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                Tutup
            </button>
        </div>
    </div>
</dialog>

<dialog oncancel="closeAssignPortModal()" id="assignPortModal" aria-modal="true" aria-labelledby="assignPortModalTitle" onclick="if(event.target === this) closeAssignPortModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto modal-backdrop">
    <div class="gn-surface max-w-lg w-full p-5 sm:p-6 shadow-2xl relative my-8">
        <div class="flex items-center justify-between pb-3 border-b" style="border-color: var(--gn-line);">
            <h2 id="assignPortModalTitle" class="font-bold text-base">
                Pasang Pelanggan ke <span id="assignModalPortTitle" class="font-mono" style="color: var(--gn-navy-ink);">Port #</span>
            </h2>
            <button type="button" onclick="closeAssignPortModal()" aria-label="Tutup modal pasang pelanggan" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <div class="mt-4 space-y-3">
            <div>
                <label for="assignSearchInput" class="block text-xs font-semibold mb-1">Cari Pelanggan di Server Billing Terkait</label>
                <div class="relative">
                    <input type="text" id="assignSearchInput" oninput="debounceSearchCustomers()" placeholder="Ketik nama, nomor layanan, atau telepon..." class="w-full pl-9 pr-3 py-2 min-h-[42px] sm:min-h-[40px] gn-input text-xs">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 gn-muted text-xs pointer-events-none" aria-hidden="true"></i>
                </div>
            </div>

            <div id="assignSearchResultsList" class="max-h-60 overflow-y-auto divide-y border rounded-xl gn-surface-alt" style="border-color: var(--gn-line);">
                <div class="p-4 text-center text-xs gn-muted">
                    Memuat daftar pelanggan...
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-4 mt-3 border-t" style="border-color: var(--gn-line);">
            <button type="button" onclick="closeAssignPortModal()" class="min-h-[42px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                Batal
            </button>
        </div>
    </div>
</dialog>

<script type="application/json" id="odpsData">
    @json($markedOdps)
</script>
<script type="application/json" id="billingMapData">
    @json($billingMap)
</script>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>

<script>
const odpMapEl = document.getElementById('odpMap');
const isTechnician = odpMapEl?.dataset.isTechnician === 'true';
const odpSyncUrl = odpMapEl?.dataset.syncUrl || '/maps/odp/sync';
const activeBillingNodeId = odpMapEl?.dataset.billingNodeId || null;
let odpMap = null;
let odpMarkerClusterGroup = null;
let odpOsmLayer = null;
let odpSatelliteLayer = null;
let currentOdpLayerType = 'osm';

let isPickingMode = false;
let pickingTarget = 'add';
let pickingTempMarker = null;

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

document.addEventListener('DOMContentLoaded', function() {
    initOdpMap();
});

function initOdpMap() {
    const container = document.getElementById('odpMap');
    if (!container || typeof L === 'undefined') return;

    const defaultLat = -6.175392;
    const defaultLng = 106.827153;
    const defaultZoom = 12;

    odpMap = L.map('odpMap', {
        zoomControl: true,
        attributionControl: true
    }).setView([defaultLat, defaultLng], defaultZoom);
    new ResizeObserver(() => odpMap.invalidateSize({ debounceMoveend: true })).observe(odpMap.getContainer());

    odpOsmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(odpMap);

    odpSatelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 19,
        attribution: '&copy; Esri, Satellite'
    });

    odpMarkerClusterGroup = L.markerClusterGroup({
        maxClusterRadius: 50,
        spiderfyOnMaxZoom: true,
        showCoverageOnHover: false,
        zoomToBoundsOnClick: true
    });

    const dataEl = document.getElementById('odpsData');
    const odps = dataEl ? JSON.parse(dataEl.textContent || '[]') : [];

    const bMapEl = document.getElementById('billingMapData');
    const bMap = bMapEl ? JSON.parse(bMapEl.textContent || '{}') : {};

    const bounds = [];

    odps.forEach(odp => {
        const lat = parseFloat(odp.latitude);
        const lng = parseFloat(odp.longitude);

        if (isNaN(lat) || isNaN(lng)) return;

        bounds.push([lat, lng]);

        const statusClass = (odp.status || 'active').toLowerCase();
        const [statusLabel, icon] = {
            active: ['Tersedia', 'fa-network-wired'],
            full: ['Penuh', 'fa-ban'],
            maintenance: ['Maintenance', 'fa-wrench'],
            damaged: ['Gangguan', 'fa-triangle-exclamation'],
        }[statusClass] ?? ['Status tidak tersedia', 'fa-question'];

        const pinIcon = L.divIcon({
            className: 'custom-div-icon',
            html: `<div class="custom-odp-pin ${statusClass}" style="width: 28px; height: 28px;"><i aria-hidden="true" class="fa-solid ${icon} text-[11px]"></i></div>`,
            iconSize: [28, 28],
            iconAnchor: [14, 14],
            popupAnchor: [0, -16]
        });

        const marker = L.marker([lat, lng], { icon: pinIcon });

        const safeCode = escapeHtml(odp.code_odp);
        const safeName = escapeHtml(odp.name || '-');
        const safeAddress = escapeHtml(odp.address || '-');
        const safeNotes = escapeHtml(odp.notes || '-');
        const safePhotoUrl = escapeHtml(odp.photo_url || '');
        const totalPorts = odp.total_ports || 16;
        const usedPorts = odp.used_ports || 0;
        const availablePorts = Math.max(0, totalPorts - usedPorts);
        const markerLabel = `${odp.code_odp}, ${statusLabel}, ${availablePorts} dari ${totalPorts} port tersedia`;
        marker.on('add', () => marker.getElement()?.setAttribute('aria-label', markerLabel));
        const occupancy = totalPorts > 0 ? Math.min(100, Math.round((usedPorts / totalPorts) * 100)) : 0;
        const custCount = odp.customers_count || 0;

        let tenantName = 'Semua Server';
        if (odp.billing_summary) {
            tenantName = escapeHtml(odp.billing_summary);
        } else if (odp.billing_node_id && bMap[odp.billing_node_id]) {
            tenantName = escapeHtml(bMap[odp.billing_node_id].name || bMap[odp.billing_node_id].tenant_code);
        }

        const statusBadgeClass = odp.status === 'active'
            ? 'gn-status-close'
            : (odp.status === 'full'
                ? 'gn-status-process'
                : (odp.status === 'maintenance' ? 'gn-status-pending' : 'gn-status-danger'));

        let photoMarkup = '';
        if (odp.photo_url) {
            photoMarkup = `
                <button type="button" class="relative w-full h-32 rounded-xl overflow-hidden mb-2.5 bg-slate-900 group block" data-url="${safePhotoUrl}" data-code="${safeCode}" onclick="openLightbox(this.dataset.url, this.dataset.code)">
                    <img src="${safePhotoUrl}" alt="${safeCode}" class="w-full h-full object-cover">
                    <span class="absolute inset-0 bg-black/35 group-hover:bg-black/20 transition-colors flex items-center justify-center text-white text-xs font-bold gap-1.5">
                        <i class="fa-solid fa-expand" aria-hidden="true"></i> <span>Perbesar Foto</span>
                    </span>
                </button>
            `;
        } else {
            photoMarkup = `
                <div class="w-full py-2.5 px-3 rounded-xl gn-surface-alt border border-dashed flex items-center justify-between mb-2.5 text-xs gn-muted" style="border-color: var(--gn-control-border);">
                    <span class="flex items-center gap-1.5"><i class="fa-solid fa-camera" aria-hidden="true"></i> Belum ada foto fisik</span>
                    <button type="button" data-id="${odp.id}" data-code="${safeCode}" onclick="openUploadPhotoModal(this.dataset.id, this.dataset.code)" class="px-2.5 py-1 rounded-lg gn-btn-primary text-[10px]">
                        Upload
                    </button>
                </div>
            `;
        }

        const popupContent = `
            <div class="p-4 w-72">
                ${photoMarkup}
                <div class="flex items-start justify-between gap-2 mb-1.5">
                    <div>
                        <div class="font-bold text-sm font-mono flex items-center gap-1" style="color: var(--gn-navy-ink);">
                            <i class="fa-solid fa-network-wired text-xs" aria-hidden="true"></i> ${safeCode}
                        </div>
                        <div class="text-[11px] font-semibold">${safeName}</div>
                    </div>
                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold ${statusBadgeClass}">
                        ${statusLabel}
                    </span>
                </div>

                ${!isTechnician ? `
                <div class="text-[11px] gn-muted mb-2">
                    Server: <strong style="color: var(--gn-ink);">${tenantName}</strong>
                </div>
                ` : ''}

                <div class="gn-surface-alt p-2.5 rounded-xl border mb-2.5" style="border-color: var(--gn-line);">
                    <div class="flex items-center justify-between text-[11px] font-semibold mb-1 tabular-nums">
                        <span>Okupansi Port: ${usedPorts}/${totalPorts}</span>
                        <span>${occupancy}%</span>
                    </div>
                    <div class="w-full h-2 rounded-full overflow-hidden mb-1" style="background-color: var(--gn-line);">
                        <div class="odp-progress-bar is-visible h-full rounded-full" style="width: ${occupancy}%; background-color: ${occupancy >= 100 ? 'var(--gn-orange)' : 'var(--gn-navy)'};"></div>
                    </div>
                    <div class="flex items-center justify-between text-[10px] gn-muted tabular-nums">
                        <span>Tersedia: <strong style="color: var(--gn-ink);">${availablePorts} Port</strong></span>
                        <span>Pelanggan: <strong style="color: var(--gn-navy-ink);">${custCount}</strong></span>
                    </div>
                </div>

                <div class="text-[11px] gn-muted mb-2 truncate" title="${safeAddress}">
                    ${safeAddress}
                </div>

                ${odp.notes ? `<div class="text-[11px] gn-muted mb-3">${safeNotes}</div>` : ''}

                <div class="grid grid-cols-2 gap-2 pt-2 border-t" style="border-color: var(--gn-line);">
                    <button type="button" data-id="${odp.id}" data-code="${safeCode}" onclick="openOdpPortsModal(this.dataset.id, this.dataset.code)" class="col-span-2 px-2.5 py-1.5 rounded-lg gn-btn-primary text-[11px] flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-plug text-xs" aria-hidden="true"></i> Kelola Port & Pelanggan (${custCount})
                    </button>
                    <button type="button" data-id="${odp.id}" data-code="${safeCode}" onclick="openUploadPhotoModal(this.dataset.id, this.dataset.code)" class="px-2 py-1.5 rounded-lg gn-btn-secondary text-[11px] flex items-center justify-center gap-1">
                        <i class="fa-solid fa-camera" aria-hidden="true"></i> ${odp.photo_url ? 'Ganti Foto' : 'Upload Foto'}
                    </button>
                    <a href="https://www.google.com/maps?q=${lat},${lng}" target="_blank" rel="noopener noreferrer" class="popup-maps-btn px-2 py-1.5 rounded-lg text-[11px] font-semibold flex items-center justify-center gap-1 border" style="border-color: var(--gn-control-border);">
                        <i class="fa-solid fa-diamond-turn-right" aria-hidden="true"></i> Rute GPS
                    </a>
                </div>
            </div>
        `;

        marker.bindPopup(popupContent, { maxWidth: 320 });
        odpMarkerClusterGroup.addLayer(marker);
    });

    odpMap.addLayer(odpMarkerClusterGroup);

    if (bounds.length > 0) {
        odpMap.fitBounds(bounds, { padding: [40, 40], maxZoom: 16 });
    }

    odpMap.on('click', function(e) {
        if (!isPickingMode) return;

        const pickedLat = e.latlng.lat.toFixed(6);
        const pickedLng = e.latlng.lng.toFixed(6);

        if (pickingTarget === 'add') {
            document.getElementById('addOdpLat').value = pickedLat;
            document.getElementById('addOdpLng').value = pickedLng;
            openAddOdpModal();
        } else if (pickingTarget === 'edit') {
            document.getElementById('editLatitude').value = pickedLat;
            document.getElementById('editLongitude').value = pickedLng;
            document.getElementById('editOdpModal').showModal();
        }

        cancelMapPicking();
    });
}

function centerOdpMapOnMarkers() {
    if (!odpMap || !odpMarkerClusterGroup) return;
    const bounds = odpMarkerClusterGroup.getBounds();
    if (bounds.isValid()) {
        odpMap.fitBounds(bounds, { padding: [40, 40], maxZoom: 16 });
    }
}

function locateUserPositionOdp() {
    if (!navigator.geolocation || !odpMap) {
        if (typeof window.showToast === 'function') {
            window.showToast('Geolokasi tidak didukung pada browser Anda.', 'error');
        }
        return;
    }
    navigator.geolocation.getCurrentPosition(
        pos => {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            odpMap.setView([lat, lng], 17);
            const userIcon = L.divIcon({
                className: 'custom-div-icon',
                html: `<div style="background-color: #1E2B7A; width: 22px; height: 22px; border-radius: 50%; border: 3px solid white; box-shadow: 0 0 12px rgba(30,43,122,0.7); display: flex; align-items: center; justify-content: center; color: white;"><i class="fa-solid fa-person-walking text-[10px]"></i></div>`,
                iconSize: [22, 22],
                iconAnchor: [11, 11]
            });
            L.marker([lat, lng], { icon: userIcon }).addTo(odpMap).bindPopup('<b>Lokasi Anda Saat Ini</b>').openPopup();
        },
        err => {
            if (typeof window.showToast === 'function') {
                window.showToast('Gagal membaca lokasi GPS: ' + err.message, 'error');
            }
        },
        { enableHighAccuracy: true }
    );
}

function toggleOdpSatelliteLayer() {
    if (!odpMap) return;
    const btn = document.getElementById('satelliteToggleBtnOdp');
    const btnText = document.getElementById('layerNameTextOdp');
    if (currentOdpLayerType === 'osm') {
        odpMap.removeLayer(odpOsmLayer);
        odpMap.addLayer(odpSatelliteLayer);
        currentOdpLayerType = 'satellite';
        if (btnText) btnText.textContent = 'Peta Jalan';
        if (btn) btn.classList.add('btn-active');
    } else {
        odpMap.removeLayer(odpSatelliteLayer);
        odpMap.addLayer(odpOsmLayer);
        currentOdpLayerType = 'osm';
        if (btnText) btnText.textContent = 'Satelit';
        if (btn) btn.classList.remove('btn-active');
    }
}

function flyToOdpCoordinates(lat, lng, code) {
    if (!odpMap) return;
    window.scrollTo({ top: document.getElementById('odpMap').offsetTop - 80, behavior: 'smooth' });
    odpMap.flyTo([parseFloat(lat), parseFloat(lng)], 18, { duration: 1.0 });
}

function startPickingCoordinatesOnMap(target) {
    isPickingMode = true;
    pickingTarget = target;

    if (target === 'add') {
        document.getElementById('addOdpModal').close();
    } else if (target === 'edit') {
        document.getElementById('editOdpModal').close();
    }

    document.getElementById('pickingNotification').classList.remove('hidden');
    document.getElementById('odpMap').classList.add('map-picking-mode');
    window.scrollTo({ top: document.getElementById('odpMap').offsetTop - 80, behavior: 'smooth' });
}

function cancelMapPicking() {
    isPickingMode = false;
    document.getElementById('pickingNotification').classList.add('hidden');
    document.getElementById('odpMap').classList.remove('map-picking-mode');
}

function openAddOdpModal() {
    document.getElementById('addOdpModal')?.showModal();
}
function closeAddOdpModal() {
    document.getElementById('addOdpModal')?.close();
}

function openEditOdpModal(target) {
    let odp = target;
    if (target instanceof HTMLElement || (target && target.dataset && target.dataset.odp)) {
        try {
            odp = JSON.parse(atob(target.dataset.odp));
        } catch (e) {
            console.error('Failed to parse ODP data:', e);
            return;
        }
    }
    document.getElementById('editOdpForm').action = `/maps/odp/${odp.id}`;
    document.getElementById('editModalCodeHeader').textContent = odp.code_odp;
    document.getElementById('editCodeOdp').value = odp.code_odp;
    document.getElementById('editName').value = odp.name || '';
    document.getElementById('editLatitude').value = odp.latitude || '';
    document.getElementById('editLongitude').value = odp.longitude || '';
    document.getElementById('editTotalPorts').value = odp.total_ports || 16;
    document.getElementById('editUsedPorts').value = odp.used_ports || 0;
    document.getElementById('editStatus').value = odp.status || 'active';
    document.getElementById('editAddress').value = odp.address || '';
    document.getElementById('editNotes').value = odp.notes || '';
    document.getElementById('editOdpModal').showModal();
}
function closeEditOdpModal() {
    document.getElementById('editOdpModal')?.close();
}

function openUploadPhotoModal(id, code) {
    document.getElementById('uploadPhotoForm').action = `/maps/odp/${id}/photo`;
    document.getElementById('uploadPhotoCodeHeader').textContent = code;
    document.getElementById('uploadPhotoModal').showModal();
}
function closeUploadPhotoModal() {
    document.getElementById('uploadPhotoModal')?.close();
    document.getElementById('quickPhotoPreview')?.classList.add('hidden');
}

function previewOdpImage(input, previewContainerId) {
    const container = document.getElementById(previewContainerId);
    if (!container) return;
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = container.querySelector('img');
            if (img) img.src = e.target.result;
            container.classList.remove('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function openLightbox(url, caption) {
    document.getElementById('lightboxImage').src = url;
    document.getElementById('lightboxCaption').textContent = 'Foto Fisik: ' + caption;
    document.getElementById('lightboxDownloadBtn').href = url;
    document.getElementById('odpLightboxModal').showModal();
}
function closeLightbox() {
    document.getElementById('odpLightboxModal')?.close();
    const img = document.getElementById('lightboxImage');
    if (img) img.src = '';
}

let currentActiveOdpId = null;
let currentActiveOdpCode = '';
let currentActiveOdpCapacity = 16;
let currentTargetPortNumber = null;
let searchDebounceTimer = null;
const canEditPorts = document.getElementById('odpPortsModal')?.dataset.canEdit === 'true';

function openOdpPortsModal(odpId, codeOdp) {
    currentActiveOdpId = odpId;
    currentActiveOdpCode = codeOdp;

    document.getElementById('portsModalOdpCode').textContent = codeOdp;
    document.getElementById('portsModalBilling').textContent = 'Memuat server...';
    document.getElementById('portsModalCapacity').textContent = '';
    document.getElementById('portsTableBody').innerHTML = '';
    document.getElementById('portsModalLoading').classList.remove('hidden');
    document.getElementById('portsModalContent').classList.add('hidden');
    document.getElementById('unassignedCustomersSection').classList.add('hidden');
    document.getElementById('unassignedCustomersList').innerHTML = '';

    const roleNotice = document.getElementById('portsModalRoleNotice');
    if (roleNotice) {
        roleNotice.classList.toggle('hidden', canEditPorts);
    }

    document.getElementById('odpPortsModal').showModal();
    loadOdpPortsData(odpId);
}

function closeOdpPortsModal() {
    document.getElementById('odpPortsModal')?.close();
    currentActiveOdpId = null;
    currentActiveOdpCode = '';
}

function loadOdpPortsData(odpId) {
    fetch(`/maps/odp/${odpId}/ports`, {
        headers: { 'Accept': 'application/json' }
    })
    .then(res => {
        if (!res.ok) throw new Error('Gagal memuat data port');
        return res.json();
    })
    .then(data => {
        document.getElementById('portsModalLoading').classList.add('hidden');
        document.getElementById('portsModalContent').classList.remove('hidden');

        const odp = data.odp;
        currentActiveOdpCapacity = Number(odp.total_ports) || 16;
        document.getElementById('portsModalOdpCode').textContent = odp.code_odp;

        let billingSubtitle = '';
        if (!isTechnician) {
            if (odp.connected_nodes && odp.connected_nodes.length > 0) {
                billingSubtitle = odp.connected_nodes.map(n => `[${n.tenant_code}] ${n.name}`).join(', ');
            } else if (odp.billing_node) {
                billingSubtitle = `[${odp.billing_node.tenant_code}] ${odp.billing_node.name}`;
            } else {
                billingSubtitle = 'Semua Server';
            }
        }
        const portsModalBilling = document.getElementById('portsModalBilling');
        if (portsModalBilling) {
            if (isTechnician) {
                portsModalBilling.style.display = 'none';
            } else {
                portsModalBilling.style.display = '';
                portsModalBilling.textContent = billingSubtitle;
            }
        }
        document.getElementById('portsModalCapacity').textContent = `Terpakai: ${odp.used_ports}/${odp.total_ports} Port`;

        renderPortsTable(data.ports, data.can_edit);
        renderUnassignedCustomers(data.unassigned, data.can_edit);
    })
    .catch(err => {
        document.getElementById('portsModalLoading').innerHTML = `
            <div class="font-semibold p-4 gn-status-danger rounded-lg">
                Terjadi kesalahan saat memuat port: ${escapeHtml(err.message)}
            </div>
        `;
    });
}

function renderPortsTable(ports, canEdit) {
    const tbody = document.getElementById('portsTableBody');
    tbody.innerHTML = '';

    if (!ports || ports.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" class="p-6 text-center gn-muted">Tidak ada slot port tersedia.</td></tr>`;
        return;
    }

    ports.forEach(p => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-black/[0.02] dark:hover:bg-white/[0.03] transition-colors';

        const portCell = document.createElement('td');
        portCell.className = 'py-3 px-4 text-center font-bold font-mono text-sm tabular-nums';
        portCell.textContent = p.port_number;

        const nameCell = document.createElement('td');
        nameCell.className = 'py-3 px-4';

        const custs = (p.all_customers && p.all_customers.length > 0) ? p.all_customers : (p.customer ? [p.customer] : []);

        if (custs.length > 0) {
            let custHtml = '';
            if (p.is_conflict) {
                custHtml += `<div class="mb-1 text-[11px] font-semibold px-2 py-0.5 rounded gn-status-danger inline-flex items-center gap-1"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Terdeteksi ${custs.length} pelanggan di port ini (konflik port)</div>`;
            }
            custs.forEach((cust, cIdx) => {
                custHtml += `
                    <div class="${cIdx > 0 ? 'mt-2 pt-2 border-t' : ''}" style="${cIdx > 0 ? 'border-color: var(--gn-line);' : ''}">
                        <div class="font-bold flex items-center gap-1.5 flex-wrap">
                            <span>${escapeHtml(cust.name)}</span>
                            ${(!isTechnician && cust.billing_node) ? `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold gn-surface-alt border" style="border-color: var(--gn-line);">[${escapeHtml(cust.billing_node.tenant_code)}]</span>` : ''}
                            <span class="gn-muted font-normal text-[11px]">- ${escapeHtml(cust.package_name || 'Standard')}</span>
                        </div>
                        <div class="text-[11px] gn-muted font-mono mt-0.5">
                            <span class="font-semibold" style="color: var(--gn-navy-ink);">${escapeHtml(cust.no_services)}</span>
                            ${cust.phone ? ` / ${escapeHtml(cust.phone)}` : ''}
                            ${cust.address ? ` / <span title="${escapeHtml(cust.address)}">${escapeHtml(cust.address.substring(0, 35))}${cust.address.length > 35 ? '...' : ''}</span>` : ''}
                        </div>
                    </div>
                `;
            });
            nameCell.innerHTML = custHtml;
        } else {
            nameCell.innerHTML = `<span class="gn-muted text-[11px]">Port kosong (tersedia)</span>`;
        }

        const statusCell = document.createElement('td');
        statusCell.className = 'py-3 px-4 text-center';
        if (custs.length > 0) {
            const { label, badge } = customerStatus(custs[0].status);
            statusCell.innerHTML = `<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold ${badge}">${escapeHtml(label)}</span>`;
        } else {
            statusCell.innerHTML = `<span class="gn-muted">-</span>`;
        }

        const actionCell = document.createElement('td');
        actionCell.className = 'py-3 px-4 text-center';

        if (canEdit) {
            if (custs.length > 0) {
                let actionHtml = `<div class="flex flex-wrap items-center justify-center gap-1">`;
                actionHtml += `
                    <button type="button" onclick="openAssignPortModal(${p.port_number})" aria-label="Ganti pelanggan port ${p.port_number}" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-secondary flex items-center justify-center" title="Ubah / Ganti Pelanggan Port ${p.port_number}">
                        <i class="fa-solid fa-pen-to-square text-xs" style="color: var(--gn-navy-ink);" aria-hidden="true"></i>
                    </button>
                `;
                custs.forEach(c => {
                    actionHtml += `
                        <button type="button" data-port="${p.port_number}" data-cust-id="${c.id}" data-cust-name="${escapeHtml(c.name)}" onclick="detachCustomerPort(this.dataset.port, this.dataset.custName, this.dataset.custId)" aria-label="Lepas ${escapeHtml(c.name)} dari port ${p.port_number}" class="min-w-[36px] min-h-[36px] rounded-lg gn-btn-danger flex items-center justify-center" title="Lepas ${escapeHtml(c.name)} dari Port ${p.port_number}">
                            <i class="fa-solid fa-link-slash text-xs" aria-hidden="true"></i>
                        </button>
                    `;
                });
                actionHtml += `</div>`;
                actionCell.innerHTML = actionHtml;
            } else {
                actionCell.innerHTML = `
                    <button type="button" aria-label="Pasang pelanggan di port ${p.port_number}" onclick="openAssignPortModal(${p.port_number})" class="min-h-[34px] inline-flex items-center gap-1 px-2.5 py-1 text-[11px] gn-btn-primary mx-auto">
                        <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i> Pasang
                    </button>
                `;
            }
        } else {
            actionCell.innerHTML = `<span class="text-[11px] gn-muted font-semibold">Baca saja</span>`;
        }

        tr.appendChild(portCell);
        tr.appendChild(nameCell);
        tr.appendChild(statusCell);
        tr.appendChild(actionCell);
        tbody.appendChild(tr);
    });
}

function renderUnassignedCustomers(unassigned, canEdit) {
    const sec = document.getElementById('unassignedCustomersSection');
    const list = document.getElementById('unassignedCustomersList');
    list.innerHTML = '';

    if (!unassigned || unassigned.length === 0) {
        sec.classList.add('hidden');
        return;
    }

    sec.classList.remove('hidden');
    unassigned.forEach(c => {
        const item = document.createElement('div');
        item.className = 'inline-flex items-center gap-2 px-2.5 py-1 rounded-lg gn-surface text-[11px]';
        item.innerHTML = `
            <span>${(!isTechnician && c.billing_node) ? `<strong class="font-mono" style="color: var(--gn-navy-ink);">[${escapeHtml(c.billing_node.tenant_code)}]</strong> ` : ''}<strong>${escapeHtml(c.name)}</strong> (${escapeHtml(c.no_services)})</span>
            ${canEdit ? `<button type="button" data-cust-id="${c.id}" data-cust-name="${escapeHtml(c.name)}" onclick="quickAssignUnassigned(this)" class="text-xs hover:underline font-bold" style="color: var(--gn-navy-ink);">Pilih Port</button>` : ''}
        `;
        list.appendChild(item);
    });
}

function quickAssignUnassigned(btn) {
    const customerId = btn.dataset.custId;
    const customerName = btn.dataset.custName;
    const maxCap = currentActiveOdpCapacity || 16;

    const port = prompt(`Masukkan nomor port (1-${maxCap}) untuk [${customerName}]:`, '1');
    if (!port) return;
    const pNum = parseInt(port, 10);
    if (isNaN(pNum) || pNum < 1 || pNum > maxCap) {
        showToast(`Nomor port harus berupa angka antara 1 dan ${maxCap}.`, 'warning');
        return;
    }
    executeAssignCustomerToPort(pNum, customerId);
}

function openAssignPortModal(portNumber) {
    if (!canEditPorts) return;
    currentTargetPortNumber = portNumber;
    document.getElementById('assignModalPortTitle').textContent = `Port #${portNumber}`;
    document.getElementById('assignSearchInput').value = '';
    document.getElementById('assignPortModal').showModal();

    searchCustomersForPort('');
}

function closeAssignPortModal() {
    document.getElementById('assignPortModal')?.close();
    currentTargetPortNumber = null;
}

function debounceSearchCustomers() {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        const q = document.getElementById('assignSearchInput').value;
        searchCustomersForPort(q);
    }, 300);
}

function searchCustomersForPort(query) {
    const container = document.getElementById('assignSearchResultsList');
    container.innerHTML = `<div class="p-4 text-center text-xs gn-muted"><i class="fa-solid fa-circle-notch fa-spin mr-1" aria-hidden="true"></i> Mencari...</div>`;

    fetch(`/maps/odp/${currentActiveOdpId}/search-customers?q=${encodeURIComponent(query)}&all_nodes=1`, {
        headers: { 'Accept': 'application/json' }
    })
    .then(res => res.json())
    .then(data => {
        if (!data.customers || data.customers.length === 0) {
            container.innerHTML = `<div class="p-6 text-center text-xs gn-muted">Tidak ada pelanggan yang cocok.</div>`;
            return;
        }

        container.innerHTML = '';
        data.customers.forEach(c => {
            const isCurrentlyOnOdp = (c.odp_name === currentActiveOdpCode);
            const row = document.createElement('div');
            row.className = 'p-3 hover:bg-black/[0.03] dark:hover:bg-white/[0.04] flex items-center justify-between gap-3 transition-colors';

            const chooseAction = () => {
                window.confirmAction({
                    title: 'Pasang Pelanggan ke Port',
                    message: `Pasang pelanggan [${c.name}] (${c.no_services}) ke Port #${currentTargetPortNumber}?`,
                    confirmText: 'Ya, Pasang ke Port',
                    confirmClass: 'gn-btn-primary',
                    icon: 'fa-solid fa-plug',
                    iconBg: 'gn-status-pending',
                    onConfirm: () => {
                        executeAssignCustomerToPort(currentTargetPortNumber, c.id);
                    }
                });
            };

            row.innerHTML = `
                <div class="min-w-0">
                    <div class="font-bold text-xs flex items-center gap-1.5 flex-wrap">
                        <span>${escapeHtml(c.name)}</span>
                        ${(!isTechnician && c.billing_node) ? `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold gn-surface border" style="border-color: var(--gn-line);">[${escapeHtml(c.billing_node.tenant_code)}]</span>` : ''}
                        ${isCurrentlyOnOdp ? `<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold gn-status-pending">Port Saat Ini: ${c.port_number || 'Belum diatur'}</span>` : ''}
                    </div>
                    <div class="text-[11px] gn-muted font-mono mt-0.5">
                        <span class="font-semibold" style="color: var(--gn-navy-ink);">${escapeHtml(c.no_services)}</span>
                        ${c.package_name ? ` / ${escapeHtml(c.package_name)}` : ''}
                        ${c.phone ? ` / ${escapeHtml(c.phone)}` : ''}
                    </div>
                    ${c.address ? `<div class="text-[11px] gn-muted truncate max-w-sm">${escapeHtml(c.address)}</div>` : ''}
                </div>
                <button type="button" class="min-h-[36px] px-3 py-1 text-xs gn-btn-primary shrink-0">
                    Pilih
                </button>
            `;
            row.querySelector('button').addEventListener('click', chooseAction);
            container.appendChild(row);
        });
    })
    .catch(err => {
        container.innerHTML = `<div class="p-4 text-center text-xs gn-status-danger">Gagal mencari data: ${escapeHtml(err.message)}</div>`;
    });
}

function executeAssignCustomerToPort(portNumber, customerId) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value;

    fetch(`/maps/odp/${currentActiveOdpId}/assign-port`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            port_number: portNumber,
            customer_id: customerId
        })
    })
    .then(res => res.json())
    .then(res => {
        if (!res.success) {
            showToast(res.message || 'Gagal memasang pelanggan ke port.', 'error');
            return;
        }

        showToast(res.message || 'Pelanggan berhasil dipasang ke port.', 'success');
        closeAssignPortModal();
        loadOdpPortsData(currentActiveOdpId);
    })
    .catch(err => {
        showToast('Terjadi kesalahan jaringan: ' + err.message, 'error');
    });
}

function detachCustomerPort(portNumber, customerName, customerId = null) {
    if (!canEditPorts) return;
    window.confirmAction({
        title: 'Lepas Pelanggan dari Port',
        message: `Apakah Anda yakin ingin melepas pelanggan [${customerName}] dari Port #${portNumber}?`,
        confirmText: 'Ya, Lepas Port',
        confirmClass: 'gn-btn-danger',
        icon: 'fa-solid fa-triangle-exclamation',
        iconBg: 'gn-status-danger',
        onConfirm: () => {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || document.querySelector('input[name="_token"]')?.value;

            const payload = { port_number: portNumber };
            if (customerId) {
                payload.customer_id = customerId;
            }

            fetch(`/maps/odp/${currentActiveOdpId}/detach-port`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(res => {
                if (!res.success) {
                    showToast(res.message || 'Gagal melepas pelanggan dari port.', 'error');
                    return;
                }
                showToast(res.message || `Pelanggan dilepas dari Port #${portNumber}.`, 'success');
                loadOdpPortsData(currentActiveOdpId);
            })
            .catch(err => {
                showToast('Terjadi kesalahan jaringan: ' + err.message, 'error');
            });
        }
    });
}

function confirmDeleteOdp(id, code) {
    window.confirmAction({
        title: 'Hapus Master ODP',
        message: `Apakah Anda yakin ingin menghapus data ODP [${code}]? Seluruh foto fisik dan titik koordinat akan terhapus permanen dari sistem.`,
        confirmText: 'Ya, Hapus ODP',
        confirmClass: 'gn-btn-danger',
        icon: 'fa-solid fa-trash',
        iconBg: 'gn-status-danger',
        onConfirm: () => {
            const form = document.getElementById(`deleteOdpForm-${id}`);
            if (form) form.submit();
        }
    });
}

function triggerOdpSync() {
    window.confirmAction({
        title: 'Sinkronkan Master Data ODP',
        message: 'Tarik seluruh data master ODP (koordinat, kapasitas port, foto fisik, dan catatan tiang) langsung dari server billing ke central-ticketing?',
        confirmText: 'Ya, Mulai Sinkronisasi',
        confirmClass: 'gn-btn-primary',
        icon: 'fa-solid fa-arrows-rotate',
        iconBg: 'gn-status-pending',
        onConfirm: () => {
            const btn = document.getElementById('btnSyncBillingOdp');
            const icon = document.getElementById('iconSyncBillingOdp');
            const text = document.getElementById('textSyncBillingOdp');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            if (btn) btn.disabled = true;
            if (icon) icon.classList.add('fa-spin');
            if (text) text.innerText = 'Menyinkronkan...';

            fetch(odpSyncUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    billing_node_id: activeBillingNodeId
                })
            })
            .then(res => res.json())
            .then(res => {
                if (res.success) {
                    showToast(res.message, 'success');
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    showToast(res.message || 'Gagal menyinkronkan ODP.', 'error');
                    if (btn) btn.disabled = false;
                    if (icon) icon.classList.remove('fa-spin');
                    if (text) text.innerText = 'Sinkronkan billing';
                }
            })
            .catch(err => {
                showToast('Kesalahan jaringan: ' + err.message, 'error');
                if (btn) btn.disabled = false;
                if (icon) icon.classList.remove('fa-spin');
                if (text) text.innerText = 'Sinkronkan billing';
            });
        }
    });
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && isPickingMode && !document.querySelector('dialog[open]')) {
        cancelMapPicking();
    }
});
</script>
@endpush
