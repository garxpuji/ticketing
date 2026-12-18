@extends('layouts.app')

@section('title', 'Log Aktivitas')

@section('content')
<div class="space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Log Aktivitas Sistem & Tiket</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                Riwayat pembuatan tiket, penugasan teknisi, dan perubahan status pengerjaan.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 shrink-0">
            <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-secondary">
                <i class="fa-solid fa-chart-pie text-xs" aria-hidden="true"></i>
                <span>Dashboard</span>
            </a>
            <a href="{{ route('tickets.index') }}" class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-primary">
                <i class="fa-solid fa-list-check text-xs" aria-hidden="true"></i>
                <span>Direktori Tiket</span>
            </a>
        </div>
    </div>

    <div class="gn-surface p-4 sm:p-5">
        <form action="{{ route('activities.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3">
            <div class="flex-1">
                <label for="activitySearch" class="block text-xs font-semibold mb-1.5">Cari log aktivitas</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                    </span>
                    <input type="text"
                        id="activitySearch"
                        name="search"
                        value="{{ request('search') }}"
                        placeholder="Nama user, catatan, atau nomor tiket..."
                        class="w-full pl-9 pr-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs sm:text-sm">
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if(request('search'))
                <a href="{{ route('activities.index') }}" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Reset
                </a>
                @endif
                <button type="submit" data-loading-text="Mencari..." class="flex-1 sm:flex-none inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">
                    Cari Aktivitas
                </button>
            </div>
        </form>
    </div>

    <div class="gn-surface overflow-hidden">
        <div class="p-4 sm:p-5 border-b flex items-center justify-between gap-2" style="border-color: var(--gn-line);">
            <h2 class="font-bold text-sm sm:text-base">Daftar Aktivitas</h2>
            <span class="text-xs gn-muted tabular-nums">{{ number_format($activities->total()) }} catatan</span>
        </div>

        <div class="block md:hidden divide-y" style="border-color: var(--gn-line);">
            @forelse($activities as $act)
            <div class="p-4 space-y-2 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold">{{ $act->user->name ?? 'System' }}</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold gn-surface-alt capitalize">{{ $act->user->role ?? 'Pengguna' }}</span>
                </div>
                <div class="gn-muted font-mono text-[11px] tabular-nums">{{ $act->created_at->format('d M Y, H:i:s') }}</div>
                <div class="leading-relaxed">
                    @if($act->ticket)
                    <a href="{{ route('tickets.show', $act->ticket->id) }}" class="inline-flex items-center min-h-11 font-mono font-bold underline mr-1" style="color: var(--gn-navy-ink);">
                        [{{ $act->ticket->ticket_number }}]
                    </a>
                    @endif
                    <span>{{ $act->remark ?: 'Aktivitas tiket' }}</span>
                </div>
            </div>
            @empty
            <div class="p-8 text-center space-y-2">
                <p class="font-semibold text-sm">Tidak ada catatan aktivitas ditemukan.</p>
                @if(request('search'))
                <a href="{{ route('activities.index') }}" class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 text-xs gn-btn-secondary">Reset pencarian</a>
                @endif
            </div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="border-b font-semibold gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                    <tr>
                        <th class="py-3 px-4 w-14 text-center">No</th>
                        <th class="py-3 px-4 w-40">Pengguna</th>
                        <th class="py-3 px-4 w-28">Peran</th>
                        <th class="py-3 px-4 w-48">Waktu</th>
                        <th class="py-3 px-4">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($activities as $index => $act)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        <td class="py-3 px-4 text-center gn-muted tabular-nums">{{ $activities->firstItem() + $index }}</td>
                        <td class="py-3 px-4 font-semibold whitespace-nowrap">{{ $act->user->name ?? 'System' }}</td>
                        <td class="py-3 px-4 whitespace-nowrap capitalize">{{ $act->user->role ?? 'Pengguna' }}</td>
                        <td class="py-3 px-4 whitespace-nowrap font-mono gn-muted tabular-nums">{{ $act->created_at->format('d M Y, H:i:s') }}</td>
                        <td class="py-3 px-4 leading-relaxed">
                            @if($act->ticket)
                            <a href="{{ route('tickets.show', $act->ticket->id) }}" class="font-mono font-bold hover:underline mr-1" style="color: var(--gn-navy-ink);">
                                [{{ $act->ticket->ticket_number }}]
                            </a>
                            @endif
                            {{ $act->remark ?: 'Aktivitas tiket' }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="py-12 text-center">
                            <p class="font-semibold text-sm">Tidak ada catatan aktivitas ditemukan.</p>
                            @if(request('search'))
                            <a href="{{ route('activities.index') }}" class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 text-xs gn-btn-secondary mt-3">Reset pencarian</a>
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($activities->hasPages())
        <div class="p-4 border-t" style="border-color: var(--gn-line);">
            {{ $activities->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
