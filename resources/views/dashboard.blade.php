@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php
    $openCount = $pendingCount + $processCount;
    $completionRate = $totalCount > 0 ? round(($closeCount / $totalCount) * 100, 1) : 0;
@endphp
<div class="space-y-5 sm:space-y-6">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Ringkasan Operasional Tiket</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                @if($user->role === 'technician')
                Tiket gangguan yang ditugaskan kepada {{ $user->name }}.
                @else
                Pantau antrean gangguan aktif dan tren penyelesaian 7 hari terakhir di seluruh billing Gayuhnet.
                @endif
            </p>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 shrink-0">
            <a href="{{ route('tickets.index') }}"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-secondary">
                <i class="fa-solid fa-list-check text-xs" aria-hidden="true"></i>
                <span>Buka Direktori Tiket</span>
            </a>

            @if(in_array($user->role, ['admin', 'operator']))
            <button type="button"
                onclick="document.getElementById('createTicketModal').classList.remove('hidden')"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-primary">
                <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                <span>Tambah Tiket Baru</span>
            </button>
            @endif
        </div>
    </div>

    <section aria-label="Antrean tiket saat ini" class="grid grid-cols-1 md:grid-cols-12 gap-4">
        <div class="md:col-span-6 lg:col-span-5 gn-surface p-4 sm:p-5 flex flex-col justify-between gap-4 relative overflow-hidden">
            <div class="absolute inset-y-0 left-0 w-1" style="background-color: var(--gn-orange);" aria-hidden="true"></div>
            <div>
                <div class="text-xs font-semibold gn-muted">Perlu penanganan aktif</div>
                <div class="mt-2 flex items-baseline gap-2.5">
                    <span class="text-3xl sm:text-4xl font-extrabold tabular-nums">{{ number_format($openCount) }}</span>
                    <span class="text-xs gn-muted">tiket belum selesai</span>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                <a href="{{ route('tickets.index', ['status' => 'pending']) }}"
                    class="p-3 rounded-lg gn-status-pending flex flex-col gap-1 transition-opacity hover:opacity-90">
                    <span class="text-xs font-semibold">Pending</span>
                    <span class="text-xl font-extrabold tabular-nums">{{ number_format($pendingCount) }}</span>
                </a>
                <a href="{{ route('tickets.index', ['status' => 'process']) }}"
                    class="p-3 rounded-lg gn-status-process flex flex-col gap-1 transition-opacity hover:opacity-90">
                    <span class="text-xs font-semibold">Dalam Proses</span>
                    <span class="text-xl font-extrabold tabular-nums">{{ number_format($processCount) }}</span>
                </a>
            </div>
        </div>

        <div class="md:col-span-6 lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4">
            <a href="{{ route('tickets.index', ['status' => 'close']) }}"
                class="gn-surface p-4 sm:p-5 flex flex-col justify-between gap-3 transition-colors hover:border-[var(--gn-navy)]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold gn-muted">Tiket Selesai</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-status-close tabular-nums">{{ $completionRate }}%</span>
                </div>
                <div class="text-2xl sm:text-3xl font-extrabold tabular-nums">{{ number_format($closeCount) }}</div>
                <div class="text-xs gn-muted">Lihat riwayat tiket yang sudah ditutup</div>
            </a>

            <a href="{{ route('tickets.index') }}"
                class="gn-surface p-4 sm:p-5 flex flex-col justify-between gap-3 transition-colors hover:border-[var(--gn-navy)]">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold gn-muted">Total Tercatat</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">Semua status</span>
                </div>
                <div class="text-2xl sm:text-3xl font-extrabold tabular-nums">{{ number_format($totalCount) }}</div>
                <div class="text-xs gn-muted">Filter menurut tanggal, billing, atau teknisi</div>
            </a>
        </div>
    </section>

    <section aria-label="Grafik volume tiket" class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5">
        <div class="lg:col-span-5 gn-surface p-4 sm:p-6 flex flex-col justify-between gap-4">
            <div>
                <h2 class="font-bold text-sm sm:text-base">Komposisi status tiket saat ini</h2>
                <p class="text-xs gn-muted mt-0.5">Perbandingan jumlah tiket Pending, Dalam Proses, dan Selesai.</p>

                <div class="relative h-52 sm:h-56 mt-4 flex items-center justify-center">
                    <canvas id="ticketVolumesChart"
                        aria-label="Diagram donat komposisi status tiket"
                        data-pending="{{ $pendingCount }}"
                        data-process="{{ $processCount }}"
                        data-close="{{ $closeCount }}"
                        data-total="{{ max(1, $totalCount) }}"></canvas>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 pt-3 border-t text-center" style="border-color: var(--gn-line);">
                <div class="p-2 rounded-lg gn-status-pending">
                    <div class="text-[11px] font-semibold">Pending</div>
                    <div class="text-sm font-extrabold tabular-nums">{{ number_format($pendingCount) }}</div>
                </div>
                <div class="p-2 rounded-lg gn-status-process">
                    <div class="text-[11px] font-semibold">Proses</div>
                    <div class="text-sm font-extrabold tabular-nums">{{ number_format($processCount) }}</div>
                </div>
                <div class="p-2 rounded-lg gn-status-close">
                    <div class="text-[11px] font-semibold">Selesai</div>
                    <div class="text-sm font-extrabold tabular-nums">{{ number_format($closeCount) }}</div>
                </div>
            </div>
        </div>

        <div class="lg:col-span-7 gn-surface p-4 sm:p-6 flex flex-col justify-between gap-4">
            <div>
                <h2 class="font-bold text-sm sm:text-base">Tiket masuk vs selesai (7 hari terakhir)</h2>
                <p class="text-xs gn-muted mt-0.5">Jumlah laporan harian dibanding tiket yang ditutup pada hari yang sama.</p>

                <div class="relative h-52 sm:h-56 mt-4">
                    <canvas id="ticketTrendChart"
                        aria-label="Grafik batang tiket masuk dan selesai 7 hari terakhir"
                        data-labels='@json($trendLabels)'
                        data-created='@json($trendCreated)'
                        data-closed='@json($trendClosed)'></canvas>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t text-xs gn-muted" style="border-color: var(--gn-line);">
                <span>
                    @if($totalCount > 0)
                    Rasio penyelesaian keseluruhan: <strong style="color: var(--gn-ink);" class="tabular-nums">{{ $completionRate }}%</strong> ({{ number_format($closeCount) }} dari {{ number_format($totalCount) }} tiket)
                    @else
                    Belum ada tiket gangguan tercatat.
                    @endif
                </span>
                <a href="{{ route('tickets.index', ['period' => 'week']) }}" class="font-semibold underline" style="color: var(--gn-navy-ink);">
                    Lihat tiket minggu ini
                </a>
            </div>
        </div>
    </section>
</div>

@include('tickets.partials.create-modal')

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const donutCtx = document.getElementById('ticketVolumesChart');
        if (donutCtx && typeof Chart !== 'undefined') {
            const isDark = document.documentElement.classList.contains('dark');
            const pending = parseInt(donutCtx.dataset.pending || '0', 10);
            const process = parseInt(donutCtx.dataset.process || '0', 10);
            const close = parseInt(donutCtx.dataset.close || '0', 10);
            const total = pending + process + close;

            new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: total > 0 ? ['Pending', 'Dalam Proses', 'Selesai'] : ['Belum Ada Tiket'],
                    datasets: [{
                        data: total > 0 ? [pending, process, close] : [1],
                        backgroundColor: total > 0 ? ['#0284C7', '#D97706', '#15803D'] : ['#64748B'],
                        borderWidth: 2,
                        borderColor: isDark ? '#12192E' : '#FFFFFF',
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    if (total === 0) return ' Belum ada data tiket';
                                    const val = context.raw || 0;
                                    const pct = ((val / total) * 100).toFixed(1);
                                    return ` ${context.label}: ${val} tiket (${pct}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        const trendCtx = document.getElementById('ticketTrendChart');
        if (trendCtx && typeof Chart !== 'undefined') {
            const isDark = document.documentElement.classList.contains('dark');
            const gridColor = isDark ? 'rgba(184, 196, 220, 0.12)' : 'rgba(18, 24, 43, 0.08)';
            const textColor = isDark ? '#B8C4DC' : '#4A5568';

            let labels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
            let createdData = [0, 0, 0, 0, 0, 0, 0];
            let closedData = [0, 0, 0, 0, 0, 0, 0];

            try {
                if (trendCtx.dataset.labels) labels = JSON.parse(trendCtx.dataset.labels);
                if (trendCtx.dataset.created) createdData = JSON.parse(trendCtx.dataset.created);
                if (trendCtx.dataset.closed) closedData = JSON.parse(trendCtx.dataset.closed);
            } catch (e) {}

            new Chart(trendCtx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Tiket Masuk',
                            data: createdData,
                            backgroundColor: isDark ? '#5B74E8' : '#1E2B7A',
                            borderRadius: 4
                        },
                        {
                            label: 'Tiket Selesai',
                            data: closedData,
                            backgroundColor: isDark ? '#F59B42' : '#B84E07',
                            borderRadius: 4
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { color: textColor, font: { size: 11 } }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: gridColor },
                            ticks: { color: textColor, font: { size: 11 }, stepSize: 1, precision: 0 }
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: { boxWidth: 12, boxHeight: 12, color: textColor, font: { size: 11, weight: '600' } }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return ` ${context.dataset.label}: ${context.raw} tiket`;
                                }
                            }
                        }
                    }
                }
            });
        }
    });
</script>
@endsection
