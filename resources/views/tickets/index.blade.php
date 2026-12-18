@extends('layouts.app')

@section('title', 'Direktori Tiket')

@section('content')
@php
    $pillBaseQuery = array_filter(
        request()->except(['status', 'page']),
        static fn ($value): bool => $value !== null && $value !== ''
    );
    $activePeriod = $dateFilter['period'] ?? '';
    $dateInputs = $dateFilter['inputs'] ?? [
        'date' => now()->format('Y-m-d'),
        'week_date' => now()->format('Y-m-d'),
        'month' => (int) now()->format('n'),
        'year' => (int) now()->format('Y'),
        'date_from' => '',
        'date_to' => '',
    ];
    $isDateActive = (bool) ($dateFilter['is_active'] ?? false);
    $dateLabel = $dateFilter['label'] ?? null;
    $dateError = $dateFilter['error'] ?? null;
    $hasAnyFilter = $isDateActive
        || request()->filled('search')
        || request()->filled('status')
        || request()->filled('billing_instance_id')
        || request()->filled('technician_id')
        || request()->filled('technician_group_id');
    $advancedCount = (int) $isDateActive + collect(['status', 'billing_instance_id', 'technician_id', 'technician_group_id'])
        ->filter(fn ($key) => request()->filled($key))->count();
@endphp
<div class="space-y-3 sm:space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Direktori Tiket Gangguan</h1>
            <p class="hidden sm:block text-xs sm:text-sm gn-muted mt-1">
                @if($user->role === 'technician')
                Daftar tiket gangguan yang ditugaskan kepada {{ $user->name }}.
                @else
                Pantau, tugaskan teknisi, dan saring tiket dari seluruh server billing Gayuhnet.
                @endif
            </p>
        </div>

        <div class="{{ $user->role === 'technician' ? 'hidden sm:flex' : 'flex' }} flex-col sm:flex-row items-stretch sm:items-center gap-2.5 shrink-0">
            <a href="{{ route('dashboard') }}"
                class="hidden sm:inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-secondary">
                <i class="fa-solid fa-chart-pie text-xs" aria-hidden="true"></i>
                <span>Ringkasan</span>
            </a>

            @if(in_array($user->role, ['admin', 'operator']))
            <button type="button"
                onclick="document.getElementById('createTicketModal').showModal()"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-primary">
                <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                <span>Tambah Tiket Baru</span>
            </button>
            @endif
        </div>
    </div>

    <div class="gn-ticket-status grid grid-cols-2 sm:flex items-stretch gap-2 flex-wrap">
        <a href="{{ route('tickets.index', $pillBaseQuery) }}"
            aria-current="{{ !request()->filled('status') ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors {{ !request()->filled('status') ? 'gn-btn-primary' : 'gn-btn-secondary' }}">
            <span>Semua Tiket</span>
            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold tabular-nums {{ !request()->filled('status') ? 'bg-white/20 text-white' : 'gn-surface-alt' }}">{{ number_format($totalCount) }}</span>
        </a>

        <a href="{{ route('tickets.index', array_merge($pillBaseQuery, ['status' => 'pending'])) }}"
            aria-current="{{ request('status') === 'pending' ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors {{ request('status') === 'pending' ? 'gn-status-pending gn-border-current' : 'gn-btn-secondary' }}">
            <span class="w-2 h-2 rounded-full bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span>
            <span>Pending</span>
            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold tabular-nums gn-surface-alt">{{ number_format($pendingCount) }}</span>
        </a>

        <a href="{{ route('tickets.index', array_merge($pillBaseQuery, ['status' => 'process'])) }}"
            aria-current="{{ request('status') === 'process' ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors {{ request('status') === 'process' ? 'gn-status-process gn-border-current' : 'gn-btn-secondary' }}">
            <span class="w-2 h-2 rounded-full bg-amber-600 dark:bg-amber-400" aria-hidden="true"></span>
            <span>Dalam Proses</span>
            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold tabular-nums gn-surface-alt">{{ number_format($processCount) }}</span>
        </a>

        <a href="{{ route('tickets.index', array_merge($pillBaseQuery, ['status' => 'close'])) }}"
            aria-current="{{ request('status') === 'close' ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors {{ request('status') === 'close' ? 'gn-status-close gn-border-current' : 'gn-btn-secondary' }}">
            <span class="w-2 h-2 rounded-full bg-emerald-700 dark:bg-emerald-400" aria-hidden="true"></span>
            <span>Selesai</span>
            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold tabular-nums gn-surface-alt">{{ number_format($closeCount) }}</span>
        </a>
    </div>

    <div class="gn-surface p-3 sm:p-5">
        <form id="ticketFilterForm"
            action="{{ route('tickets.index') }}"
            method="GET"
            data-today="{{ now()->format('Y-m-d') }}"
            class="space-y-3 sm:space-y-4">
            <input type="hidden" name="period" id="ticketPeriodInput" value="{{ $activePeriod }}">

            <div>
                <label for="ticketFilterSearch" class="block text-xs font-semibold mb-1.5">Pencarian</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none"><i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i></span>
                    <input type="text" id="ticketFilterSearch" name="search" value="{{ request('search') }}" placeholder="No tiket, nama, layanan..."
                        class="w-full pl-8 pr-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>
            <button type="button" hidden data-mobile-toggle aria-controls="ticketAdvanced"
                aria-expanded="{{ $dateError ? 'true' : 'false' }}"
                class="sm:hidden gn-btn-secondary text-xs min-h-11 w-full">
                Filter lanjutan @if($advancedCount) ({{ $advancedCount }} aktif) @endif
                <i class="fa-solid fa-chevron-down ml-1" aria-hidden="true"></i>
            </button>
            <div id="ticketAdvanced" class="space-y-4">
            <div class="pb-4 border-b space-y-3" style="border-color: var(--gn-line);">
                <fieldset class="space-y-2">
                    <legend class="text-xs font-semibold flex items-center gap-2">
                        <i class="fa-regular fa-calendar" style="color: var(--gn-orange-ink);" aria-hidden="true"></i>
                        <span>Filter periode waktu</span>
                    </legend>
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Pilih jenis periode waktu">
                        @php
                            $periodOptions = [
                                '' => 'Semua waktu',
                                'day' => 'Harian / tanggal',
                                'week' => 'Mingguan',
                                'month' => 'Bulanan',
                                'range' => 'Rentang tanggal',
                            ];
                        @endphp
                        @foreach($periodOptions as $periodVal => $periodLabelText)
                        <button type="button"
                            data-period-btn
                            data-period="{{ $periodVal }}"
                            aria-pressed="{{ $activePeriod === $periodVal ? 'true' : 'false' }}"
                            class="period-segment-btn inline-flex items-center justify-center min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors {{ $activePeriod === $periodVal ? 'is-active' : '' }}">
                            {{ $periodLabelText }}
                        </button>
                        @endforeach
                    </div>
                </fieldset>

                <div data-period-panel="day" class="{{ $activePeriod === 'day' ? '' : 'hidden' }} gn-surface-alt p-3 sm:p-3.5">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="w-full sm:w-56">
                            <label for="ticketFilterDate" class="block text-xs font-semibold mb-1.5">Pilih tanggal</label>
                            <input type="date"
                                id="ticketFilterDate"
                                name="date"
                                value="{{ $dateInputs['date'] }}"
                                @disabled($activePeriod !== 'day')
                                class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-date-step="-1" aria-label="Hari sebelumnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 gn-btn-secondary text-xs">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </button>
                            <button type="button" data-date-preset="yesterday"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                Kemarin
                            </button>
                            <button type="button" data-date-preset="today"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                Hari ini
                            </button>
                            <button type="button" data-date-step="1" aria-label="Hari berikutnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 gn-btn-secondary text-xs">
                                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div data-period-panel="week" class="{{ $activePeriod === 'week' ? '' : 'hidden' }} gn-surface-alt p-3 sm:p-3.5 space-y-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="w-full sm:w-56">
                            <label for="ticketFilterWeekDate" class="block text-xs font-semibold mb-1.5">Tanggal acuan minggu</label>
                            <input type="date"
                                id="ticketFilterWeekDate"
                                name="week_date"
                                value="{{ $dateInputs['week_date'] }}"
                                @disabled($activePeriod !== 'week')
                                class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-week-step="-7" aria-label="Minggu sebelumnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 gn-btn-secondary text-xs">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </button>
                            <button type="button" data-week-preset="last"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                Minggu lalu
                            </button>
                            <button type="button" data-week-preset="current"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                Minggu ini
                            </button>
                            <button type="button" data-week-step="7" aria-label="Minggu berikutnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 gn-btn-secondary text-xs">
                                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <p id="ticketWeekRangePreview" aria-live="polite" class="text-xs gn-muted font-medium"></p>
                </div>

                <div data-period-panel="month" class="{{ $activePeriod === 'month' ? '' : 'hidden' }} gn-surface-alt p-3 sm:p-3.5">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="grid grid-cols-2 gap-2.5 w-full sm:w-auto">
                            <div class="sm:w-44">
                                <label for="ticketFilterMonth" class="block text-xs font-semibold mb-1.5">Bulan</label>
                                <select id="ticketFilterMonth"
                                    name="month"
                                    data-no-searchable
                                    @disabled($activePeriod !== 'month')
                                    class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-medium">
                                    @foreach($monthOptions as $mNum => $mName)
                                    <option value="{{ $mNum }}" {{ (int) $dateInputs['month'] === $mNum ? 'selected' : '' }}>{{ $mName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:w-28">
                                <label for="ticketFilterYear" class="block text-xs font-semibold mb-1.5">Tahun</label>
                                <select id="ticketFilterYear"
                                    name="year"
                                    data-no-searchable
                                    @disabled($activePeriod !== 'month')
                                    class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs font-medium">
                                    @foreach($availableYears as $yearOption)
                                    <option value="{{ $yearOption }}" {{ (int) $dateInputs['year'] === (int) $yearOption ? 'selected' : '' }}>{{ $yearOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-month-step="-1" aria-label="Bulan sebelumnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 gn-btn-secondary text-xs">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </button>
                            <button type="button" data-month-preset="last"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                Bulan lalu
                            </button>
                            <button type="button" data-month-preset="current"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                Bulan ini
                            </button>
                            <button type="button" data-month-step="1" aria-label="Bulan berikutnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 gn-btn-secondary text-xs">
                                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div data-period-panel="range" class="{{ $activePeriod === 'range' ? '' : 'hidden' }} gn-surface-alt p-3 sm:p-3.5">
                    <div class="flex flex-col lg:flex-row lg:items-end gap-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 flex-1">
                            <div>
                                <label for="ticketFilterDateFrom" class="block text-xs font-semibold mb-1.5">Dari tanggal</label>
                                <input type="date"
                                    id="ticketFilterDateFrom"
                                    name="date_from"
                                    value="{{ $dateInputs['date_from'] }}"
                                    @disabled($activePeriod !== 'range')
                                    class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                            </div>
                            <div>
                                <label for="ticketFilterDateTo" class="block text-xs font-semibold mb-1.5">Sampai tanggal</label>
                                <input type="date"
                                    id="ticketFilterDateTo"
                                    name="date_to"
                                    value="{{ $dateInputs['date_to'] }}"
                                    @disabled($activePeriod !== 'range')
                                    class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-range-preset="7" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                7 hari terakhir
                            </button>
                            <button type="button" data-range-preset="30" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 gn-btn-secondary text-xs">
                                30 hari terakhir
                            </button>
                        </div>
                    </div>
                </div>

                <div id="ticketDateErrorBox"
                    role="alert"
                    class="{{ $dateError ? '' : 'hidden' }} flex items-start gap-2.5 px-3.5 py-2.5 rounded-lg border gn-status-danger text-xs font-medium"
                    style="border-color: currentColor;">
                    <i class="fa-solid fa-circle-exclamation mt-0.5 shrink-0" aria-hidden="true"></i>
                    <span id="ticketDateErrorText">{{ $dateError }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div>
                    <label for="ticketFilterStatus" class="block text-xs font-semibold mb-1.5">Status tiket</label>
                    <select id="ticketFilterStatus" name="status" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                        <option value="">Semua Status</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="process" {{ request('status') === 'process' ? 'selected' : '' }}>Dalam Proses</option>
                        <option value="close" {{ request('status') === 'close' ? 'selected' : '' }}>Selesai</option>
                    </select>
                </div>

                @if($user->role !== 'technician')
                <div>
                    <label for="ticketFilterBilling" class="block text-xs font-semibold mb-1.5">Aplikasi billing Gayuh</label>
                    <select id="ticketFilterBilling" name="billing_instance_id" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                        <option value="">Semua Billing</option>
                        @foreach($tenants as $t)
                        <option value="{{ $t->id }}" {{ request('billing_instance_id') == $t->id ? 'selected' : '' }}>
                            {{ $t->tenant_code }} - {{ $t->name }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ticketFilterTechnician" class="block text-xs font-semibold mb-1.5">Teknisi penanggung jawab</label>
                    <select id="ticketFilterTechnician" name="technician_id" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                        <option value="">Semua Teknisi</option>
                        @foreach($technicians as $tech)
                        <option value="{{ $tech->id }}" {{ request('technician_id') == $tech->id ? 'selected' : '' }}>
                            {{ $tech->name }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ticketFilterGroup" class="block text-xs font-semibold mb-1.5">Grup teknisi</label>
                    <select id="ticketFilterGroup" name="technician_group_id" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                        <option value="">Semua Grup</option>
                        @foreach($technicianGroups as $tg)
                        <option value="{{ $tg->id }}" {{ request('technician_group_id') == $tg->id ? 'selected' : '' }}>
                            {{ $tg->name }} ({{ $tg->code }})
                        </option>
                        @endforeach
                    </select>
                </div>
                @endif
            </div>
            </div>

            <div class="flex flex-wrap items-stretch sm:items-center justify-between sm:justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <a href="{{ route('tickets.index') }}" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 sm:px-4 py-2 text-xs gn-btn-secondary">
                    Reset
                </a>
                <button type="submit" data-loading-text="Memuat tiket..." class="inline-flex items-center justify-center gap-1.5 min-h-[44px] sm:min-h-[40px] px-3 sm:px-5 py-2 text-xs gn-btn-primary">
                    <i class="fa-solid fa-filter text-[11px]" aria-hidden="true"></i>
                    <span>Terapkan<span class="hidden sm:inline"> Filter</span></span>
                </button>
            </div>
        </form>
    </div>

    <div class="gn-surface gn-ticket-list overflow-hidden">
        <div class="p-4 sm:p-5 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="border-color: var(--gn-line);">
            <div class="space-y-1">
                <h2 class="font-bold text-sm sm:text-base">Daftar Tiket Gangguan</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs gn-muted tabular-nums">Menampilkan {{ $tickets->count() }} dari total {{ number_format($tickets->total()) }} tiket</span>
                    @if($isDateActive && $dateLabel)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-xs font-semibold" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink); border-color: var(--gn-navy-ink);">
                        <i class="fa-regular fa-calendar text-[11px]" aria-hidden="true"></i>
                        <span>Periode: {{ $dateLabel }}</span>
                        <a href="{{ route('tickets.index', $clearDateQuery) }}"
                            aria-label="Hapus filter periode"
                            class="inline-flex items-center justify-center w-5 h-5 rounded hover:opacity-80">
                            <i class="fa-solid fa-xmark text-[11px]" aria-hidden="true"></i>
                        </a>
                    </span>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs gn-muted hidden sm:inline">Ekspor:</span>
                <a href="{{ route('tickets.export.csv', request()->query()) }}"
                    class="inline-flex items-center gap-1.5 min-h-11 sm:min-h-[36px] px-3 py-1.5 text-xs gn-btn-secondary">
                    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>
                    <span>CSV</span>
                </a>
                <a href="{{ route('tickets.export.excel', request()->query()) }}"
                    class="inline-flex items-center gap-1.5 min-h-11 sm:min-h-[36px] px-3 py-1.5 text-xs gn-btn-secondary">
                    <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                    <span>Excel</span>
                </a>
                <a href="{{ route('tickets.export.pdf', request()->query()) }}"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 min-h-11 sm:min-h-[36px] px-3 py-1.5 text-xs gn-btn-secondary">
                    <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                    <span>PDF</span>
                </a>
            </div>
        </div>

        <div class="gn-ticket-cards divide-y" style="border-color: var(--gn-line);">
            @forelse($tickets as $ticket)
            <div class="p-4 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <a href="{{ route('tickets.show', $ticket->id) }}" class="inline-flex items-center min-h-11 font-mono font-bold text-xs underline" style="color: var(--gn-navy-ink);">
                        {{ $ticket->ticket_number }}
                    </a>
                    @if($ticket->status === 'pending')
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Pending</span>
                    @elseif($ticket->status === 'process')
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-process">Dalam Proses</span>
                    @elseif($ticket->status === 'close')
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Selesai</span>
                    @else
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold gn-surface-alt">{{ ucfirst($ticket->status) }}</span>
                    @endif
                </div>

                <div>
                    <div class="font-bold text-sm">{{ $ticket->customer_name }}</div>
                    <div class="text-xs gn-muted font-mono mt-0.5">ID: {{ $ticket->no_services ?? '-' }} | {{ $ticket->billingInstance->tenant_code ?? '-' }}</div>
                </div>

                <div class="gn-surface-alt p-2.5 text-xs">
                    <div class="font-semibold">{{ $ticket->category_name ?? 'Gangguan Umum' }}</div>
                    <div class="gn-muted line-clamp-2 mt-0.5">{{ $ticket->problem_description }}</div>
                </div>

                <div class="flex items-center justify-between gap-2 text-xs pt-1">
                    <div class="gn-muted truncate">
                        <span>{{ $ticket->assignedTechnician->name ?? 'Belum ditugaskan' }}</span>
                        <span class="block text-[11px] tabular-nums">{{ $ticket->created_at->format('d M Y, H:i') }}</span>
                    </div>
                    <a href="{{ route('tickets.show', $ticket->id) }}" class="inline-flex items-center justify-center min-h-11 px-3.5 py-1.5 text-xs gn-btn-secondary shrink-0">
                        Detail
                    </a>
                </div>
            </div>
            @empty
            <div class="text-center py-8 px-4 space-y-2.5">
                <p class="font-semibold text-sm">
                    @if($isDateActive && $dateLabel)
                    Tidak ada tiket pada {{ $dateLabel }}.
                    @elseif($hasAnyFilter)
                    Tidak ada tiket yang cocok dengan filter aktif.
                    @else
                    Belum ada tiket gangguan yang tercatat.
                    @endif
                </p>
                <p class="text-xs gn-muted">
                    @if($hasAnyFilter)
                    Ubah periode waktu atau reset filter untuk melihat daftar tiket lainnya.
                    @else
                    Tiket baru akan muncul di sini setelah dibuat atau disinkronkan dari billing.
                    @endif
                </p>
                @if($hasAnyFilter)
                <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                    @if($isDateActive)
                    <a href="{{ route('tickets.index', $clearDateQuery) }}" class="inline-flex items-center justify-center min-h-[44px] px-3.5 py-2 text-xs gn-btn-primary">
                        Tampilkan semua waktu
                    </a>
                    @endif
                    <a href="{{ route('tickets.index') }}" class="inline-flex items-center justify-center min-h-[44px] px-3.5 py-2 text-xs gn-btn-secondary">
                        Reset semua filter
                    </a>
                </div>
                @endif
            </div>
            @endforelse
        </div>

        <div class="gn-ticket-table">
            <table class="w-full table-fixed text-left text-xs">
                <thead class="border-b text-xs font-semibold gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                    <tr>
                        <th class="py-3 w-[16%]">No. Tiket</th>
                        <th class="py-3 w-[13%]">Status</th>
                        <th class="py-3 w-[16%]">Pelanggan</th>
                        <th class="py-3 w-[10%]">Billing</th>
                        <th class="py-3">Kategori & Masalah</th>
                        <th class="py-3 w-[13%]">Teknisi</th>
                        <th class="py-3 w-[11%]">Tanggal</th>
                        <th class="py-3 w-[9%] text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($tickets as $ticket)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        <td class="py-3.5 px-4 font-mono font-bold">
                            <a href="{{ route('tickets.show', $ticket->id) }}" class="hover:underline" style="color: var(--gn-navy-ink);">
                                {{ $ticket->ticket_number }}
                            </a>
                        </td>
                        <td class="py-3.5 px-4">
                            @if($ticket->status === 'pending')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Pending</span>
                            @elseif($ticket->status === 'process')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-process">Dalam Proses</span>
                            @elseif($ticket->status === 'close')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Selesai</span>
                            @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-surface-alt">{{ ucfirst($ticket->status) }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-semibold">{{ $ticket->customer_name }}</div>
                            <div class="text-[11px] gn-muted font-mono">ID: {{ $ticket->no_services ?? '-' }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold gn-surface-alt">
                                {{ $ticket->billingInstance->tenant_code ?? '-' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-semibold">{{ $ticket->category_name ?? 'Gangguan Umum' }}</div>
                            <div class="text-[11px] gn-muted line-clamp-2">{{ $ticket->problem_description }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            @if($ticket->assignedTechnician)
                            <div class="font-medium">{{ $ticket->assignedTechnician->name }}</div>
                            @php $tGroup = $ticket->technicianGroup ?? $ticket->assignedTechnician->technicianGroup; @endphp
                            @if($tGroup)
                            <div class="text-[11px] gn-muted font-mono mt-0.5">{{ $tGroup->name }}</div>
                            @endif
                            @elseif($ticket->technicianGroup)
                            <div class="font-medium">{{ $ticket->technicianGroup->name }}</div>
                            <div class="text-[11px] gn-muted">Belum ada personil</div>
                            @else
                            <span class="gn-muted">Belum ditugaskan</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 gn-muted tabular-nums">
                            {{ $ticket->created_at->format('d M Y, H:i') }}
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <a href="{{ route('tickets.show', $ticket->id) }}" class="inline-flex items-center justify-center px-3 py-1.5 text-xs gn-btn-secondary">
                                Detail
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-12 px-4 whitespace-normal">
                            <p class="font-semibold text-sm">
                                @if($isDateActive && $dateLabel)
                                Tidak ada tiket pada {{ $dateLabel }}.
                                @elseif($hasAnyFilter)
                                Tidak ada tiket yang cocok dengan filter aktif.
                                @else
                                Belum ada tiket gangguan yang tercatat.
                                @endif
                            </p>
                            <p class="text-xs gn-muted mt-1">
                                @if($hasAnyFilter)
                                Ubah periode waktu atau reset filter untuk melihat daftar tiket lainnya.
                                @else
                                Tiket baru akan muncul di sini setelah dibuat atau disinkronkan dari billing.
                                @endif
                            </p>
                            @if($hasAnyFilter)
                            <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
                                @if($isDateActive)
                                <a href="{{ route('tickets.index', $clearDateQuery) }}" class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 text-xs gn-btn-primary">
                                    Tampilkan semua waktu
                                </a>
                                @endif
                                <a href="{{ route('tickets.index') }}" class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                                    Reset semua filter
                                </a>
                            </div>
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($tickets->hasPages())
        <div class="p-4 border-t" style="border-color: var(--gn-line);">
            {{ $tickets->links() }}
        </div>
        @endif
    </div>
</div>

@include('tickets.partials.create-modal')
@endsection
