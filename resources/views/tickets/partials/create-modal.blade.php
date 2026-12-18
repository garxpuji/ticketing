@if(in_array($user->role, ['admin', 'operator']))
<dialog id="createTicketModal"
    aria-modal="true"
    aria-labelledby="createTicketModalTitle"
    data-live-search-url="{{ route('customers.liveSearch') }}"
    data-total-customers="{{ number_format($totalCustomersCount ?? 0) }}"
    class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-950/60">
    <div class="gn-surface shadow-2xl max-w-2xl w-full max-h-[90dvh] overflow-y-auto p-5 sm:p-6">
        <div class="flex items-center justify-between border-b pb-3.5 mb-4" style="border-color: var(--gn-line);">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                    <i class="fa-solid fa-ticket text-sm" aria-hidden="true"></i>
                </div>
                <h2 id="createTicketModalTitle" class="text-base font-bold">Tambah Tiket Baru</h2>
            </div>
            <button type="button"
                onclick="document.getElementById('createTicketModal').close()"
                aria-label="Tutup dialog tambah tiket"
                class="min-w-[40px] min-h-[40px] rounded-lg gn-btn-secondary flex items-center justify-center">
                <i class="fa-solid fa-xmark text-sm" aria-hidden="true"></i>
            </button>
        </div>

        <form action="{{ route('tickets.store') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="latitude" id="customerLatitude" value="{{ old('latitude') }}">
            <input type="hidden" name="longitude" id="customerLongitude" value="{{ old('longitude') }}">

            <div class="relative" id="customerLiveSearchContainer">
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <label for="customerSearchBox" class="block text-xs font-semibold">
                        Cari dari database pelanggan
                    </label>
                    <span id="customerCountBadge" class="text-[11px] font-semibold px-2 py-0.5 rounded-md tabular-nums" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">
                        {{ number_format($totalCustomersCount ?? 0) }} pelanggan
                    </span>
                </div>

                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 gn-muted pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                    </span>
                    <input type="text"
                        id="customerSearchBox"
                        placeholder="Ketik nama atau ID pelanggan..."
                        autocomplete="off"
                        onfocus="handleCustomerSearchFocus()"
                        oninput="handleCustomerLiveSearch(this.value)"
                        onkeydown="handleCustomerSearchKeydown(event)"
                        class="w-full pl-8 pr-10 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <button type="button"
                        id="clearCustomerSearchBtn"
                        onclick="clearCustomerSearchBox()"
                        aria-label="Hapus pencarian pelanggan"
                        class="hidden absolute inset-y-0 right-1 flex items-center justify-center w-9 gn-muted">
                        <i class="fa-solid fa-xmark text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <div id="selectedCustomerBanner" class="hidden mt-2 p-3 rounded-lg border flex items-center justify-between gap-2 text-xs" style="background-color: var(--gn-navy-tint); border-color: var(--gn-navy-ink);">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-8 h-8 rounded-lg text-white flex items-center justify-center shrink-0 text-xs" style="background-color: var(--gn-navy);">
                            <i class="fa-solid fa-user-check" aria-hidden="true"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span id="selectedCustName" class="font-bold"></span>
                                <span id="selectedCustId" class="text-[11px] font-mono px-1.5 py-0.5 rounded gn-surface-alt"></span>
                            </div>
                            <div class="text-[11px] gn-muted flex items-center gap-2 mt-0.5">
                                <span id="selectedCustPhone"></span>
                                <span id="selectedCustOdp" class="hidden font-mono text-[10px] px-1.5 py-0.5 rounded gn-surface-alt"></span>
                            </div>
                        </div>
                    </div>
                    <button type="button"
                        onclick="resetCustomerSelection()"
                        class="min-h-[36px] px-2.5 py-1 text-xs font-semibold rounded-lg gn-btn-secondary shrink-0">
                        Ganti
                    </button>
                </div>

                <div id="customerLiveSearchResults"
                    class="hidden absolute z-50 left-0 right-0 mt-1.5 max-h-64 overflow-y-auto gn-surface shadow-xl divide-y"
                    style="border-color: var(--gn-control-border);"></div>
            </div>

            <div>
                <label for="createTicketBilling" class="block text-xs font-semibold mb-1.5">Aplikasi billing Gayuh <span style="color: var(--gn-danger-ink);">*</span></label>
                <select id="createTicketBilling"
                    name="billing_instance_id"
                    required
                    onchange="fetchCustomersFromSelectedBilling(this.value)"
                    class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <option value="" data-count="{{ (int) ($totalCustomersCount ?? 0) }}">Pilih billing</option>
                    @foreach($tenants as $t)
                    <option value="{{ $t->id }}" data-count="{{ (int) ($t->customers_count ?? 0) }}" {{ old('billing_instance_id') == $t->id ? 'selected' : '' }}>
                        {{ $t->tenant_code }} - {{ $t->name }} ({{ number_format($t->customers_count ?? 0) }} pelanggan)
                    </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="createTicketCustomerName" class="block text-xs font-semibold mb-1.5">Nama pelanggan <span style="color: var(--gn-danger-ink);">*</span></label>
                    <input type="text" id="createTicketCustomerName" name="customer_name" required value="{{ old('customer_name') }}" placeholder="Nama pelanggan"
                        class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
                <div>
                    <label for="createTicketNoServices" class="block text-xs font-semibold mb-1.5">No. layanan / ID <span style="color: var(--gn-danger-ink);">*</span></label>
                    <input type="text" id="createTicketNoServices" name="no_services" required value="{{ old('no_services') }}" placeholder="00141"
                        class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="createTicketPhone" class="block text-xs font-semibold mb-1.5">No. telepon / WhatsApp</label>
                    <input type="text" id="createTicketPhone" name="customer_phone" value="{{ old('customer_phone') }}" placeholder="08xxxxxxxxxx"
                        class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
                <div>
                    <label for="createTicketCategory" class="block text-xs font-semibold mb-1.5">Kategori masalah</label>
                    <input type="text" id="createTicketCategory" name="category_name" value="{{ old('category_name') }}" placeholder="Kabel FO putus, ONT merah..."
                        class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                </div>
            </div>

            @if(isset($technicianGroups) && $technicianGroups->isNotEmpty())
            <div>
                <label for="createTicketGroup" class="block text-xs font-semibold mb-1.5">Grup teknisi (notifikasi Telegram)</label>
                <select id="createTicketGroup" name="technician_group_id" class="w-full px-3 py-2 min-h-[44px] sm:min-h-[40px] gn-input text-xs">
                    <option value="">Otomatis sesuai penugasan teknisi / grup global</option>
                    @foreach($technicianGroups as $tg)
                    <option value="{{ $tg->id }}" {{ old('technician_group_id') == $tg->id ? 'selected' : '' }}>
                        {{ $tg->name }} ({{ $tg->code }})
                    </option>
                    @endforeach
                </select>
            </div>
            @endif

            <div>
                <label for="createTicketAddress" class="block text-xs font-semibold mb-1.5">Alamat pelanggan</label>
                <textarea id="createTicketAddress" name="customer_address" rows="2" placeholder="Alamat lengkap pelanggan"
                    class="w-full px-3 py-2 gn-input text-xs">{{ old('customer_address') }}</textarea>
            </div>

            <div>
                <label for="createTicketProblem" class="block text-xs font-semibold mb-1.5">Deskripsi laporan masalah <span style="color: var(--gn-danger-ink);">*</span></label>
                <textarea id="createTicketProblem" name="problem_description" rows="3" required placeholder="Jelaskan kendala pelanggan..."
                    class="w-full px-3 py-2 gn-input text-xs">{{ old('problem_description') }}</textarea>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-3 border-t" style="border-color: var(--gn-line);">
                <button type="button" onclick="document.getElementById('createTicketModal').close()"
                    class="min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs gn-btn-secondary">
                    Batal
                </button>
                <button type="submit"
                    data-loading-text="Menyimpan tiket..."
                    class="min-h-[44px] sm:min-h-[40px] px-5 py-2 text-xs gn-btn-primary">
                    Simpan & Buat Tiket
                </button>
            </div>
        </form>
    </div>
</dialog>

<script>
    let currentSearchResults = [];
    let activeHighlightedIndex = -1;
    let liveSearchDebounceTimer = null;
    let liveSearchAbortController = null;
    let activeSelectedCustomer = null;

    function escapeHtml(text) {
        if (!text) return '';
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    function highlightKeyword(text, keyword) {
        if (!text) return '';
        if (!keyword) return escapeHtml(text);
        const safeText = escapeHtml(text);
        const safeKw = keyword.trim().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (!safeKw) return safeText;
        return safeText.replace(new RegExp(`(${safeKw})`, 'gi'), '<mark class="px-0.5 rounded font-semibold gn-status-process">$1</mark>');
    }

    function handleCustomerLiveSearch(query) {
        const clearBtn = document.getElementById('clearCustomerSearchBtn');
        const resultsBox = document.getElementById('customerLiveSearchResults');
        const badge = document.getElementById('customerCountBadge');
        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const selectedOpt = billingSelect ? billingSelect.selectedOptions[0] : null;

        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !(query && query.trim() !== ''));
        }

        clearTimeout(liveSearchDebounceTimer);
        const q = (query || '').trim();
        if (q === '') {
            if (resultsBox) resultsBox.classList.add('hidden');
            if (badge) {
                const defaultTotal = document.getElementById('createTicketModal')?.dataset.totalCustomers || '0';
                badge.textContent = selectedOpt && selectedOpt.dataset.count
                    ? `${parseInt(selectedOpt.dataset.count, 10).toLocaleString()} pelanggan`
                    : `${defaultTotal} pelanggan`;
            }
            currentSearchResults = [];
            activeHighlightedIndex = -1;
            return;
        }

        liveSearchDebounceTimer = setTimeout(() => performCustomerSearch(q), 180);
    }

    function performCustomerSearch(query) {
        const resultsBox = document.getElementById('customerLiveSearchResults');
        const badge = document.getElementById('customerCountBadge');
        if (!resultsBox) return;

        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const billingId = billingSelect ? billingSelect.value : '';

        if (liveSearchAbortController) liveSearchAbortController.abort();
        liveSearchAbortController = new AbortController();

        resultsBox.innerHTML = '<div class="p-3 text-center text-xs gn-muted"><i class="fa-solid fa-spinner fa-spin mr-1.5" aria-hidden="true"></i> Mencari database pelanggan...</div>';
        resultsBox.classList.remove('hidden');

        const modalEl = document.getElementById('createTicketModal');
        const liveSearchUrl = modalEl?.dataset.liveSearchUrl || '/customers/live-search';
        const defaultTotal = modalEl?.dataset.totalCustomers || '0';
        let url = `${liveSearchUrl}?q=${encodeURIComponent(query || '')}`;
        if (billingId && billingId !== 'all') {
            url += `&billing_id=${encodeURIComponent(billingId)}`;
        }

        fetch(url, {
            signal: liveSearchAbortController.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            currentSearchResults = data.customers || [];
            activeHighlightedIndex = -1;

            if (badge) {
                if (query && query.trim() !== '') {
                    badge.textContent = `${data.total} ditemukan`;
                } else {
                    badge.textContent = `${data.total || defaultTotal} pelanggan`;
                }
            }

            if (currentSearchResults.length === 0) {
                const billingText = billingSelect && billingSelect.selectedOptions.length > 0 && billingSelect.value
                    ? ` di billing [${billingSelect.selectedOptions[0].text.trim()}]`
                    : '';
                resultsBox.innerHTML = `<div class="p-4 text-center text-xs gn-muted">Tidak ditemukan pelanggan${query ? ` untuk "${escapeHtml(query)}"` : ''}${billingText}.</div>`;
                resultsBox.classList.remove('hidden');
                return;
            }

            const visibleItems = currentSearchResults.slice(0, 20);
            let html = '';
            visibleItems.forEach((cust, index) => {
                const nameHtml = highlightKeyword(cust.customer_name || 'Tanpa Nama', query || '');
                const idHtml = highlightKeyword(cust.no_services || '', query || '');
                const phoneHtml = highlightKeyword(cust.customer_phone || '-', query || '');
                const status = customerStatus(cust.status);

                html += `
                    <button type="button"
                        class="live-search-item w-full text-left px-3 py-2.5 flex items-center justify-between gap-3 text-xs transition-colors hover:bg-slate-100 dark:hover:bg-slate-800"
                        data-index="${index}"
                        onclick="selectCustomerByIndex(${index})">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-bold">${nameHtml}</span>
                                <span class="font-mono text-[11px] gn-surface-alt px-1.5 py-0.5">${idHtml}</span>
                                ${cust.billing_tenant ? `<span class="text-[10px] font-semibold font-mono px-1.5 py-0.5 rounded" style="background-color: var(--gn-navy-tint); color: var(--gn-navy-ink);">${escapeHtml(cust.billing_tenant)}</span>` : ''}
                            </div>
                            <div class="text-[11px] gn-muted flex items-center gap-2 mt-0.5 flex-wrap">
                                <span>${phoneHtml}</span>
                                ${cust.odp_name && cust.odp_name !== '-' ? `<span class="font-mono">ODP: ${escapeHtml(cust.odp_name)}</span>` : ''}
                            </div>
                        </div>
                        ${cust.status ? `<span class="text-[10px] font-semibold px-2 py-0.5 rounded-md shrink-0 ${status.badge}">${escapeHtml(status.label)}</span>` : ''}
                    </button>`;
            });

            const total = Number(data.total) || currentSearchResults.length;
            if (total > visibleItems.length) {
                html += `<div class="px-3 py-2 gn-surface-alt text-center text-[11px] gn-muted">Menampilkan ${visibleItems.length} dari ${total} pelanggan. Perjelas nama atau nomor layanan.</div>`;
            }

            resultsBox.innerHTML = html;
            resultsBox.classList.remove('hidden');
        })
        .catch(err => {
            if (err.name !== 'AbortError') {
                resultsBox.innerHTML = '<div class="p-3 text-center text-xs gn-status-danger">Gagal memuat data pelanggan. Coba ulangi pencarian.</div>';
            }
        });
    }

    function handleCustomerSearchFocus() {
        const input = document.getElementById('customerSearchBox');
        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const billingId = billingSelect ? billingSelect.value : '';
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
            selectCustomerByIndex(activeHighlightedIndex >= 0 ? activeHighlightedIndex : 0);
        }
    }

    function updateHighlightedItem(items) {
        items.forEach((item, idx) => {
            item.style.outline = idx === activeHighlightedIndex ? '2px solid var(--gn-focus)' : '';
            item.style.outlineOffset = '-2px';
            if (idx === activeHighlightedIndex) item.scrollIntoView({ block: 'nearest' });
        });
    }

    function selectCustomerByIndex(index) {
        if (index < 0 || index >= currentSearchResults.length) return;
        applyCustomerSelection(currentSearchResults[index]);
    }

    function applyCustomerSelection(cust) {
        if (!cust) return;
        activeSelectedCustomer = cust;

        const fields = {
            'input[name="no_services"]': cust.no_services || '',
            'input[name="customer_name"]': cust.customer_name || '',
            'input[name="customer_phone"]': cust.customer_phone || '',
            'textarea[name="customer_address"]': cust.customer_address || '',
        };
        Object.entries(fields).forEach(([sel, val]) => {
            const el = document.querySelector(`#createTicketModal ${sel}`);
            if (el) el.value = val;
        });

        const selectBilling = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        if (selectBilling && cust.billing_instance_id) {
            selectBilling.value = cust.billing_instance_id;
            fetchCustomersFromSelectedBilling(cust.billing_instance_id, false);
        }

        const inputLat = document.getElementById('customerLatitude');
        const inputLng = document.getElementById('customerLongitude');
        if (inputLat && cust.latitude) inputLat.value = cust.latitude;
        if (inputLng && cust.longitude) inputLng.value = cust.longitude;

        const nameEl = document.getElementById('selectedCustName');
        const idEl = document.getElementById('selectedCustId');
        const phoneEl = document.getElementById('selectedCustPhone');
        const odpEl = document.getElementById('selectedCustOdp');
        if (nameEl) nameEl.textContent = cust.customer_name || 'Tanpa Nama';
        if (idEl) idEl.textContent = cust.no_services ? `ID: ${cust.no_services}` : '';
        if (phoneEl) phoneEl.textContent = cust.customer_phone ? `WA: ${cust.customer_phone}` : '';
        if (odpEl) {
            odpEl.textContent = cust.odp_name ? `ODP: ${cust.odp_name}` : '';
            odpEl.classList.toggle('hidden', !cust.odp_name);
        }

        document.getElementById('selectedCustomerBanner')?.classList.remove('hidden');
        const searchBox = document.getElementById('customerSearchBox');
        if (searchBox) searchBox.value = `${cust.no_services || ''} - ${cust.customer_name || ''}`;
        document.getElementById('clearCustomerSearchBtn')?.classList.remove('hidden');
        document.getElementById('customerLiveSearchResults')?.classList.add('hidden');
    }

    function resetCustomerSelection(focusSearch = true) {
        activeSelectedCustomer = null;
        document.getElementById('selectedCustomerBanner')?.classList.add('hidden');

        const searchBox = document.getElementById('customerSearchBox');
        if (searchBox) {
            searchBox.value = '';
            if (focusSearch) searchBox.focus();
        }
        document.getElementById('clearCustomerSearchBtn')?.classList.add('hidden');
        document.getElementById('customerLiveSearchResults')?.classList.add('hidden');

        ['input[name="no_services"]', 'input[name="customer_name"]', 'input[name="customer_phone"]', 'textarea[name="customer_address"]'].forEach(sel => {
            const el = document.querySelector(`#createTicketModal ${sel}`);
            if (el) el.value = '';
        });
        const lat = document.getElementById('customerLatitude');
        const lng = document.getElementById('customerLongitude');
        if (lat) lat.value = '';
        if (lng) lng.value = '';
    }

    function clearCustomerSearchBox() {
        resetCustomerSelection();
    }

    function hideCustomerResults() {
        clearTimeout(liveSearchDebounceTimer);
        liveSearchAbortController?.abort();
        document.getElementById('customerLiveSearchResults').classList.add('hidden');
    }

    const ticketDialog = document.getElementById('createTicketModal');
    ticketDialog.addEventListener('close', hideCustomerResults);
    ticketDialog.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented) return;
        const results = document.getElementById('customerLiveSearchResults');
        if (results.classList.contains('hidden')) return;
        event.preventDefault();
        if (results.contains(event.target)) document.getElementById('customerSearchBox').focus();
        hideCustomerResults();
    });

    document.addEventListener('click', function(e) {
        const container = document.getElementById('customerLiveSearchContainer');
        const resultsBox = document.getElementById('customerLiveSearchResults');
        if (container && resultsBox && !container.contains(e.target)) {
            hideCustomerResults();
        }
    });

    function fetchCustomersFromSelectedBilling(billingId, triggerSearch = true) {
        const billingSelect = document.querySelector('#createTicketModal select[name="billing_instance_id"]');
        const badge = document.getElementById('customerCountBadge');
        const searchBox = document.getElementById('customerSearchBox');
        const selectedOpt = billingSelect ? billingSelect.selectedOptions[0] : null;

        if (badge) {
            const defaultTotal = document.getElementById('createTicketModal')?.dataset.totalCustomers || '0';
            badge.textContent = selectedOpt && selectedOpt.dataset.count
                ? `${parseInt(selectedOpt.dataset.count, 10).toLocaleString()} pelanggan`
                : `${defaultTotal} pelanggan`;
        }

        if (activeSelectedCustomer && billingId && activeSelectedCustomer.billing_instance_id != billingId) {
            resetCustomerSelection(false);
        }

        if (!triggerSearch) return;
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
        document.getElementById('createTicketModal')?.showModal();
    });
</script>
@endif
@endif
