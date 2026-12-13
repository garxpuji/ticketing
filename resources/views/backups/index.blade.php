@extends('layouts.app')

@section('title', 'Backup Database')

@section('content')
<div class="space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Backup Database</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                Kelola pencadangan dan pembersihan arsip database lokal ({{ $dbName }} / {{ $dbDriver }}).
            </p>
        </div>

        <button type="button"
            onclick="document.getElementById('createBackupModal').classList.remove('hidden')"
            class="inline-flex items-center justify-center gap-2 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-primary shrink-0">
            <i class="fa-solid fa-cloud-arrow-up text-xs" aria-hidden="true"></i>
            <span>Buat Backup Sekarang</span>
        </button>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Total arsip</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ number_format($totalCount) }}</div>
            <div class="text-xs gn-muted mt-0.5">File tersimpan</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Kapasitas terpakai</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--gn-navy-ink);">{{ $totalSizeHuman }}</div>
            <div class="text-xs gn-muted mt-0.5">Di storage/app/backups</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Database aktif</div>
            <div class="text-base sm:text-lg font-extrabold mt-1 truncate font-mono">{{ $dbName }}</div>
            <div class="text-xs gn-muted mt-0.5">{{ $dbDriver }} ({{ $tableCount }} tabel)</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Backup terakhir</div>
            <div class="text-base font-bold mt-1 truncate">{{ $latestBackup ? $latestBackup['created_human'] : 'Belum ada' }}</div>
            <div class="text-xs gn-muted mt-0.5 tabular-nums truncate">{{ $latestBackup ? $latestBackup['created_at'] : '-' }}</div>
        </div>
    </div>

    <div class="gn-surface p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h2 class="text-sm font-bold">Pembersihan Arsip Lama</h2>
            <p class="text-xs gn-muted mt-0.5">Hapus arsip backup yang lebih lama dari batas retensi pilihan.</p>
        </div>

        <form action="{{ route('backups.clean') }}" method="POST" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2" onsubmit="return confirm('Hapus semua file backup yang lebih lama dari rentang hari ini?');">
            @csrf
            <label for="backupRetentionDays" class="sr-only">Batas umur arsip</label>
            <select id="backupRetentionDays" name="days" data-no-searchable class="min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs font-medium">
                <option value="7">Lebih dari 7 hari</option>
                <option value="14" selected>Lebih dari 14 hari</option>
                <option value="30">Lebih dari 30 hari</option>
                <option value="60">Lebih dari 60 hari</option>
            </select>
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                <span>Bersihkan</span>
            </button>
        </form>
    </div>

    <div class="gn-surface overflow-hidden">
        <div class="p-4 sm:p-5 border-b flex items-center justify-between gap-2" style="border-color: var(--gn-line);">
            <h2 class="text-sm sm:text-base font-bold">Riwayat Arsip Backup</h2>
            <span class="text-xs gn-muted tabular-nums">{{ count($backups) }} file</span>
        </div>

        @if(count($backups) > 0)
        <div class="block md:hidden divide-y" style="border-color: var(--gn-line);">
            @foreach($backups as $b)
            <div class="p-4 space-y-2.5 text-xs">
                <div class="font-mono font-bold break-all">{{ $b['filename'] }}</div>
                <div class="flex flex-wrap items-center gap-2 gn-muted">
                    <span class="px-2 py-0.5 rounded-md font-semibold gn-surface-alt">{{ $b['is_compressed'] ? 'GZIP (.sql.gz)' : 'RAW (.sql)' }}</span>
                    <span class="font-mono font-semibold tabular-nums">{{ $b['human_size'] }}</span>
                    <span class="tabular-nums">{{ $b['created_at'] }}</span>
                </div>
                <div class="flex items-center gap-2 pt-1">
                    <a href="{{ route('backups.download', $b['filename']) }}" class="flex-1 inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3 py-2 text-xs gn-btn-primary">
                        <i class="fa-solid fa-download" aria-hidden="true"></i>
                        <span>Unduh</span>
                    </a>
                    <form action="{{ route('backups.destroy', $b['filename']) }}" method="POST" data-confirm="Hapus backup {{ $b['filename'] }}?" onsubmit="return confirm(this.dataset.confirm);">
                        @csrf
                        @method('DELETE')
                        <button type="submit" aria-label="Hapus backup {{ $b['filename'] }}" class="min-h-[44px] min-w-[44px] px-3 flex items-center justify-center gn-btn-secondary">
                            <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b font-semibold gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                    <tr>
                        <th class="py-3 px-4">Nama File</th>
                        <th class="py-3 px-4">Format</th>
                        <th class="py-3 px-4">Ukuran</th>
                        <th class="py-3 px-4">Waktu Dibuat</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @foreach($backups as $b)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        <td class="py-3 px-4 font-mono font-medium">{{ $b['filename'] }}</td>
                        <td class="py-3 px-4">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $b['is_compressed'] ? 'gn-status-pending' : 'gn-status-close' }}">
                                {{ $b['is_compressed'] ? 'GZIP (.sql.gz)' : 'RAW (.sql)' }}
                            </span>
                        </td>
                        <td class="py-3 px-4 font-mono font-semibold tabular-nums">{{ $b['human_size'] }}</td>
                        <td class="py-3 px-4">
                            <div class="tabular-nums">{{ $b['created_at'] }}</div>
                            <div class="text-[11px] gn-muted">{{ $b['created_human'] }}</div>
                        </td>
                        <td class="py-3 px-4 text-right">
                            <div class="inline-flex items-center gap-2">
                                <a href="{{ route('backups.download', $b['filename']) }}" class="inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 text-xs gn-btn-secondary">
                                    <i class="fa-solid fa-download text-xs" aria-hidden="true"></i>
                                    <span>Unduh</span>
                                </a>
                                <form action="{{ route('backups.destroy', $b['filename']) }}" method="POST" data-confirm="Hapus backup {{ $b['filename'] }}?" onsubmit="return confirm(this.dataset.confirm);" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" aria-label="Hapus backup {{ $b['filename'] }}" class="min-h-[36px] min-w-[36px] flex items-center justify-center gn-btn-secondary">
                                        <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div class="p-10 text-center space-y-2">
            <h3 class="text-sm font-bold">Belum ada file backup</h3>
            <p class="text-xs gn-muted max-w-sm mx-auto">
                Klik tombol Buat Backup Sekarang untuk membuat arsip cadangan database pertama.
            </p>
        </div>
        @endif
    </div>
</div>

<div id="createBackupModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="createBackupTitle"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 hidden">
    <div class="gn-surface shadow-2xl max-w-md w-full p-5 sm:p-6">
        <div class="flex items-center justify-between border-b pb-3 mb-4" style="border-color: var(--gn-line);">
            <h2 id="createBackupTitle" class="text-sm sm:text-base font-bold">Buat Backup Database Baru</h2>
            <button type="button"
                onclick="document.getElementById('createBackupModal').classList.add('hidden')"
                aria-label="Tutup dialog backup"
                class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('backups.create') }}" method="POST" class="space-y-4">
            @csrf
            <div class="gn-surface-alt p-3.5 space-y-3">
                <div class="text-xs">
                    <span class="font-semibold">Target database:</span>
                    <span class="font-mono font-bold">{{ $dbName }}</span> ({{ $dbDriver }})
                </div>

                <label for="backupGzip" class="flex items-start gap-2.5 text-xs">
                    <input type="checkbox" id="backupGzip" name="gzip" value="1" checked class="mt-0.5 w-4 h-4 rounded accent-[#1E2B7A] dark:accent-[#F59B42]">
                    <span>
                        <strong class="block">Kompresi Gzip (.sql.gz)</strong>
                        <span class="gn-muted text-[11px]">Memperkecil ukuran file arsip di disk server.</span>
                    </span>
                </label>

                <label for="backupNotify" class="flex items-start gap-2.5 text-xs">
                    <input type="checkbox" id="backupNotify" name="notify" value="1" class="mt-0.5 w-4 h-4 rounded accent-[#1E2B7A] dark:accent-[#F59B42]">
                    <span>
                        <strong class="block">Kirim laporan ke Telegram</strong>
                        <span class="gn-muted text-[11px]">Kirim notifikasi otomatis setelah arsip selesai dibuat.</span>
                    </span>
                </label>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-2">
                <button type="button" onclick="document.getElementById('createBackupModal').classList.add('hidden')" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Batal
                </button>
                <button type="submit" data-loading-text="Memproses backup..." class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary">
                    Mulai Backup
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.getElementById('createBackupModal')?.classList.add('hidden');
        }
    });
</script>
@endpush
@endsection
