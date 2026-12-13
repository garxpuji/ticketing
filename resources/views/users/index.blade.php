@extends('layouts.app')

@section('title', 'Kelola Pengguna')

@section('content')
<div class="space-y-5">
    <div class="gn-surface p-4 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="gn-page-title">Kelola Pengguna Sistem</h1>
            <p class="text-xs sm:text-sm gn-muted mt-1">
                Atur akun Admin, Operator, dan Teknisi beserta grup penugasan Telegram.
            </p>
        </div>
        <button type="button" onclick="openCreateModal()" class="w-full sm:w-auto min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs sm:text-sm gn-btn-primary inline-flex items-center justify-center gap-2 shrink-0">
            <i class="fa-solid fa-user-plus text-xs" aria-hidden="true"></i>
            <span>Tambah User Baru</span>
        </button>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Total pengguna</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ $totalUsers }}</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Admin</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--gn-navy-ink);">{{ $adminCount }}</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Operator</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ $operatorCount }}</div>
        </div>
        <div class="gn-surface p-4">
            <div class="text-xs font-semibold gn-muted">Teknisi</div>
            <div class="text-2xl font-extrabold mt-1 tabular-nums">{{ $technicianCount }}</div>
        </div>
    </div>

    <div class="gn-surface p-4 sm:p-5">
        <form action="{{ route('users.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div>
                <label for="userSearchInput" class="block text-xs font-semibold mb-1.5">Cari pengguna</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                    </span>
                    <input type="text" id="userSearchInput" name="search" value="{{ request('search') }}" placeholder="Nama, email, No. WA..."
                        class="w-full min-h-[44px] sm:min-h-[40px] pl-9 pr-3 py-2 gn-input text-xs">
                </div>
            </div>

            <div>
                <label for="userRoleFilter" class="block text-xs font-semibold mb-1.5">Peran</label>
                <select id="userRoleFilter" name="role" data-no-searchable class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                    <option value="">Semua Peran</option>
                    <option value="admin" {{ request('role') == 'admin' ? 'selected' : '' }}>Admin</option>
                    <option value="operator" {{ request('role') == 'operator' ? 'selected' : '' }}>Operator</option>
                    <option value="technician" {{ request('role') == 'technician' ? 'selected' : '' }}>Teknisi</option>
                </select>
            </div>

            <div>
                <label for="userStatusFilter" class="block text-xs font-semibold mb-1.5">Status akun</label>
                <select id="userStatusFilter" name="status" data-no-searchable class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" data-loading-text="Memuat..." class="flex-1 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-primary">
                    Terapkan Filter
                </button>
                <a href="{{ route('users.index') }}" class="inline-flex items-center justify-center min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <div class="gn-surface overflow-hidden">
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="border-b font-semibold gn-muted" style="background-color: var(--gn-surface-alt); border-color: var(--gn-line);">
                    <tr>
                        <th class="py-3.5 px-5">Pengguna</th>
                        <th class="py-3.5 px-5">No. WA / HP</th>
                        <th class="py-3.5 px-5">Peran & Grup</th>
                        <th class="py-3.5 px-5">Status</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--gn-line);">
                    @forelse($users as $user)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        <td class="py-3.5 px-5">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-lg flex items-center justify-center font-bold text-xs shrink-0" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                                    {{ strtoupper(substr($user->name, 0, 1)) }}
                                </div>
                                <div>
                                    <div class="font-semibold">{{ $user->name }}</div>
                                    <div class="text-[11px] gn-muted">{{ $user->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-5 font-mono">{{ $user->phone ?? '-' }}</td>
                        <td class="py-3.5 px-5">
                            @if($user->role === 'admin')
                            <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">Admin</span>
                            @elseif($user->role === 'operator')
                            <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Operator</span>
                            @else
                            <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Teknisi</span>
                            @if($user->technicianGroup)
                            <div class="mt-1">
                                <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium gn-surface-alt">{{ $user->technicianGroup->name }}</span>
                            </div>
                            @endif
                            @endif
                        </td>
                        <td class="py-3.5 px-5">
                            <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $user->is_active ? 'gn-status-close' : 'gn-status-danger' }}">
                                {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button"
                                    onclick="openEditModal(this)"
                                    data-id="{{ $user->id }}"
                                    data-name="{{ $user->name }}"
                                    data-email="{{ $user->email }}"
                                    data-phone="{{ $user->phone ?? '' }}"
                                    data-role="{{ $user->role }}"
                                    data-group-id="{{ $user->technician_group_id ?? '' }}"
                                    data-active="{{ $user->is_active ? '1' : '0' }}"
                                    aria-label="Edit user {{ $user->name }}"
                                    class="min-h-[36px] min-w-[36px] flex items-center justify-center gn-btn-secondary">
                                    <i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i>
                                </button>

                                @if($user->id !== auth()->id())
                                <form action="{{ route('users.destroy', $user->id) }}" method="POST" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button"
                                        data-name="{{ $user->name }}"
                                        onclick="confirmDeleteUser(this.form, this.dataset.name)"
                                        aria-label="Hapus user {{ $user->name }}"
                                        class="min-h-[36px] min-w-[36px] flex items-center justify-center gn-btn-secondary">
                                        <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="py-10 text-center">
                            <p class="font-semibold text-sm">Tidak ada data pengguna ditemukan.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="block md:hidden divide-y" style="border-color: var(--gn-line);">
            @forelse($users as $user)
            <div class="p-4 space-y-3 text-xs">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-lg flex items-center justify-center font-bold text-sm shrink-0" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <div class="font-bold text-sm truncate">{{ $user->name }}</div>
                            <div class="gn-muted break-all">{{ $user->email }}</div>
                        </div>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold shrink-0 {{ $user->is_active ? 'gn-status-close' : 'gn-status-danger' }}">
                        {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if($user->role === 'admin')
                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">Admin</span>
                    @elseif($user->role === 'operator')
                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-pending">Operator</span>
                    @else
                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold gn-status-close">Teknisi</span>
                    @endif
                    @if($user->technicianGroup)
                    <span class="px-2 py-0.5 rounded-md gn-surface-alt font-medium">{{ $user->technicianGroup->name }}</span>
                    @endif
                    @if($user->phone)
                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $user->phone) }}" target="_blank" rel="noopener noreferrer" class="font-mono underline" style="color: var(--gn-navy-ink);">
                        {{ $user->phone }}
                    </a>
                    @endif
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <button type="button"
                        onclick="openEditModal(this)"
                        data-id="{{ $user->id }}"
                        data-name="{{ $user->name }}"
                        data-email="{{ $user->email }}"
                        data-phone="{{ $user->phone ?? '' }}"
                        data-role="{{ $user->role }}"
                        data-group-id="{{ $user->technician_group_id ?? '' }}"
                        data-active="{{ $user->is_active ? '1' : '0' }}"
                        class="flex-1 min-h-[44px] px-3 py-2 text-xs gn-btn-secondary">
                        Edit Pengguna
                    </button>
                    @if($user->id !== auth()->id())
                    <form action="{{ route('users.destroy', $user->id) }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="button"
                            data-name="{{ $user->name }}"
                            onclick="confirmDeleteUser(this.form, this.dataset.name)"
                            aria-label="Hapus user {{ $user->name }}"
                            class="min-h-[44px] min-w-[44px] flex items-center justify-center gn-btn-secondary">
                            <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                        </button>
                    </form>
                    @endif
                </div>
            </div>
            @empty
            <div class="p-8 text-center text-xs gn-muted">Tidak ada data pengguna ditemukan.</div>
            @endforelse
        </div>

        @if($users->hasPages())
        <div class="p-4 border-t" style="border-color: var(--gn-line);">
            {{ $users->links() }}
        </div>
        @endif
    </div>
</div>

<div id="createModal" role="dialog" aria-modal="true" aria-labelledby="createUserTitle" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/60 hidden p-0 sm:p-4">
    <div class="gn-surface rounded-b-none sm:rounded-xl w-full max-w-md max-h-[90dvh] overflow-y-auto p-5 sm:p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between border-b pb-3" style="border-color: var(--gn-line);">
            <h2 id="createUserTitle" class="font-bold text-base">Tambah User Baru</h2>
            <button type="button" onclick="closeCreateModal()" aria-label="Tutup modal tambah user" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('users.store') }}" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label for="create_user_name" class="block text-xs font-semibold mb-1.5">Nama lengkap</label>
                <input type="text" id="create_user_name" name="name" required class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="create_user_email" class="block text-xs font-semibold mb-1.5">Email</label>
                <input type="email" id="create_user_email" name="email" required class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="create_user_phone" class="block text-xs font-semibold mb-1.5">No. WhatsApp / HP</label>
                <input type="text" id="create_user_phone" name="phone" placeholder="08xxxxxxxxxx" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="create_user_role" class="block text-xs font-semibold mb-1.5">Peran</label>
                <select id="create_user_role" name="role" required data-no-searchable class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                    <option value="technician">Teknisi (Petugas Lapangan)</option>
                    <option value="operator">Operator (Helpdesk)</option>
                    <option value="admin">Admin Sistem</option>
                </select>
            </div>
            <div>
                <label for="create_user_group" class="block text-xs font-semibold mb-1.5">Grup teknisi</label>
                <select id="create_user_group" name="technician_group_id" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                    <option value="">Belum masuk grup</option>
                    @foreach($technicianGroups as $tg)
                    <option value="{{ $tg->id }}">{{ $tg->name }} ({{ $tg->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="create_user_password" class="block text-xs font-semibold mb-1.5">Kata sandi (minimal 8 karakter)</label>
                <input type="password" id="create_user_password" name="password" required minlength="8" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeCreateModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Simpan User</button>
            </div>
        </form>
    </div>
</div>

<div id="editModal" role="dialog" aria-modal="true" aria-labelledby="editUserTitle" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/60 hidden p-0 sm:p-4">
    <div class="gn-surface rounded-b-none sm:rounded-xl w-full max-w-md max-h-[90dvh] overflow-y-auto p-5 sm:p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between border-b pb-3" style="border-color: var(--gn-line);">
            <h2 id="editUserTitle" class="font-bold text-base">Edit Data User</h2>
            <button type="button" onclick="closeEditModal()" aria-label="Tutup modal edit user" class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form id="editForm" method="POST" class="space-y-3.5">
            @csrf
            @method('PUT')
            <div>
                <label for="edit_name" class="block text-xs font-semibold mb-1.5">Nama lengkap</label>
                <input type="text" name="name" id="edit_name" required class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="edit_email" class="block text-xs font-semibold mb-1.5">Email</label>
                <input type="email" name="email" id="edit_email" required class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div>
                <label for="edit_phone" class="block text-xs font-semibold mb-1.5">No. WhatsApp / HP</label>
                <input type="text" name="phone" id="edit_phone" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="edit_role" class="block text-xs font-semibold mb-1.5">Peran</label>
                    <select name="role" id="edit_role" required data-no-searchable class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                        <option value="technician">Teknisi</option>
                        <option value="operator">Operator</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div>
                    <label for="edit_is_active" class="block text-xs font-semibold mb-1.5">Status akun</label>
                    <select name="is_active" id="edit_is_active" required data-no-searchable class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                        <option value="1">Aktif</option>
                        <option value="0">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div>
                <label for="edit_technician_group_id" class="block text-xs font-semibold mb-1.5">Grup teknisi</label>
                <select name="technician_group_id" id="edit_technician_group_id" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
                    <option value="">Belum masuk grup</option>
                    @foreach($technicianGroups as $tg)
                    <option value="{{ $tg->id }}">{{ $tg->name }} ({{ $tg->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="edit_password" class="block text-xs font-semibold mb-1.5">Ganti kata sandi (opsional, min. 8 karakter)</label>
                <input type="password" id="edit_password" name="password" placeholder="Kosongkan jika tidak diubah" minlength="8" class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 gn-input text-xs">
            </div>
            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="closeEditModal()" class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">Batal</button>
                <button type="submit" class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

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

    function openEditModal(button) {
        document.getElementById('editForm').action = '/users/' + button.dataset.id;
        document.getElementById('edit_name').value = button.dataset.name;
        document.getElementById('edit_email').value = button.dataset.email;
        document.getElementById('edit_phone').value = button.dataset.phone || '';
        document.getElementById('edit_role').value = button.dataset.role;
        document.getElementById('edit_technician_group_id').value = button.dataset.groupId || '';
        document.getElementById('edit_is_active').value = button.dataset.active;
        document.getElementById('editModal').classList.remove('hidden');
    }

    function closeEditModal() {
        document.getElementById('editModal').classList.add('hidden');
    }

    function confirmDeleteUser(form, userName) {
        window.confirmAction({
            title: 'Hapus Akun Pengguna',
            message: `Hapus akun ${userName}? Akses pengguna ke sistem akan dicabut secara permanen.`,
            confirmText: 'Ya, Hapus User',
            confirmClass: 'gn-btn-danger',
            icon: 'fa-solid fa-user-xmark',
            iconBg: 'gn-status-danger',
            onConfirm: () => form.submit()
        });
    }
</script>
@endsection
