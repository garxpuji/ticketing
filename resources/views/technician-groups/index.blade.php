@extends('layouts.app')

@section('title', 'Grup Teknisi & Telegram')

@section('content')
<div class="space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Grup Teknisi & Notifikasi Telegram</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                Atur pembagian tim teknisi dan tautkan setiap tim ke grup atau topik Telegram untuk notifikasi tiket.
            </p>
        </div>
        <button type="button" onclick="openCreateModal()" class="w-full sm:w-auto min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-primary inline-flex items-center justify-center gap-2 shrink-0">
            <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
            <span>Tambah Grup Baru</span>
        </button>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Total grup</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ $totalGroups }}</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Grup aktif</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ $activeGroups }}</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Telegram terhubung</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--gn-navy-ink);">{{ $connectedTelegram }}</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Teknisi terpetakan</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ $totalTechnicians }}</div>
        </div>
    </div>

    <div class="gn-surface p-4 sm:p-5">
        <form action="{{ route('technician-groups.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
            <div>
                <label for="groupSearch" class="block text-xs font-semibold mb-1.5">Cari grup</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                    </span>
                    <input type="text" id="groupSearch" name="search" value="{{ request('search') }}" placeholder="Nama grup, kode tim, chat ID..."
                        class="w-full min-h-[44px] sm:min-h-[40px] pl-9 pr-3 py-2 gn-input text-xs">
                </div>
            </div>

            <div>
                <label for="groupStatusFilter" class="block text-xs font-semibold mb-1.5">Status grup</label>
                <select id="groupStatusFilter" name="status" data-no-searchable class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" data-loading-text="Memuat..." class="flex-1 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary">
                    Terapkan Filter
                </button>
                @if(request()->hasAny(['search', 'status']))
                <a href="{{ route('technician-groups.index') }}" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-3.5 py-2 text-xs gn-btn-secondary">
                    Reset
                </a>
                @endif
            </div>
        </form>
    </div>

    <div class="gn-surface overflow-hidden">
        <div class="block md:hidden divide-y" style="border-color: var(--gn-line);">
            @forelse($groups as $group)
            <div class="p-4 space-y-3 text-xs">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="font-bold text-sm">{{ $group->name }}</div>
                        <span class="inline-block font-mono font-semibold px-2 py-0.5 rounded gn-surface-alt mt-1">{{ $group->code }}</span>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $group->is_active ? 'gn-status-close' : 'gn-status-danger' }}">
                        {{ $group->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
                <div class="space-y-1 gn-muted">
                    <div>
                        @if($group->telegram_chat_id)
                        Telegram: <code class="font-mono">{{ $group->telegram_chat_id }}</code>
                        @if($group->telegram_topic_id) (Topic #{{ $group->telegram_topic_id }}) @endif
                        @else
                        Telegram belum dikonfigurasi (fallback ke grup global)
                        @endif
                    </div>
                    <div class="tabular-nums">{{ $group->users_count }} teknisi | {{ $group->tickets_count }} tiket</div>
                </div>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    @if($group->telegram_chat_id)
                    <button type="button" data-group-id="{{ $group->id }}" onclick="testTelegram(this.dataset.groupId, this)" class="min-h-[44px] px-3 py-1.5 text-xs gn-btn-secondary inline-flex items-center gap-1.5">
                        <i class="fa-brands fa-telegram" aria-hidden="true"></i>
                        <span>Tes Bot</span>
                    </button>
                    @endif
                    <button type="button" data-group="{{ base64_encode(json_encode($group)) }}" onclick="openEditModalFromEl(this)" class="min-h-[44px] px-3.5 py-1.5 text-xs gn-btn-secondary">
                        Edit
                    </button>
                    <form action="{{ route('technician-groups.destroy', $group->id) }}" method="POST" data-confirm="Hapus grup {{ $group->name }}?" onsubmit="return confirm(this.dataset.confirm);">
                        @csrf
                        @method('DELETE')
                        <button type="submit" aria-label="Hapus grup {{ $group->name }}" class="min-h-[44px] min-w-[44px] flex items-center justify-center gn-btn-secondary">
                            <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="p-8 text-center space-y-1">
                <p class="font-semibold text-sm">Belum ada grup teknisi</p>
                <p class="text-xs gn-muted">Tambahkan grup pertama untuk menghubungkan notifikasi Telegram.</p>
            </div>
            @endforelse
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="border-b font-semibold gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                    <tr>
                        <th class="py-3.5 px-5">Grup & Kode Tim</th>
                        <th class="py-3.5 px-5">Koneksi Telegram</th>
                        <th class="py-3.5 px-5">Anggota</th>
                        <th class="py-3.5 px-5 text-center">Tiket</th>
                        <th class="py-3.5 px-5 text-center">Status</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($groups as $group)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        <td class="py-3.5 px-5">
                            <div class="font-bold text-sm">{{ $group->name }}</div>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="px-2 py-0.5 rounded font-mono text-[11px] font-semibold gn-surface-alt">{{ $group->code }}</span>
                                @if($group->description)
                                <span class="gn-muted truncate max-w-xs" title="{{ $group->description }}">{{ $group->description }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3.5 px-5">
                            @if($group->telegram_chat_id)
                            <div class="font-mono font-medium">{{ $group->telegram_chat_id }}</div>
                            @if($group->telegram_topic_id)
                            <div class="text-[11px] gn-muted mt-0.5">Topic ID: #{{ $group->telegram_topic_id }}</div>
                            @endif
                            @else
                            <span class="gn-muted">Belum dikonfigurasi (fallback global)</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-5 tabular-nums font-semibold">{{ $group->users_count }} teknisi</td>
                        <td class="py-3.5 px-5 text-center tabular-nums font-bold">{{ $group->tickets_count }}</td>
                        <td class="py-3.5 px-5 text-center">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $group->is_active ? 'gn-status-close' : 'gn-status-danger' }}">
                                {{ $group->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                @if($group->telegram_chat_id)
                                <button type="button"
                                    data-group-id="{{ $group->id }}"
                                    onclick="testTelegram(this.dataset.groupId, this)"
                                    class="min-h-[36px] px-3 py-1.5 text-xs gn-btn-secondary inline-flex items-center gap-1.5">
                                    <i class="fa-brands fa-telegram" aria-hidden="true"></i>
                                    <span>Tes Bot</span>
                                </button>
                                @endif
                                <button type="button"
                                    data-group="{{ base64_encode(json_encode($group)) }}"
                                    onclick="openEditModalFromEl(this)"
                                    aria-label="Edit grup {{ $group->name }}"
                                    class="min-h-[36px] min-w-[36px] flex items-center justify-center gn-btn-secondary">
                                    <i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i>
                                </button>
                                <form action="{{ route('technician-groups.destroy', $group->id) }}" method="POST" data-confirm="Hapus grup {{ $group->name }}?" onsubmit="return confirm(this.dataset.confirm);" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" aria-label="Hapus grup {{ $group->name }}" class="min-h-[36px] min-w-[36px] flex items-center justify-center gn-btn-secondary">
                                        <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-12 text-center">
                            <p class="font-semibold text-sm">Belum ada grup teknisi</p>
                            <p class="text-xs gn-muted mt-1">Tambahkan grup pertama (misal GROUP 1 / TEAM MTC 1) untuk menghubungkan notifikasi Telegram.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($groups->hasPages())
        <div class="p-4 border-t" style="border-color: var(--gn-line);">
            {{ $groups->links() }}
        </div>
        @endif
    </div>
</div>

<div id="createModal" role="dialog" aria-modal="true" aria-labelledby="createGroupTitle" class="fixed inset-0 z-50 hidden bg-slate-950/60 overflow-y-auto flex items-center justify-center p-4">
    <div class="gn-surface w-full max-w-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b flex items-center justify-between" style="border-color: var(--gn-line);">
            <h2 id="createGroupTitle" class="font-bold text-base">Tambah Grup Teknisi Baru</h2>
            <button type="button" onclick="closeCreateModal()" aria-label="Tutup modal tambah grup" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>
        <form action="{{ route('technician-groups.store') }}" method="POST" class="p-5 space-y-4">
            @csrf
            <div>
                <label for="create_group_name" class="block text-xs font-semibold mb-1.5">Nama grup <span style="color: var(--gn-danger-ink);">*</span></label>
                <input type="text" id="create_group_name" name="name" required placeholder="GROUP 1" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="create_group_code" class="block text-xs font-semibold mb-1.5">Kode tim <span style="color: var(--gn-danger-ink);">*</span></label>
                <input type="text" id="create_group_code" name="code" required placeholder="TEAM MTC 1" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs uppercase">
            </div>
            <div class="gn-surface-alt p-3.5 space-y-3">
                <div class="text-xs font-bold">Konfigurasi Bot Telegram</div>
                <div>
                    <label for="create_chat_id" class="block text-xs font-semibold mb-1">Telegram Chat ID</label>
                    <input type="text" id="create_chat_id" name="telegram_chat_id" placeholder="-1001234567890" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs font-mono">
                </div>
                <div>
                    <label for="create_topic_id" class="block text-xs font-semibold mb-1">Telegram Topic ID (opsional)</label>
                    <input type="text" id="create_topic_id" name="telegram_topic_id" placeholder="105" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs font-mono">
                </div>
            </div>
            <div>
                <label for="create_group_desc" class="block text-xs font-semibold mb-1.5">Deskripsi / area kerja</label>
                <textarea id="create_group_desc" name="description" rows="2" placeholder="Wilayah kerja atau spesialisasi tim..." class="w-full px-3 py-2 gn-input text-xs"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="create_is_active" value="1" checked class="w-4 h-4 rounded accent-[#1E2B7A] dark:accent-[#F59B42]">
                <label for="create_is_active" class="text-xs font-medium">Grup aktif</label>
            </div>
            <div class="pt-3 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeCreateModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Simpan Grup</button>
            </div>
        </form>
    </div>
</div>

<div id="editModal" role="dialog" aria-modal="true" aria-labelledby="editGroupTitle" class="fixed inset-0 z-50 hidden bg-slate-950/60 overflow-y-auto flex items-center justify-center p-4">
    <div class="gn-surface w-full max-w-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b flex items-center justify-between" style="border-color: var(--gn-line);">
            <h2 id="editGroupTitle" class="font-bold text-base">Edit Grup Teknisi</h2>
            <button type="button" onclick="closeEditModal()" aria-label="Tutup modal edit grup" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>
        <form id="editForm" method="POST" class="p-5 space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label for="edit_name" class="block text-xs font-semibold mb-1.5">Nama grup <span style="color: var(--gn-danger-ink);">*</span></label>
                <input type="text" name="name" id="edit_name" required class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="edit_code" class="block text-xs font-semibold mb-1.5">Kode tim <span style="color: var(--gn-danger-ink);">*</span></label>
                <input type="text" name="code" id="edit_code" required class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs uppercase">
            </div>
            <div class="gn-surface-alt p-3.5 space-y-3">
                <div class="text-xs font-bold">Konfigurasi Bot Telegram</div>
                <div>
                    <label for="edit_telegram_chat_id" class="block text-xs font-semibold mb-1">Telegram Chat ID</label>
                    <input type="text" name="telegram_chat_id" id="edit_telegram_chat_id" placeholder="-100xxxxxxxxxx" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs font-mono">
                </div>
                <div>
                    <label for="edit_telegram_topic_id" class="block text-xs font-semibold mb-1">Telegram Topic ID (opsional)</label>
                    <input type="text" name="telegram_topic_id" id="edit_telegram_topic_id" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs font-mono">
                </div>
            </div>
            <div>
                <label for="edit_description" class="block text-xs font-semibold mb-1.5">Deskripsi / area kerja</label>
                <textarea name="description" id="edit_description" rows="2" class="w-full px-3 py-2 gn-input text-xs"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="edit_is_active" value="1" class="w-4 h-4 rounded accent-[#1E2B7A] dark:accent-[#F59B42]">
                <label for="edit_is_active" class="text-xs font-medium">Grup aktif</label>
            </div>
            <div class="pt-3 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeEditModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeCreateModal();
        closeEditModal();
    }
});

function openCreateModal() {
    document.getElementById('createModal').classList.remove('hidden');
}

function closeCreateModal() {
    document.getElementById('createModal').classList.add('hidden');
}

function openEditModalFromEl(btn) {
    if (!btn || !btn.dataset.group) return;
    try {
        openEditModal(JSON.parse(atob(btn.dataset.group)));
    } catch (e) {
        console.error('Failed to parse group data:', e);
    }
}

function openEditModal(group) {
    document.getElementById('edit_name').value = group.name;
    document.getElementById('edit_code').value = group.code;
    document.getElementById('edit_telegram_chat_id').value = group.telegram_chat_id || '';
    document.getElementById('edit_telegram_topic_id').value = group.telegram_topic_id || '';
    document.getElementById('edit_description').value = group.description || '';
    document.getElementById('edit_is_active').checked = !!group.is_active;

    document.getElementById('editForm').action = `/technician-groups/${group.id}`;
    document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}

function testTelegram(groupId, btn) {
    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs" aria-hidden="true"></i> Mengirim...';

    fetch(`/technician-groups/${groupId}/test-telegram`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            'Accept': 'application/json'
        }
    })
    .then(async (response) => {
        const data = await response.json();
        if (response.ok && data.success) {
            window.showToast(data.message, 'success');
        } else {
            window.showToast(data.message || 'Gagal mengirim pesan tes.', 'error');
        }
    })
    .catch((err) => {
        window.showToast(`Kesalahan jaringan: ${err.message}`, 'error');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
    });
}
</script>
@endpush
@endsection
