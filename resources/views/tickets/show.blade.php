@extends('layouts.app')

@section('title', 'Detail Tiket #' . $ticket->ticket_number)

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <a href="{{ route('tickets.index') }}" class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-3.5 py-2 text-xs sm:text-sm gn-btn-secondary w-fit">
            <i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i>
            <span>Kembali ke Direktori Tiket</span>
        </a>
        <div>
            @if($ticket->status === 'pending')
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold gn-status-pending">
                    Status: Pending
                </span>
            @elseif($ticket->status === 'process')
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold gn-status-process">
                    Status: Dalam Proses
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold gn-status-close">
                    Status: Selesai
                </span>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-5">
            <section class="gn-surface p-4 sm:p-6 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b pb-4 gap-2" style="border-color: var(--gn-line);">
                    <div>
                        <p class="text-xs font-semibold gn-muted">Detail tiket gangguan</p>
                        <h1 class="gn-page-title font-mono mt-0.5">#{{ $ticket->ticket_number }}</h1>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-md text-xs font-bold font-mono gn-surface-alt">
                            {{ $ticket->billingInstance->name ?? 'Billing Gayuh' }}
                        </span>
                        <span class="text-xs gn-muted tabular-nums">{{ $ticket->created_at->format('d M Y, H:i') }} WIB</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div class="gn-surface-alt p-3.5">
                        <span class="block text-xs font-semibold gn-muted mb-1">Nama pelanggan</span>
                        <span class="text-sm font-bold block">{{ $ticket->customer_name }}</span>
                    </div>

                    <div class="gn-surface-alt p-3.5">
                        <span class="block text-xs font-semibold gn-muted mb-1">No. layanan / ID</span>
                        <span class="text-sm font-mono font-bold block" style="color: var(--gn-navy-ink);">{{ $ticket->no_services }}</span>
                    </div>

                    <div class="gn-surface-alt p-3.5">
                        <span class="block text-xs font-semibold gn-muted mb-1">No. telepon / WhatsApp</span>
                        <span class="text-sm font-bold block">{{ $ticket->customer_phone ?? '-' }}</span>
                        @if($ticket->customer_phone)
                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $ticket->customer_phone) }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-1.5 mt-2 min-h-11 sm:min-h-[38px] px-3 py-1.5 text-xs gn-btn-primary">
                                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                                <span>Hubungi via WhatsApp</span>
                            </a>
                        @endif
                    </div>

                    <div class="gn-surface-alt p-3.5">
                        <span class="block text-xs font-semibold gn-muted mb-1">Kategori gangguan</span>
                        <span class="text-sm font-bold block">{{ $ticket->category_name ?? 'Umum' }}</span>
                    </div>
                </div>

                <div class="gn-surface-alt p-3.5 text-xs">
                    <span class="block font-semibold gn-muted mb-1">Alamat pelanggan</span>
                    <p class="leading-relaxed">{{ $ticket->customer_address ?? 'Tidak ada catatan alamat.' }}</p>
                </div>

                <div class="gn-surface-alt p-3.5 text-xs">
                    <span class="block font-semibold gn-muted mb-1.5">Laporan masalah</span>
                    <p class="leading-relaxed font-medium gn-surface p-3">{{ $ticket->problem_description }}</p>
                </div>

                @if($ticket->latitude && $ticket->longitude)
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-lg border" style="background-color: var(--gn-navy-tint); border-color: var(--gn-navy-ink);">
                        <div class="flex items-center gap-3">
                            <i class="fa-solid fa-location-dot text-lg" style="color: var(--gn-orange-ink);" aria-hidden="true"></i>
                            <div>
                                <div class="font-bold text-xs">Koordinat lokasi pelanggan</div>
                                <div class="text-xs font-mono gn-muted">{{ $ticket->latitude }}, {{ $ticket->longitude }}</div>
                            </div>
                        </div>
                        <a href="https://www.google.com/maps/place/{{ $ticket->latitude }},{{ $ticket->longitude }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 py-1.5 text-xs gn-btn-primary">
                            <i class="fa-solid fa-map" aria-hidden="true"></i>
                            <span>Buka Google Maps</span>
                        </a>
                    </div>
                @endif
            </section>

            <section class="gn-surface p-4 sm:p-6 space-y-4">
                <div class="flex items-center justify-between border-b pb-3" style="border-color: var(--gn-line);">
                    <h2 class="font-bold text-sm sm:text-base">Riwayat Pengerjaan Tiket</h2>
                    <span class="text-xs gn-muted tabular-nums">{{ count($ticket->timelines) }} catatan</span>
                </div>

                <div class="relative pl-6 space-y-4 before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-300 dark:before:bg-slate-700">
                    @forelse($ticket->timelines as $timeline)
                        <div class="relative">
                            <div class="absolute -left-6 top-1.5 w-4 h-4 rounded-full border-2 flex items-center justify-center" style="background-color: var(--gn-surface); border-color: var(--gn-navy);">
                                <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gn-orange);"></span>
                            </div>

                            <div class="gn-surface-alt p-3.5">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between text-xs mb-1.5 gap-1">
                                    <span class="font-bold flex items-center gap-1.5 flex-wrap">
                                        <span>{{ $timeline->user->name ?? 'System Central' }}</span>
                                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded capitalize" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                                            {{ $timeline->user->role ?? 'System' }}
                                        </span>
                                    </span>
                                    <span class="text-xs gn-muted tabular-nums">{{ $timeline->created_at->format('d M Y, H:i') }} WIB</span>
                                </div>
                                <div class="text-xs leading-relaxed">{{ $timeline->remark }}</div>
                                <div class="mt-2">
                                    @if($timeline->status === 'pending')
                                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md gn-status-pending">Pending</span>
                                    @elseif($timeline->status === 'process')
                                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md gn-status-process">Dalam Proses</span>
                                    @else
                                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md gn-status-close">Selesai</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs gn-muted">Belum ada riwayat aktivitas pada tiket ini.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <div class="space-y-5">
            <section class="gn-surface p-4 sm:p-5 space-y-4">
                <h2 class="font-bold text-sm border-b pb-3" style="border-color: var(--gn-line);">Teknisi Penanggung Jawab</h2>

                @if($ticket->assignedTechnician)
                    <div class="p-3.5 rounded-lg border space-y-1.5" style="background-color: var(--gn-navy-tint); border-color: var(--gn-navy-ink);">
                        <div class="text-sm font-bold">{{ $ticket->assignedTechnician->name }}</div>
                        <div class="text-xs gn-muted">{{ $ticket->assignedTechnician->phone ?? 'Nomor telepon belum diisi' }}</div>
                        @php $showGroup = $ticket->technicianGroup ?? $ticket->assignedTechnician->technicianGroup; @endphp
                        @if($showGroup)
                        <div class="pt-2 border-t flex items-center justify-between text-xs" style="border-color: var(--gn-line);">
                            <span class="gn-muted">Grup</span>
                            <span class="font-semibold">{{ $showGroup->name }} ({{ $showGroup->code }})</span>
                        </div>
                        @if($showGroup->telegram_chat_id)
                        <div class="text-[11px] gn-muted font-mono">Telegram: {{ $showGroup->telegram_chat_id }}</div>
                        @endif
                        @endif
                    </div>
                @elseif($ticket->technicianGroup)
                    <div class="p-3.5 rounded-lg gn-status-pending space-y-1">
                        <div class="text-sm font-bold">{{ $ticket->technicianGroup->name }} ({{ $ticket->technicianGroup->code }})</div>
                        <div class="text-xs">Grup teralokasi, personil teknisi belum dipilih.</div>
                    </div>
                @else
                    <div class="p-3.5 rounded-lg gn-status-process text-xs font-medium flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation shrink-0" aria-hidden="true"></i>
                        <span>Belum ditugaskan ke teknisi atau grup.</span>
                    </div>
                @endif

                @if(!$ticket->isClosed() && $user->role !== 'technician')
                    <form action="{{ route('tickets.assign', $ticket->id) }}" method="POST" class="pt-3 border-t space-y-3" style="border-color: var(--gn-line);">
                        @csrf
                        <div>
                            <label for="assignTechnicianSelect" class="block text-xs font-semibold mb-1.5">Tugaskan atau ganti teknisi</label>
                            <select id="assignTechnicianSelect" name="technician_id" required class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                                <option value="">Pilih teknisi</option>
                                @foreach($technicians as $tech)
                                    <option value="{{ $tech->id }}" {{ $ticket->assigned_technician_id == $tech->id ? 'selected' : '' }}>
                                        {{ $tech->name }} @if($tech->technicianGroup) [{{ $tech->technicianGroup->name }}] @endif ({{ $tech->phone ?? 'Tanpa WA' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" data-loading-text="Menyimpan..." class="w-full min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary">
                            Simpan Penugasan
                        </button>
                    </form>
                @elseif($ticket->isClosed())
                    <div class="pt-3 border-t flex items-center gap-2 text-xs gn-muted" style="border-color: var(--gn-line);">
                        <i class="fa-solid fa-lock text-xs" aria-hidden="true"></i>
                        <span>Penugasan terkunci karena tiket sudah selesai.</span>
                    </div>
                @endif
            </section>

            @if($ticket->isClosed())
                <section class="gn-surface p-4 sm:p-5 space-y-3">
                    <div class="flex items-center gap-2.5 border-b pb-3" style="border-color: var(--gn-line);">
                        <div class="w-8 h-8 rounded-lg gn-status-close flex items-center justify-center text-sm shrink-0">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="font-bold text-sm">Tiket Selesai & Terkunci</h2>
                            <span class="text-xs gn-muted">Status tidak dapat diubah lagi</span>
                        </div>
                    </div>

                    @if($ticket->closed_at)
                    <div class="gn-surface-alt p-3 text-xs space-y-1.5">
                        <div class="font-semibold gn-muted">Waktu penyelesaian</div>
                        <div class="font-mono font-semibold tabular-nums">{{ $ticket->closed_at->format('d M Y, H:i:s') }} WIB</div>
                        @if($ticket->action_remark && $ticket->action_remark !== '-')
                        <div class="font-semibold gn-muted pt-2 border-t" style="border-color: var(--gn-line);">Catatan akhir</div>
                        <div class="leading-relaxed">{{ $ticket->action_remark }}</div>
                        @endif
                    </div>
                    @endif
                </section>
            @else
                <section class="gn-surface p-4 sm:p-5 space-y-4">
                    <h2 class="font-bold text-sm border-b pb-3" style="border-color: var(--gn-line);">Perbarui Status Tiket</h2>

                    <form action="{{ route('tickets.updateStatus', $ticket->id) }}" method="POST" class="space-y-3.5">
                        @csrf
                        <div>
                            <label for="updateStatusSelect" class="block text-xs font-semibold mb-1.5">Status baru</label>
                            <select id="updateStatusSelect" name="status" required data-no-searchable class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                                <option value="pending" {{ old('status', $ticket->status) === 'pending' ? 'selected' : '' }}>Pending (Menunggu)</option>
                                <option value="process" {{ old('status', $ticket->status) === 'process' ? 'selected' : '' }}>Dalam Proses</option>
                                <option value="close" {{ old('status', $ticket->status) === 'close' ? 'selected' : '' }}>Selesai (Close)</option>
                            </select>
                        </div>

                        <div>
                            <label for="updateStatusRemark" class="block text-xs font-semibold mb-1.5">Catatan penanganan</label>
                            <textarea id="updateStatusRemark" name="remark" rows="3" required placeholder="Kabel FO sudah disambung kembali..."
                                class="w-full px-3 py-2 gn-input text-xs">{{ old('remark') }}</textarea>
                        </div>

                        @if($user->role === 'technician')
                            @include('tickets.partials.close-location')
                        @endif

                        @if($errors->any())
                            <p role="alert" class="text-xs" style="color: var(--gn-danger-ink);">{{ $errors->first() }}</p>
                        @endif

                        <button type="submit" data-loading-text="Menyimpan..." class="w-full min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary">
                            Simpan & Sinkronkan ke Billing
                        </button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
