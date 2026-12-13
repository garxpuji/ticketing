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
@endphp
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-slate-900 p-5 sm:p-6 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm relative overflow-hidden transition-colors">
        <div class="absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r from-emerald-600 via-teal-600 to-transparent"></div>
        <div>
            <p class="text-xs font-semibold text-emerald-800 dark:text-emerald-300 mb-1">
                @if($user->role === 'technician')
                Daftar penugasan teknisi
                @else
                Pusat manajemen tiket
                @endif
            </p>
            <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight flex items-center gap-2.5">
                <i class="fa-solid fa-list-check text-emerald-700 dark:text-emerald-400 text-lg" aria-hidden="true"></i>
                <span>Direktori Tiket Gangguan</span>
            </h1>
            <p class="text-slate-600 dark:text-slate-300 text-xs sm:text-sm mt-1">
                @if($user->role === 'technician')
                Menampilkan tiket gangguan yang ditugaskan kepada Anda ({{ $user->name }}).
                @else
                Monitoring, penugasan teknisi, dan penyelesaian tiket gangguan dari seluruh server billing Gayuh.
                @endif
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap sm:flex-nowrap">
            <a href="{{ route('dashboard') }}"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 dark:bg-slate-800 dark:hover:bg-slate-700 dark:active:bg-slate-600 dark:text-slate-100 font-semibold text-xs sm:text-sm rounded-xl transition-colors border border-slate-500/50 dark:border-slate-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-900">
                <i class="fa-solid fa-chart-pie text-xs" aria-hidden="true"></i>
                <span>Dashboard & Statistik</span>
            </a>

            @if(in_array($user->role, ['admin', 'operator']))
            <button type="button" onclick="document.getElementById('createTicketModal').classList.remove('hidden')"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-semibold text-xs sm:text-sm rounded-xl shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-900">
                <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                <span>Tambah Tiket Baru</span>
            </button>
            @endif
        </div>
    </div>

    <div class="flex items-center gap-2 flex-wrap">
        <a href="{{ route('tickets.index', $pillBaseQuery) }}"
            aria-current="{{ !request()->filled('status') ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-950 {{ !request()->filled('status') ? 'bg-emerald-50 dark:bg-emerald-950 border-2 border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-200 shadow-xs' : 'bg-white dark:bg-slate-900 border border-slate-500/60 dark:border-slate-500 text-slate-700 dark:text-slate-200 hover:border-emerald-700 dark:hover:border-emerald-400 hover:text-emerald-800 dark:hover:text-emerald-200 active:bg-slate-100 dark:active:bg-slate-800' }}">
            <i class="fa-solid fa-ticket text-xs" aria-hidden="true"></i>
            <span>Semua Tiket</span>
            <span class="px-1.5 py-0.5 {{ !request()->filled('status') ? 'bg-emerald-100 dark:bg-emerald-900 text-emerald-900 dark:text-emerald-100' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }} rounded-md text-[11px] font-bold">{{ number_format($totalCount) }}</span>
        </a>

        <a href="{{ route('tickets.index', array_merge($pillBaseQuery, ['status' => 'pending'])) }}"
            aria-current="{{ request('status') === 'pending' ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-950 {{ request('status') === 'pending' ? 'bg-sky-50 dark:bg-sky-950 border-2 border-sky-700 dark:border-sky-400 text-sky-900 dark:text-sky-200 shadow-xs' : 'bg-white dark:bg-slate-900 border border-slate-500/60 dark:border-slate-500 text-slate-700 dark:text-slate-200 hover:border-sky-700 dark:hover:border-sky-400 hover:text-sky-800 dark:hover:text-sky-200 active:bg-slate-100 dark:active:bg-slate-800' }}">
            <span class="w-2 h-2 rounded-full bg-sky-600 dark:bg-sky-400" aria-hidden="true"></span>
            <span>Pending</span>
            <span class="px-1.5 py-0.5 {{ request('status') === 'pending' ? 'bg-sky-100 dark:bg-sky-900 text-sky-900 dark:text-sky-100' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }} rounded-md text-[11px] font-bold">{{ number_format($pendingCount) }}</span>
        </a>

        <a href="{{ route('tickets.index', array_merge($pillBaseQuery, ['status' => 'process'])) }}"
            aria-current="{{ request('status') === 'process' ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-950 {{ request('status') === 'process' ? 'bg-amber-50 dark:bg-amber-950 border-2 border-amber-700 dark:border-amber-400 text-amber-900 dark:text-amber-200 shadow-xs' : 'bg-white dark:bg-slate-900 border border-slate-500/60 dark:border-slate-500 text-slate-700 dark:text-slate-200 hover:border-amber-700 dark:hover:border-amber-400 hover:text-amber-800 dark:hover:text-amber-200 active:bg-slate-100 dark:active:bg-slate-800' }}">
            <span class="w-2 h-2 rounded-full bg-amber-600 dark:bg-amber-400" aria-hidden="true"></span>
            <span>Dalam Proses</span>
            <span class="px-1.5 py-0.5 {{ request('status') === 'process' ? 'bg-amber-100 dark:bg-amber-900 text-amber-900 dark:text-amber-100' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }} rounded-md text-[11px] font-bold">{{ number_format($processCount) }}</span>
        </a>

        <a href="{{ route('tickets.index', array_merge($pillBaseQuery, ['status' => 'close'])) }}"
            aria-current="{{ request('status') === 'close' ? 'page' : 'false' }}"
            class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-950 {{ request('status') === 'close' ? 'bg-emerald-50 dark:bg-emerald-950 border-2 border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-200 shadow-xs' : 'bg-white dark:bg-slate-900 border border-slate-500/60 dark:border-slate-500 text-slate-700 dark:text-slate-200 hover:border-emerald-700 dark:hover:border-emerald-400 hover:text-emerald-800 dark:hover:text-emerald-200 active:bg-slate-100 dark:active:bg-slate-800' }}">
            <span class="w-2 h-2 rounded-full bg-emerald-700 dark:bg-emerald-400" aria-hidden="true"></span>
            <span>Selesai</span>
            <span class="px-1.5 py-0.5 {{ request('status') === 'close' ? 'bg-emerald-100 dark:bg-emerald-900 text-emerald-900 dark:text-emerald-100' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }} rounded-md text-[11px] font-bold">{{ number_format($closeCount) }}</span>
        </a>
    </div>

    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 sm:p-5 rounded-2xl shadow-sm transition-colors">
        <form id="ticketFilterForm"
            action="{{ route('tickets.index') }}"
            method="GET"
            data-today="{{ now()->format('Y-m-d') }}"
            class="space-y-4">
            <input type="hidden" name="period" id="ticketPeriodInput" value="{{ $activePeriod }}">

            <div class="pb-4 border-b border-slate-200/80 dark:border-slate-800 space-y-3">
                <fieldset class="space-y-2">
                    <legend class="text-xs font-semibold text-slate-700 dark:text-slate-300 flex items-center gap-2">
                        <i class="fa-regular fa-calendar text-emerald-700 dark:text-emerald-400" aria-hidden="true"></i>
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
                            class="period-segment-btn inline-flex items-center justify-center min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-900 {{ $activePeriod === $periodVal ? 'is-active' : '' }}">
                            {{ $periodLabelText }}
                        </button>
                        @endforeach
                    </div>
                </fieldset>

                <div data-period-panel="day" class="{{ $activePeriod === 'day' ? '' : 'hidden' }} bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 sm:p-3.5">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="w-full sm:w-56">
                            <label for="ticketFilterDate" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Pilih tanggal</label>
                            <input type="date"
                                id="ticketFilterDate"
                                name="date"
                                value="{{ $dateInputs['date'] }}"
                                @disabled($activePeriod !== 'day')
                                class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-500 rounded-xl text-xs text-slate-900 dark:text-slate-100 min-h-[44px] sm:min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400">
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-date-step="-1" aria-label="Hari sebelumnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-700 dark:text-slate-200 border border-slate-500 rounded-lg text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </button>
                            <button type="button" data-date-preset="yesterday"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                Kemarin
                            </button>
                            <button type="button" data-date-preset="today"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                Hari ini
                            </button>
                            <button type="button" data-date-step="1" aria-label="Hari berikutnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-700 dark:text-slate-200 border border-slate-500 rounded-lg text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div data-period-panel="week" class="{{ $activePeriod === 'week' ? '' : 'hidden' }} bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 sm:p-3.5 space-y-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="w-full sm:w-56">
                            <label for="ticketFilterWeekDate" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Tanggal acuan minggu</label>
                            <input type="date"
                                id="ticketFilterWeekDate"
                                name="week_date"
                                value="{{ $dateInputs['week_date'] }}"
                                @disabled($activePeriod !== 'week')
                                class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-500 rounded-xl text-xs text-slate-900 dark:text-slate-100 min-h-[44px] sm:min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400">
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-week-step="-7" aria-label="Minggu sebelumnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-700 dark:text-slate-200 border border-slate-500 rounded-lg text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </button>
                            <button type="button" data-week-preset="last"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                Minggu lalu
                            </button>
                            <button type="button" data-week-preset="current"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                Minggu ini
                            </button>
                            <button type="button" data-week-step="7" aria-label="Minggu berikutnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-700 dark:text-slate-200 border border-slate-500 rounded-lg text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <p id="ticketWeekRangePreview" aria-live="polite" class="text-xs text-slate-600 dark:text-slate-300 font-medium"></p>
                </div>

                <div data-period-panel="month" class="{{ $activePeriod === 'month' ? '' : 'hidden' }} bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 sm:p-3.5">
                    <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                        <div class="grid grid-cols-2 gap-2.5 w-full sm:w-auto">
                            <div class="sm:w-44">
                                <label for="ticketFilterMonth" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Bulan</label>
                                <select id="ticketFilterMonth"
                                    name="month"
                                    data-no-searchable
                                    @disabled($activePeriod !== 'month')
                                    class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-500 rounded-xl text-xs font-medium text-slate-900 dark:text-slate-100 min-h-[44px] sm:min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400">
                                    @foreach($monthOptions as $mNum => $mName)
                                    <option value="{{ $mNum }}" {{ (int) $dateInputs['month'] === $mNum ? 'selected' : '' }}>
                                        {{ $mName }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:w-28">
                                <label for="ticketFilterYear" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Tahun</label>
                                <select id="ticketFilterYear"
                                    name="year"
                                    data-no-searchable
                                    @disabled($activePeriod !== 'month')
                                    class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-500 rounded-xl text-xs font-medium text-slate-900 dark:text-slate-100 min-h-[44px] sm:min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400">
                                    @foreach($availableYears as $yearOption)
                                    <option value="{{ $yearOption }}" {{ (int) $dateInputs['year'] === (int) $yearOption ? 'selected' : '' }}>
                                        {{ $yearOption }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-month-step="-1" aria-label="Bulan sebelumnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-700 dark:text-slate-200 border border-slate-500 rounded-lg text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                            </button>
                            <button type="button" data-month-preset="last"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                Bulan lalu
                            </button>
                            <button type="button" data-month-preset="current"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                Bulan ini
                            </button>
                            <button type="button" data-month-step="1" aria-label="Bulan berikutnya"
                                class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] sm:min-h-[40px] sm:min-w-[40px] px-2.5 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-700 dark:text-slate-200 border border-slate-500 rounded-lg text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div data-period-panel="range" class="{{ $activePeriod === 'range' ? '' : 'hidden' }} bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 sm:p-3.5">
                    <div class="flex flex-col lg:flex-row lg:items-end gap-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 flex-1">
                            <div>
                                <label for="ticketFilterDateFrom" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Dari tanggal</label>
                                <input type="date"
                                    id="ticketFilterDateFrom"
                                    name="date_from"
                                    value="{{ $dateInputs['date_from'] }}"
                                    @disabled($activePeriod !== 'range')
                                    class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-500 rounded-xl text-xs text-slate-900 dark:text-slate-100 min-h-[44px] sm:min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400">
                            </div>
                            <div>
                                <label for="ticketFilterDateTo" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Sampai tanggal</label>
                                <input type="date"
                                    id="ticketFilterDateTo"
                                    name="date_to"
                                    value="{{ $dateInputs['date_to'] }}"
                                    @disabled($activePeriod !== 'range')
                                    class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-500 rounded-xl text-xs text-slate-900 dark:text-slate-100 min-h-[44px] sm:min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400">
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" data-range-preset="7"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                7 hari terakhir
                            </button>
                            <button type="button" data-range-preset="30"
                                class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3 bg-white hover:bg-slate-100 active:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-700 dark:active:bg-slate-600 text-slate-800 dark:text-slate-100 border border-slate-500 rounded-lg text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                30 hari terakhir
                            </button>
                        </div>
                    </div>
                </div>

                <div id="ticketDateErrorBox"
                    role="alert"
                    class="{{ $dateError ? '' : 'hidden' }} flex items-start gap-2.5 px-3.5 py-2.5 rounded-xl bg-rose-50 dark:bg-rose-950 border border-rose-700 dark:border-rose-400 text-rose-800 dark:text-rose-200 text-xs font-medium">
                    <i class="fa-solid fa-circle-exclamation mt-0.5 shrink-0" aria-hidden="true"></i>
                    <span id="ticketDateErrorText">{{ $dateError }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div>
                    <label for="ticketFilterSearch" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Pencarian</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-600 dark:text-slate-300 pointer-events-none"><i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i></span>
                        <input type="text" id="ticketFilterSearch" name="search" value="{{ request('search') }}" placeholder="No tiket, nama, layanan..."
                            class="w-full pl-8 pr-3 py-2 bg-slate-50 dark:bg-slate-800/80 border border-slate-500/70 dark:border-slate-500 rounded-xl text-xs text-slate-900 dark:text-white placeholder-slate-500 dark:placeholder-slate-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400 focus:bg-white dark:focus:bg-slate-900 min-h-[44px] sm:min-h-[40px] transition-colors">
                    </div>
                </div>

                <div>
                    <label for="ticketFilterStatus" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Status tiket</label>
                    <select id="ticketFilterStatus" name="status" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/80 border border-slate-500/70 dark:border-slate-500 rounded-xl text-xs text-slate-900 dark:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400 focus:bg-white dark:focus:bg-slate-900 min-h-[44px] sm:min-h-[40px] transition-colors">
                        <option value="">Semua Status</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="process" {{ request('status') === 'process' ? 'selected' : '' }}>Dalam Proses</option>
                        <option value="close" {{ request('status') === 'close' ? 'selected' : '' }}>Selesai (Close)</option>
                    </select>
                </div>

                @if($user->role !== 'technician')
                <div>
                    <label for="ticketFilterBilling" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Aplikasi billing Gayuh</label>
                    <select id="ticketFilterBilling" name="billing_instance_id" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/80 border border-slate-500/70 dark:border-slate-500 rounded-xl text-xs text-slate-900 dark:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400 focus:bg-white dark:focus:bg-slate-900 min-h-[44px] sm:min-h-[40px] transition-colors">
                        <option value="">Semua Billing</option>
                        @foreach($tenants as $t)
                        <option value="{{ $t->id }}" {{ request('billing_instance_id') == $t->id ? 'selected' : '' }}>
                            {{ $t->tenant_code }} - {{ $t->name }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ticketFilterTechnician" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Teknisi penanggung jawab</label>
                    <select id="ticketFilterTechnician" name="technician_id" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/80 border border-slate-500/70 dark:border-slate-500 rounded-xl text-xs text-slate-900 dark:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400 focus:bg-white dark:focus:bg-slate-900 min-h-[44px] sm:min-h-[40px] transition-colors">
                        <option value="">Semua Teknisi</option>
                        @foreach($technicians as $tech)
                        <option value="{{ $tech->id }}" {{ request('technician_id') == $tech->id ? 'selected' : '' }}>
                            {{ $tech->name }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ticketFilterGroup" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Grup teknisi</label>
                    <select id="ticketFilterGroup" name="technician_group_id" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/80 border border-slate-500/70 dark:border-slate-500 rounded-xl text-xs text-slate-900 dark:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:border-emerald-700 dark:focus-visible:border-emerald-400 focus:bg-white dark:focus:bg-slate-900 min-h-[44px] sm:min-h-[40px] transition-colors">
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

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-3 border-t border-slate-200/80 dark:border-slate-800">
                <a href="{{ route('tickets.index') }}"
                    class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-4 py-2 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 dark:bg-slate-800 dark:hover:bg-slate-700 dark:active:bg-slate-600 dark:text-slate-100 border border-slate-500/50 dark:border-slate-500 text-xs font-semibold rounded-xl transition-colors text-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-900">
                    Reset
                </a>
                <button type="submit"
                    data-loading-text="Memuat tiket..."
                    class="inline-flex items-center justify-center gap-1.5 min-h-[44px] sm:min-h-[40px] px-5 py-2 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-semibold rounded-xl shadow-xs transition-colors text-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-slate-900">
                    <i class="fa-solid fa-filter text-[11px]" aria-hidden="true"></i>
                    <span>Terapkan Filter</span>
                </button>
            </div>
        </form>
    </div>

    <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden transition-colors">
        <div class="p-4 sm:p-5 border-b border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h2 class="font-bold text-slate-900 dark:text-white flex items-center gap-2 text-sm sm:text-base">
                    <i class="fa-solid fa-list-check text-emerald-700 dark:text-emerald-400" aria-hidden="true"></i>
                    <span>Daftar Tiket Gangguan</span>
                </h2>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs text-slate-600 dark:text-slate-300">Menampilkan {{ $tickets->count() }} dari total {{ number_format($tickets->total()) }} tiket</span>
                    @if($isDateActive && $dateLabel)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950 border border-emerald-700 dark:border-emerald-400 text-emerald-800 dark:text-emerald-200 text-xs font-semibold">
                        <i class="fa-regular fa-calendar text-[11px]" aria-hidden="true"></i>
                        <span>Periode: {{ $dateLabel }}</span>
                        <a href="{{ route('tickets.index', $clearDateQuery) }}"
                            aria-label="Hapus filter periode"
                            class="inline-flex items-center justify-center w-5 h-5 rounded-md hover:bg-emerald-200/80 dark:hover:bg-emerald-900 text-emerald-900 dark:text-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                            <i class="fa-solid fa-xmark text-[11px]" aria-hidden="true"></i>
                        </a>
                    </span>
                    @endif
                </div>
            </div>

            <!-- Export Buttons -->
            <div class="flex items-center gap-2">
                <span class="text-xs text-slate-400 hidden sm:inline mr-1"><i class="fa-solid fa-file-export mr-1"></i>Ekspor:</span>
                <a href="{{ route('tickets.export.csv', request()->query()) }}"
                    title="Ekspor ke CSV"
                    class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 text-xs font-semibold flex items-center gap-1.5 transition-all">
                    <i class="fa-solid fa-file-csv text-emerald-600 dark:text-emerald-400"></i>
                    <span>CSV</span>
                </a>
                <a href="{{ route('tickets.export.excel', request()->query()) }}"
                    title="Ekspor ke Excel"
                    class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/60 dark:text-emerald-300 text-xs font-semibold flex items-center gap-1.5 transition-all">
                    <i class="fa-solid fa-file-excel text-emerald-600 dark:text-emerald-400"></i>
                    <span>Excel</span>
                </a>
                <a href="{{ route('tickets.export.pdf', request()->query()) }}"
                    target="_blank"
                    title="Ekspor ke PDF"
                    class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-950/40 dark:hover:bg-rose-900/60 dark:text-rose-300 text-xs font-semibold flex items-center gap-1.5 transition-all">
                    <i class="fa-solid fa-file-pdf text-rose-600 dark:text-rose-400"></i>
                    <span>PDF</span>
                </a>
            </div>
        </div>

        <!-- Mobile Card View (< md screens) -->
        <div class="block md:hidden divide-y divide-slate-100 dark:divide-slate-800/60">
            @forelse($tickets as $ticket)
            <div class="p-4 space-y-2.5 hover:bg-slate-50/50 dark:hover:bg-slate-800/40 transition-colors">
                <div class="flex items-center justify-between gap-2">
                    <a href="{{ route('tickets.show', $ticket->id) }}" class="font-mono font-bold text-xs text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                        <i class="fa-solid fa-ticket text-[10px]"></i>
                        <span>{{ $ticket->ticket_number }}</span>
                    </a>
                    @if($ticket->status === 'pending')
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200 dark:border-sky-800/40">
                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span> Pending
                    </span>
                    @elseif($ticket->status === 'process')
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-200 dark:border-amber-800/40">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Diproses
                    </span>
                    @elseif($ticket->status === 'close')
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/40">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Selesai
                    </span>
                    @else
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                        {{ ucfirst($ticket->status) }}
                    </span>
                    @endif
                </div>

                <div>
                    <div class="font-bold text-slate-900 dark:text-white text-xs">{{ $ticket->customer_name }}</div>
                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">ID: {{ $ticket->no_services ?? '-' }} &bull; {{ $ticket->billingInstance->name ?? '-' }}</div>
                </div>

                <div class="bg-slate-50 dark:bg-slate-800/60 p-2.5 rounded-xl border border-slate-100 dark:border-slate-800 text-xs">
                    <div class="font-semibold text-slate-700 dark:text-slate-300 text-[11px]">{{ $ticket->category_name ?? 'Gangguan Umum' }}</div>
                    <div class="text-slate-500 dark:text-slate-400 text-[11px] line-clamp-2 mt-0.5">{{ $ticket->problem_description }}</div>
                </div>

                <div class="flex items-center justify-between text-[11px] pt-1 text-slate-400">
                    <div class="flex items-center gap-1.5">
                        <i class="fa-solid fa-user-gear text-emerald-500 text-[10px]"></i>
                        <span>{{ $ticket->assignedTechnician->name ?? 'Belum ditugaskan' }}</span>
                    </div>
                    <a href="{{ route('tickets.show', $ticket->id) }}" class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-semibold px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 transition-colors">
                        <span>Detail</span>
                        <i class="fa-solid fa-arrow-right text-[9px]"></i>
                    </a>
                </div>
            </div>
            @empty
            <div class="text-center py-8 px-4 space-y-2.5">
                <p class="font-semibold text-xs text-slate-800 dark:text-slate-100">
                    @if($isDateActive && $dateLabel)
                    Tidak ada tiket pada {{ $dateLabel }}.
                    @elseif($hasAnyFilter)
                    Tidak ada tiket yang cocok dengan filter aktif.
                    @else
                    Belum ada tiket gangguan yang tercatat.
                    @endif
                </p>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    @if($hasAnyFilter)
                    Ubah periode waktu atau reset filter untuk melihat daftar tiket lainnya.
                    @else
                    Tiket baru akan muncul di sini setelah dibuat atau disinkronkan dari billing.
                    @endif
                </p>
                @if($hasAnyFilter)
                <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                    @if($isDateActive)
                    <a href="{{ route('tickets.index', $clearDateQuery) }}"
                        class="inline-flex items-center justify-center min-h-[44px] px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                        Tampilkan semua waktu
                    </a>
                    @endif
                    <a href="{{ route('tickets.index') }}"
                        class="inline-flex items-center justify-center min-h-[44px] px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 border border-slate-500/60 dark:border-slate-500 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                        Reset semua filter
                    </a>
                </div>
                @endif
            </div>
            @endforelse
        </div>

        <!-- Desktop Table View (>= md screens) -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead class="bg-slate-50/75 dark:bg-slate-800/40 text-slate-400 dark:text-slate-500 font-bold uppercase tracking-wider text-[10px] border-b border-slate-100 dark:border-slate-800">
                    <tr>
                        <th class="py-3 px-4">No. Tiket</th>
                        <th class="py-3 px-4">Pelanggan</th>
                        <th class="py-3 px-4">Billing Gayuh</th>
                        <th class="py-3 px-4">Kategori & Masalah</th>
                        <th class="py-3 px-4">Teknisi</th>
                        <th class="py-3 px-4">Tanggal</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse($tickets as $ticket)
                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/50 transition-colors">
                        <td class="py-3.5 px-4 font-mono font-bold text-slate-900 dark:text-white">
                            <a href="{{ route('tickets.show', $ticket->id) }}" class="hover:text-emerald-600 dark:hover:text-emerald-400 flex items-center gap-1.5">
                                {{ $ticket->ticket_number }}
                            </a>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $ticket->customer_name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">ID: {{ $ticket->no_services ?? '-' }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                {{ $ticket->billingInstance->tenant_code ?? '-' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 max-w-xs truncate">
                            <div class="font-semibold text-slate-700 dark:text-slate-300">{{ $ticket->category_name ?? 'Gangguan Umum' }}</div>
                            <div class="text-[11px] text-slate-400 truncate">{{ $ticket->problem_description }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            @if($ticket->assignedTechnician)
                            <div class="flex items-center gap-1.5 text-slate-700 dark:text-slate-300">
                                <i class="fa-solid fa-user-gear text-emerald-500 text-[10px]"></i>
                                <span class="font-medium">{{ $ticket->assignedTechnician->name }}</span>
                            </div>
                            @php $tGroup = $ticket->technicianGroup ?? $ticket->assignedTechnician->technicianGroup; @endphp
                            @if($tGroup)
                            <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono mt-0.5 flex items-center gap-1">
                                <i class="fa-solid fa-users text-slate-400 text-[9px]"></i> {{ $tGroup->name }}
                            </div>
                            @endif
                            @elseif($ticket->technicianGroup)
                            <div class="flex items-center gap-1.5 text-slate-700 dark:text-slate-300">
                                <i class="fa-solid fa-users text-sky-500 text-[10px]"></i>
                                <span class="font-medium">{{ $ticket->technicianGroup->name }}</span>
                            </div>
                            <div class="text-[10px] text-slate-400 italic">Belum ada personil</div>
                            @else
                            <span class="text-slate-400 italic">Belum ditugaskan</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">
                            {{ $ticket->created_at->format('d M Y, H:i') }}
                        </td>
                        <td class="py-3.5 px-4">
                            @if($ticket->status === 'pending')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200 dark:border-sky-800/40">
                                <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span> Pending
                            </span>
                            @elseif($ticket->status === 'process')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-200 dark:border-amber-800/40">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Diproses
                            </span>
                            @elseif($ticket->status === 'close')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/40">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Selesai
                            </span>
                            @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                                {{ ucfirst($ticket->status) }}
                            </span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <a href="{{ route('tickets.show', $ticket->id) }}"
                                class="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-emerald-600 hover:text-emerald-700 dark:text-emerald-400 dark:hover:text-emerald-300 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/60 font-semibold transition-all">
                                <span>Detail</span>
                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-12 px-4 whitespace-normal">
                            <div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center mx-auto mb-2.5 text-slate-600 dark:text-slate-300">
                                <i class="fa-solid fa-inbox text-lg" aria-hidden="true"></i>
                            </div>
                            <p class="font-semibold text-sm text-slate-800 dark:text-slate-100">
                                @if($isDateActive && $dateLabel)
                                Tidak ada tiket pada {{ $dateLabel }}.
                                @elseif($hasAnyFilter)
                                Tidak ada tiket yang cocok dengan filter aktif.
                                @else
                                Belum ada tiket gangguan yang tercatat.
                                @endif
                            </p>
                            <p class="text-xs text-slate-600 dark:text-slate-300 mt-1">
                                @if($hasAnyFilter)
                                Ubah periode waktu atau reset filter untuk melihat daftar tiket lainnya.
                                @else
                                Tiket baru akan muncul di sini setelah dibuat atau disinkronkan dari billing.
                                @endif
                            </p>
                            @if($hasAnyFilter)
                            <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
                                @if($isDateActive)
                                <a href="{{ route('tickets.index', $clearDateQuery) }}"
                                    class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
                                    Tampilkan semua waktu
                                </a>
                                @endif
                                <a href="{{ route('tickets.index') }}"
                                    class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 border border-slate-500/60 dark:border-slate-500 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 dark:focus-visible:ring-emerald-400">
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
        <div class="p-4 border-t border-slate-100 dark:border-slate-800">
            {{ $tickets->links() }}
        </div>
        @endif
    </div>
</div>

<!-- Modal Dialog Tambah Tiket Baru (dengan Live Search) -->
@if(in_array($user->role, ['admin', 'operator']))
<div id="createTicketModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 animate-modal">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-4 mb-4">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-400 flex items-center justify-center">
                    <i class="fa-solid fa-ticket text-sm"></i>
                </div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Tiket Baru</h3>
            </div>
            <button type="button" onclick="document.getElementById('createTicketModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <form action="{{ route('tickets.store') }}" method="POST" class="space-y-4" onsubmit="const btn = this.querySelector('button[type=submit]'); if(btn){ btn.disabled = true; btn.innerHTML = '<i class=\'fa-solid fa-spinner fa-spin mr-1.5\'></i> Menyimpan...'; }">
            @csrf

            <!-- Hidden coordinates for auto-fill -->
            <input type="hidden" name="latitude" id="customerLatitude" value="{{ old('latitude') }}">
            <input type="hidden" name="longitude" id="customerLongitude" value="{{ old('longitude') }}">

            <!-- Pilih Pelanggan (Modern Live Search) -->
            <div class="relative" id="customerLiveSearchContainer">
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400">
                        Pilih Dari Database Pelanggan
                    </label>
                    <span id="customerCountBadge" class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded-full border border-emerald-200/60 dark:border-emerald-800/40">
                        {{ number_format($totalCustomersCount ?? 0) }} Pelanggan
                    </span>
                </div>

                <!-- Input Box -->
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </span>
                    <input type="text" id="customerSearchBox" 
                        placeholder="Ketik nama atau ID pelanggan (contoh: ahmad)..." 
                        autocomplete="off"
                        onfocus="handleCustomerSearchFocus()"
                        oninput="handleCustomerLiveSearch(this.value)"
                        onkeydown="handleCustomerSearchKeydown(event)"
                        class="w-full pl-8 pr-8 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-400/30 transition-all">
                    
                    <button type="button" id="clearCustomerSearchBtn" onclick="clearCustomerSearchBox()" 
                        class="hidden absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>

                <!-- Selected Customer Card -->
                <div id="selectedCustomerBanner" class="hidden mt-2 p-2.5 bg-emerald-50/90 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800/60 rounded-xl flex items-center justify-between text-xs animate-fade-in shadow-sm">
                    <div class="flex items-center gap-2.5 overflow-hidden">
                        <div class="w-7 h-7 rounded-lg bg-emerald-500 text-white flex items-center justify-center flex-shrink-0 text-xs shadow-sm shadow-emerald-500/30">
                            <i class="fa-solid fa-user-check"></i>
                        </div>
                        <div class="truncate">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span id="selectedCustName" class="font-bold text-emerald-900 dark:text-emerald-200"></span>
                                <span id="selectedCustId" class="text-[10px] text-emerald-700 dark:text-emerald-300 font-mono bg-emerald-100 dark:bg-emerald-900/60 px-1.5 py-0.5 rounded"></span>
                            </div>
                            <div class="text-[11px] text-emerald-600 dark:text-emerald-400 flex items-center gap-2 mt-0.5">
                                <span id="selectedCustPhone"></span>
                                <span id="selectedCustOdp" class="hidden font-mono text-[10px] bg-slate-200/60 dark:bg-slate-800 px-1 rounded"></span>
                            </div>
                        </div>
                    </div>
                    <button type="button" onclick="resetCustomerSelection()" 
                        title="Ganti atau hapus pilihan pelanggan"
                        class="ml-2 px-2.5 py-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/50 rounded-lg border border-rose-200 dark:border-rose-900/40 transition-colors flex-shrink-0 flex items-center gap-1">
                        <i class="fa-solid fa-rotate-left text-[10px]"></i> Ganti
                    </button>
                </div>

                <!-- Floating Dropdown Live Search Results -->
                <div id="customerLiveSearchResults" 
                    class="hidden absolute z-50 left-0 right-0 mt-1.5 max-h-64 overflow-y-auto bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-2xl divide-y divide-slate-100 dark:divide-slate-700/60"
                    style="box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1);">
                </div>
            </div>

            <!-- Billing Instance -->
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">Aplikasi Billing Gayuh <span class="text-rose-500">*</span></label>
                <select name="billing_instance_id" required onchange="fetchCustomersFromSelectedBilling(this.value)"
                    class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                    <option value="" data-count="{{ (int) ($totalCustomersCount ?? 0) }}">-- Pilih Billing Instance --</option>
                    @foreach($tenants as $t)
                    <option value="{{ $t->id }}" data-count="{{ (int) ($t->customers_count ?? 0) }}" {{ old('billing_instance_id') == $t->id ? 'selected' : '' }}>
                        {{ $t->tenant_code }} - {{ $t->name }} ({{ number_format($t->customers_count ?? 0) }} Pelanggan)
                    </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">Nama Pelanggan <span class="text-rose-500">*</span></label>
                    <input type="text" name="customer_name" required value="{{ old('customer_name') }}" placeholder="Nama pelanggan"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">No. Layanan / ID <span class="text-rose-500">*</span></label>
                    <input type="text" name="no_services" required value="{{ old('no_services') }}" placeholder="Contoh: 00141"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">No. Telp / WA</label>
                    <input type="text" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="08xxxxxxxxxx"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">Kategori Masalah</label>
                    <input type="text" name="category_name" value="{{ old('category_name') }}" placeholder="Contoh: Kabel FO Putus"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">Grup Teknisi (Tujuan Notifikasi Telegram)</label>
                <select name="technician_group_id" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                    <option value="">-- Fallback ke Global / Sesuai Penugasan Teknisi --</option>
                    @foreach($technicianGroups as $tg)
                    <option value="{{ $tg->id }}" {{ old('technician_group_id') == $tg->id ? 'selected' : '' }}>
                        {{ $tg->name }} ({{ $tg->code }})
                    </option>
                    @endforeach
                </select>
                <span class="text-[10px] text-slate-400 mt-0.5 block">Notifikasi tiket ini akan otomatis dikirim ke grup Telegram tim yang dipilih.</span>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">Alamat Pelanggan</label>
                <textarea name="customer_address" rows="2" placeholder="Alamat lengkap pelanggan"
                    class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">{{ old('customer_address') }}</textarea>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 dark:text-slate-400 mb-1">Deskripsi Laporan Masalah <span class="text-rose-500">*</span></label>
                <textarea name="problem_description" rows="3" required placeholder="Jelaskan detail kendala..."
                    class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">{{ old('problem_description') }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100 dark:border-slate-800">
                <button type="button" onclick="document.getElementById('createTicketModal').classList.add('hidden')"
                    class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 text-xs font-semibold rounded-xl">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold rounded-xl shadow-md shadow-emerald-600/20">
                    Simpan & Buat Tiket
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // Close modal with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('createTicketModal');
            if (modal && !modal.classList.contains('hidden')) {
                modal.classList.add('hidden');
            }
        }
    });

    let currentSearchResults = [];
    let activeHighlightedIndex = -1;
    let liveSearchDebounceTimer = null;
    let liveSearchAbortController = null;

    function escapeHtml(text) {
        if (!text) return '';
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    function highlightKeyword(text, keyword) {
        if (!text) return '';
        if (!keyword) return escapeHtml(text);
        const safeText = escapeHtml(text);
        const safeKw = keyword.trim().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (!safeKw) return safeText;
        const regex = new RegExp(`(${safeKw})`, 'gi');
        return safeText.replace(regex, '<mark class="bg-amber-200 dark:bg-amber-900/60 text-amber-950 dark:text-amber-200 font-semibold px-0.5 rounded">$1</mark>');
    }

    let activeSelectedCustomer = null;

    function handleCustomerLiveSearch(query) {
        const clearBtn = document.getElementById('clearCustomerSearchBtn');
        const resultsBox = document.getElementById('customerLiveSearchResults');
        const badge = document.getElementById('customerCountBadge');
        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const selectedOpt = billingSelect ? billingSelect.selectedOptions[0] : null;

        if (clearBtn) {
            if (query && query.trim() !== '') {
                clearBtn.classList.remove('hidden');
            } else {
                clearBtn.classList.add('hidden');
            }
        }

        clearTimeout(liveSearchDebounceTimer);

        const q = (query || '').trim();
        if (q === '') {
            if (resultsBox) resultsBox.classList.add('hidden');
            if (badge) {
                if (selectedOpt && selectedOpt.dataset.count) {
                    badge.textContent = `${parseInt(selectedOpt.dataset.count, 10).toLocaleString()} Pelanggan`;
                } else {
                    badge.textContent = '{{ number_format($totalCustomersCount ?? 0) }} Pelanggan';
                }
            }
            currentSearchResults = [];
            activeHighlightedIndex = -1;
            return;
        }

        liveSearchDebounceTimer = setTimeout(() => {
            performCustomerSearch(q);
        }, 180);
    }

    function performCustomerSearch(query) {
        const resultsBox = document.getElementById('customerLiveSearchResults');
        const badge = document.getElementById('customerCountBadge');
        if (!resultsBox) return;

        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const billingId = billingSelect ? billingSelect.value : '';

        if (liveSearchAbortController) {
            liveSearchAbortController.abort();
        }
        liveSearchAbortController = new AbortController();

        resultsBox.innerHTML = `
            <div class="p-3 text-center text-xs text-slate-500 dark:text-slate-400">
                <i class="fa-solid fa-spinner fa-spin mr-1.5 text-emerald-500"></i> Mencari database pelanggan...
            </div>
        `;
        resultsBox.classList.remove('hidden');

        let url = `{{ route('customers.liveSearch') }}?q=${encodeURIComponent(query || '')}`;
        if (billingId && billingId !== 'all') {
            url += `&billing_id=${encodeURIComponent(billingId)}`;
        }

        fetch(url, {
            signal: liveSearchAbortController.signal,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            currentSearchResults = data.customers || [];
            activeHighlightedIndex = -1;

            if (badge) {
                if (query && query.trim() !== '') {
                    badge.textContent = `${data.total} Ditemukan`;
                } else if (billingId && billingId !== 'all') {
                    badge.textContent = `${data.total} Pelanggan`;
                } else {
                    badge.textContent = `${data.total || '{{ number_format($totalCustomersCount ?? 0) }}'} Pelanggan`;
                }
            }

            if (currentSearchResults.length === 0) {
                const billingText = billingSelect && billingSelect.selectedOptions.length > 0 && billingSelect.value
                    ? ` di billing [${billingSelect.selectedOptions[0].text.trim()}]`
                    : '';
                resultsBox.innerHTML = `
                    <div class="p-4 text-center text-xs text-slate-500 dark:text-slate-400">
                        <i class="fa-solid fa-user-slash text-slate-300 dark:text-slate-600 text-lg mb-1 block"></i>
                        Tidak ditemukan pelanggan${query ? ` dengan kata kunci "<strong>${escapeHtml(query)}</strong>"` : ''}${billingText}
                    </div>
                `;
                resultsBox.classList.remove('hidden');
                return;
            }

            const visibleItems = currentSearchResults.slice(0, 20);
            let html = '';
            visibleItems.forEach((cust, index) => {
                const nameHtml = highlightKeyword(cust.customer_name || 'Tanpa Nama', query || '');
                const idHtml = highlightKeyword(cust.no_services || '', query || '');
                const phoneHtml = highlightKeyword(cust.customer_phone || '-', query || '');
                const statusClass = (cust.status || '').toLowerCase() === 'active' || (cust.status || '').toLowerCase() === 'aktif'
                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/40'
                    : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-400 border border-amber-200 dark:border-amber-800/40';

                html += `
                    <div class="live-search-item px-3 py-2.5 hover:bg-slate-50 dark:hover:bg-slate-700/60 cursor-pointer transition-colors flex items-center justify-between gap-3 text-xs"
                         data-index="${index}"
                         onclick="selectCustomerByIndex(${index})">
                        <div class="flex items-center gap-2.5 overflow-hidden">
                            <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-950/80 dark:text-emerald-400 flex items-center justify-center flex-shrink-0 text-xs">
                                <i class="fa-solid fa-user"></i>
                            </div>
                            <div class="truncate">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-slate-800 dark:text-slate-100 text-xs">${nameHtml}</span>
                                    <span class="font-mono text-[10px] bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 px-1.5 py-0.5 rounded font-semibold border border-slate-200 dark:border-slate-600">${idHtml}</span>
                                    ${cust.billing_tenant ? `<span class="text-[9px] font-bold text-emerald-700 dark:text-emerald-300 font-mono bg-emerald-100 dark:bg-emerald-950/60 px-1.5 py-0.5 rounded border border-emerald-200 dark:border-emerald-800/40">[${escapeHtml(cust.billing_tenant)}]</span>` : ''}
                                </div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-2 mt-0.5">
                                    <span><i class="fa-solid fa-phone text-[9px] mr-1"></i>${phoneHtml}</span>
                                    ${cust.odp_name && cust.odp_name !== '-' ? `<span class="text-slate-400 dark:text-slate-500">•</span><span class="font-mono text-[10px] text-indigo-600 dark:text-indigo-400"><i class="fa-solid fa-network-wired text-[9px] mr-0.5"></i>${escapeHtml(cust.odp_name)}</span>` : ''}
                                    ${cust.package_name && cust.package_name !== '-' ? `<span class="text-slate-400 dark:text-slate-500">•</span><span>${escapeHtml(cust.package_name)}</span>` : ''}
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 flex-shrink-0">
                            ${cust.status ? `<span class="text-[9px] uppercase tracking-wider font-semibold px-1.5 py-0.5 rounded-full ${statusClass}">${escapeHtml(cust.status)}</span>` : ''}
                            <i class="fa-solid fa-chevron-right text-slate-300 dark:text-slate-600 text-[10px]"></i>
                        </div>
                    </div>
                `;
            });

            if (currentSearchResults.length > 20) {
                html += `
                    <div class="px-3 py-2 bg-slate-50 dark:bg-slate-800/90 text-center text-[11px] text-slate-500 dark:text-slate-400">
                        Menampilkan <strong>20</strong> dari <strong>${currentSearchResults.length}</strong> pelanggan. Ketik lebih spesifik jika belum terlihat.
                    </div>
                `;
            }

            resultsBox.innerHTML = html;
            resultsBox.classList.remove('hidden');
        })
        .catch(err => {
            if (err.name !== 'AbortError') {
                console.error('Error fetching customers:', err);
                resultsBox.innerHTML = `
                    <div class="p-3 text-center text-xs text-rose-500">
                        <i class="fa-solid fa-triangle-exclamation mr-1"></i> Gagal memuat data pelanggan.
                    </div>
                `;
            }
        });
    }

    function handleCustomerSearchFocus() {
        const input = document.getElementById('customerSearchBox');
        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const billingId = billingSelect ? billingSelect.value : '';

        // If there is query or a billing instance is selected, perform search immediately
        if ((input && input.value.trim() !== '') || (billingId && billingId !== 'all')) {
            performCustomerSearch(input ? input.value.trim() : '');
        }
    }

    function handleCustomerSearchKeydown(e) {
        const resultsBox = document.getElementById('customerLiveSearchResults');
        if (!resultsBox || resultsBox.classList.contains('hidden')) return;

        const items = resultsBox.querySelectorAll('.live-search-item');
        if (items.length === 0) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeHighlightedIndex = (activeHighlightedIndex + 1) % items.length;
            updateHighlightedItem(items);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeHighlightedIndex = (activeHighlightedIndex - 1 + items.length) % items.length;
            updateHighlightedItem(items);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (activeHighlightedIndex >= 0 && activeHighlightedIndex < items.length) {
                selectCustomerByIndex(activeHighlightedIndex);
            } else if (items.length > 0) {
                selectCustomerByIndex(0);
            }
        } else if (e.key === 'Escape') {
            resultsBox.classList.add('hidden');
        }
    }

    function updateHighlightedItem(items) {
        items.forEach((item, idx) => {
            if (idx === activeHighlightedIndex) {
                item.classList.add('bg-emerald-50', 'dark:bg-slate-700', 'border-l-4', 'border-emerald-500');
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.classList.remove('bg-emerald-50', 'dark:bg-slate-700', 'border-l-4', 'border-emerald-500');
            }
        });
    }

    function selectCustomerByIndex(index) {
        if (index < 0 || index >= currentSearchResults.length) return;
        const cust = currentSearchResults[index];
        applyCustomerSelection(cust);
    }

    function applyCustomerSelection(cust) {
        if (!cust) return;

        const inputNoServ = document.querySelector('#createTicketModal input[name="no_services"]');
        if (inputNoServ) inputNoServ.value = cust.no_services || '';

        const inputName = document.querySelector('#createTicketModal input[name="customer_name"]');
        if (inputName) inputName.value = cust.customer_name || '';

        const inputPhone = document.querySelector('#createTicketModal input[name="customer_phone"]');
        if (inputPhone) inputPhone.value = cust.customer_phone || '';

        const inputAddr = document.querySelector('#createTicketModal textarea[name="customer_address"]');
        if (inputAddr) inputAddr.value = cust.customer_address || '';

        const selectBilling = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        if (selectBilling && cust.billing_instance_id) {
            selectBilling.value = cust.billing_instance_id;
            fetchCustomersFromSelectedBilling(cust.billing_instance_id, false);
        }

        const inputLat = document.getElementById('customerLatitude');
        if (inputLat && cust.latitude) inputLat.value = cust.latitude;

        const inputLng = document.getElementById('customerLongitude');
        if (inputLng && cust.longitude) inputLng.value = cust.longitude;

        const banner = document.getElementById('selectedCustomerBanner');
        const nameEl = document.getElementById('selectedCustName');
        const idEl = document.getElementById('selectedCustId');
        const phoneEl = document.getElementById('selectedCustPhone');
        const odpEl = document.getElementById('selectedCustOdp');

        if (nameEl) nameEl.textContent = cust.customer_name || 'Tanpa Nama';
        if (idEl) idEl.textContent = cust.no_services ? `ID: ${cust.no_services}` : '';
        if (phoneEl) phoneEl.textContent = cust.customer_phone ? `WA: ${cust.customer_phone}` : '';
        if (odpEl) {
            if (cust.odp_name) {
                odpEl.textContent = `ODP: ${cust.odp_name}`;
                odpEl.classList.remove('hidden');
            } else {
                odpEl.classList.add('hidden');
            }
        }
        if (banner) banner.classList.remove('hidden');

        const searchBox = document.getElementById('customerSearchBox');
        if (searchBox) {
            searchBox.value = `${cust.no_services || ''} - ${cust.customer_name || ''}`;
        }

        const clearBtn = document.getElementById('clearCustomerSearchBtn');
        if (clearBtn) clearBtn.classList.remove('hidden');

        const resultsBox = document.getElementById('customerLiveSearchResults');
        if (resultsBox) resultsBox.classList.add('hidden');
    }

    function resetCustomerSelection(focusSearch = true) {
        activeSelectedCustomer = null;
        const banner = document.getElementById('selectedCustomerBanner');
        if (banner) banner.classList.add('hidden');

        const searchBox = document.getElementById('customerSearchBox');
        if (searchBox) {
            searchBox.value = '';
            if (focusSearch) searchBox.focus();
        }

        const clearBtn = document.getElementById('clearCustomerSearchBtn');
        if (clearBtn) clearBtn.classList.add('hidden');

        const resultsBox = document.getElementById('customerLiveSearchResults');
        if (resultsBox) resultsBox.classList.add('hidden');

        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const selectedOpt = billingSelect ? billingSelect.selectedOptions[0] : null;
        const badge = document.getElementById('customerCountBadge');
        if (badge) {
            if (selectedOpt && selectedOpt.dataset.count) {
                badge.textContent = `${parseInt(selectedOpt.dataset.count, 10).toLocaleString()} Pelanggan`;
            } else {
                badge.textContent = '{{ number_format($totalCustomersCount ?? 0) }} Pelanggan';
            }
        }

        const inputNoServ = document.querySelector('#createTicketModal input[name="no_services"]');
        if (inputNoServ) inputNoServ.value = '';

        const inputName = document.querySelector('#createTicketModal input[name="customer_name"]');
        if (inputName) inputName.value = '';

        const inputPhone = document.querySelector('#createTicketModal input[name="customer_phone"]');
        if (inputPhone) inputPhone.value = '';

        const inputAddr = document.querySelector('#createTicketModal textarea[name="customer_address"]');
        if (inputAddr) inputAddr.value = '';

        const inputLat = document.getElementById('customerLatitude');
        if (inputLat) inputLat.value = '';

        const inputLng = document.getElementById('customerLongitude');
        if (inputLng) inputLng.value = '';
    }

    function clearCustomerSearchBox() {
        resetCustomerSelection();
    }

    document.addEventListener('click', function(e) {
        const container = document.getElementById('customerLiveSearchContainer');
        const resultsBox = document.getElementById('customerLiveSearchResults');
        if (container && resultsBox && !container.contains(e.target)) {
            resultsBox.classList.add('hidden');
        }
    });

    function fetchCustomersFromSelectedBilling(billingId, triggerSearch = true) {
        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const badge = document.getElementById('customerCountBadge');
        const searchBox = document.getElementById('customerSearchBox');
        const selectedOpt = billingSelect ? billingSelect.selectedOptions[0] : null;

        // 1. Immediately update customer count badge from option data-count attribute
        if (badge) {
            if (selectedOpt && selectedOpt.dataset.count) {
                const countNum = parseInt(selectedOpt.dataset.count, 10);
                badge.textContent = `${countNum.toLocaleString()} Pelanggan`;
            } else if (!billingId || billingId === 'all') {
                badge.textContent = '{{ number_format($totalCustomersCount ?? 0) }} Pelanggan';
            }
        }

        // 2. If a customer was previously selected from another billing, reset selection
        if (activeSelectedCustomer && billingId && activeSelectedCustomer.billing_instance_id != billingId) {
            resetCustomerSelection(false);
        }

        if (!triggerSearch) return;

        // 3. Re-perform search with the newly selected billing node filter
        const q = searchBox ? searchBox.value.trim() : '';
        const resultsBox = document.getElementById('customerLiveSearchResults');
        if (q !== '' || (resultsBox && !resultsBox.classList.contains('hidden'))) {
            performCustomerSearch(q);
        }
    }
</script>

@if(isset($errors) && $errors->any())
<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('createTicketModal')?.classList.remove('hidden');
    });
</script>
@endif
@endif
@endsection
