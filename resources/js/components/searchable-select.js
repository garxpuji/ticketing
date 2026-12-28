export class SearchableSelect {
    constructor(selectElement, options = {}) {
        this.select = selectElement;
        this.options = Object.assign({
            placeholder: 'Ketik untuk mencari...',
            emptyText: 'Tidak ada pilihan yang cocok',
            autoFlip: true,
            maxHeight: 'max-h-56'
        }, options);

        if (this.select.dataset.searchableEnhanced === 'true') {
            return;
        }

        this.isOpen = false;
        this.focusedOptionIndex = -1;
        this.init();
    }

    init() {
        this.select.dataset.searchableEnhanced = 'true';

        // Visually hide native select without display:none so form submission and validation stay active.
        this.select.style.position = 'absolute';
        this.select.style.width = '1px';
        this.select.style.height = '1px';
        this.select.style.padding = '0';
        this.select.style.margin = '-1px';
        this.select.style.overflow = 'hidden';
        this.select.style.clip = 'rect(0, 0, 0, 0)';
        this.select.style.whiteSpace = 'nowrap';
        this.select.style.border = '0';
        this.select.tabIndex = -1;

        const isFullWidth = this.select.classList.contains('w-full');

        this.wrapper = document.createElement('div');
        this.wrapper.className = isFullWidth
            ? 'relative block w-full min-w-0 searchable-select-wrapper text-left'
            : 'relative inline-block searchable-select-wrapper text-left';

        this.select.parentNode.insertBefore(this.wrapper, this.select);
        this.wrapper.appendChild(this.select);

        this.btn = document.createElement('button');
        this.btn.type = 'button';
        this.btn.className = isFullWidth
            ? 'searchable-select-btn gn-input flex items-center justify-between gap-2.5 w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 text-xs font-medium text-left transition-colors'
            : 'searchable-select-btn gn-input inline-flex items-center justify-between gap-2.5 min-w-[170px] min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-xs font-medium text-left transition-colors';

        this.btn.setAttribute('aria-haspopup', 'listbox');
        this.btn.setAttribute('aria-expanded', 'false');

        this.labelSpan = document.createElement('span');
        this.labelSpan.className = 'truncate block';

        this.chevron = document.createElement('i');
        this.chevron.className = 'fa-solid fa-chevron-down text-[10px] gn-muted shrink-0 ml-1 transition-transform duration-150';
        this.chevron.setAttribute('aria-hidden', 'true');

        this.btn.appendChild(this.labelSpan);
        this.btn.appendChild(this.chevron);
        this.wrapper.appendChild(this.btn);

        this.panel = document.createElement('div');
        this.panel.className = 'searchable-select-panel gn-surface hidden absolute left-0 top-full mt-1.5 w-full min-w-[220px] max-w-[95vw] shadow-xl z-[99999] overflow-hidden';
        this.panel.setAttribute('role', 'listbox');

        const searchHeader = document.createElement('div');
        searchHeader.className = 'p-2 border-b';
        searchHeader.style.backgroundColor = 'var(--gn-surface-alt)';
        searchHeader.style.borderColor = 'var(--gn-line)';

        const searchRel = document.createElement('div');
        searchRel.className = 'relative flex items-center';

        const searchIcon = document.createElement('i');
        searchIcon.className = 'fa-solid fa-magnifying-glass absolute left-2.5 gn-muted text-xs pointer-events-none';
        searchIcon.setAttribute('aria-hidden', 'true');

        this.searchInput = document.createElement('input');
        this.searchInput.type = 'text';
        this.searchInput.autocomplete = 'off';
        this.searchInput.placeholder = this.options.placeholder;
        this.searchInput.setAttribute('aria-label', this.options.placeholder);
        this.searchInput.className = 'w-full pl-7 pr-7 py-1.5 min-h-[36px] gn-input text-xs font-medium';

        this.clearBtn = document.createElement('button');
        this.clearBtn.type = 'button';
        this.clearBtn.setAttribute('aria-label', 'Bersihkan pencarian');
        this.clearBtn.className = 'hidden absolute right-2 gn-muted text-xs p-1';
        this.clearBtn.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';

        searchRel.appendChild(searchIcon);
        searchRel.appendChild(this.searchInput);
        searchRel.appendChild(this.clearBtn);
        searchHeader.appendChild(searchRel);
        this.panel.appendChild(searchHeader);

        this.optionsList = document.createElement('div');
        this.optionsList.className = `options-list ${this.options.maxHeight} overflow-y-auto py-1`;
        this.panel.appendChild(this.optionsList);

        this.emptyState = document.createElement('div');
        this.emptyState.className = 'hidden px-4 py-3 text-center text-xs gn-muted';
        this.emptyState.textContent = this.options.emptyText;
        this.panel.appendChild(this.emptyState);

        this.wrapper.appendChild(this.panel);

        this.renderOptions();
        this.updateButtonLabel();
        this.bindEvents();
        this.interceptValueChanges();
        this.observeDOM();
    }

    styleOptionRow(row, isSelected) {
        row.setAttribute('aria-selected', isSelected ? 'true' : 'false');
        row.className = 'option-row px-3 py-2 flex items-center justify-between text-xs transition-colors';
        row.style.backgroundColor = isSelected ? 'var(--gn-navy-tint)' : 'transparent';
        row.style.color = isSelected ? 'var(--gn-navy-ink)' : 'var(--gn-ink)';
        row.style.fontWeight = isSelected ? '700' : '500';
    }

    renderOptions() {
        this.optionsList.innerHTML = '';
        const options = Array.from(this.select.options);

        options.forEach((opt, idx) => {
            const row = document.createElement('div');
            const isSelected = opt.selected;
            const text = opt.textContent.trim() || opt.value || '(Kosong)';

            this.styleOptionRow(row, isSelected);
            if (opt.disabled) {
                row.style.opacity = '0.5';
                row.style.pointerEvents = 'none';
            }

            row.dataset.index = idx;
            row.dataset.value = opt.value;
            row.dataset.search = (text + ' ' + opt.value).toLowerCase();
            row.setAttribute('role', 'option');

            const span = document.createElement('span');
            span.className = 'truncate pr-2';
            span.textContent = text;
            row.appendChild(span);

            if (isSelected) {
                const check = document.createElement('i');
                check.className = 'fa-solid fa-check text-xs shrink-0 checkmark-icon';
                check.setAttribute('aria-hidden', 'true');
                row.appendChild(check);
            }

            row.addEventListener('mouseenter', () => {
                if (row.getAttribute('aria-selected') !== 'true') {
                    row.style.backgroundColor = 'var(--gn-surface-alt)';
                }
            });
            row.addEventListener('mouseleave', () => {
                if (row.getAttribute('aria-selected') !== 'true') {
                    row.style.backgroundColor = 'transparent';
                }
            });
            row.addEventListener('click', (e) => {
                e.stopPropagation();
                if (opt.disabled) return;
                this.selectOptionByIndex(idx);
            });

            this.optionsList.appendChild(row);
        });

        this.updateButtonLabel();
    }

    updateButtonLabel() {
        const selectedOpt = this.select.options[this.select.selectedIndex];
        if (selectedOpt) {
            this.labelSpan.textContent = selectedOpt.textContent.trim() || selectedOpt.value || 'Pilih...';
        } else {
            this.labelSpan.textContent = this.select.getAttribute('placeholder') || 'Pilih...';
        }
    }

    selectOptionByIndex(idx) {
        if (idx < 0 || idx >= this.select.options.length) return;

        const option = this.select.options[idx];
        if (option.disabled) return;

        this.select.selectedIndex = idx;
        this.syncFromSelect();

        this.select.dispatchEvent(new Event('change', { bubbles: true }));
        this.select.dispatchEvent(new Event('input', { bubbles: true }));

        this.close();
        this.btn.focus();
    }

    selectOptionByValue(value) {
        const idx = Array.from(this.select.options).findIndex(opt => String(opt.value) === String(value));
        if (idx !== -1) {
            this.selectOptionByIndex(idx);
        }
    }

    syncFromSelect() {
        const selectedIdx = this.select.selectedIndex;
        this.updateButtonLabel();

        const rows = this.optionsList.querySelectorAll('.option-row');
        rows.forEach((row, rIdx) => {
            const isMatch = rIdx === selectedIdx;
            this.styleOptionRow(row, isMatch);
            const existingCheck = row.querySelector('.checkmark-icon');
            if (isMatch && !existingCheck) {
                const check = document.createElement('i');
                check.className = 'fa-solid fa-check text-xs shrink-0 checkmark-icon';
                check.setAttribute('aria-hidden', 'true');
                row.appendChild(check);
            } else if (!isMatch && existingCheck) {
                existingCheck.remove();
            }
        });
    }

    open() {
        if (this.isOpen) return;

        document.querySelectorAll('.searchable-select-panel:not(.hidden)').forEach(p => {
            p.classList.add('hidden');
            const otherWrapper = p.closest('.searchable-select-wrapper');
            if (otherWrapper) otherWrapper.style.zIndex = '';
            const otherBtn = p.parentElement?.querySelector('.searchable-select-btn');
            const otherChev = p.parentElement?.querySelector('.fa-chevron-down');
            if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
            if (otherChev) otherChev.style.transform = 'rotate(0deg)';
        });

        this.wrapper.style.zIndex = '60';
        this.panel.classList.remove('hidden');
        this.btn.setAttribute('aria-expanded', 'true');
        this.chevron.style.transform = 'rotate(180deg)';
        this.isOpen = true;

        if (this.options.autoFlip) {
            const rect = this.wrapper.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom;
            const spaceAbove = rect.top;

            if (spaceBelow < 280 && spaceAbove > spaceBelow) {
                this.panel.classList.remove('top-full', 'mt-1.5');
                this.panel.classList.add('bottom-full', 'mb-1.5');
            } else {
                this.panel.classList.remove('bottom-full', 'mb-1.5');
                this.panel.classList.add('top-full', 'mt-1.5');
            }
        }

        this.searchInput.value = '';
        this.filterOptions('');
        requestAnimationFrame(() => { if (this.isOpen) this.searchInput.focus(); });

        const selectedRow = this.optionsList.querySelector('[aria-selected="true"]');
        if (selectedRow) {
            selectedRow.scrollIntoView({ block: 'nearest' });
        }
    }

    close() {
        if (!this.isOpen) return;
        this.panel.classList.add('hidden');
        this.btn.setAttribute('aria-expanded', 'false');
        this.chevron.style.transform = 'rotate(0deg)';
        this.wrapper.style.zIndex = '';
        this.isOpen = false;
        this.focusedOptionIndex = -1;
    }

    toggle() {
        if (this.isOpen) {
            this.close();
        } else {
            this.open();
        }
    }

    filterOptions(query) {
        const q = (query || '').toLowerCase().trim();
        const rows = this.optionsList.querySelectorAll('.option-row');
        let matchCount = 0;

        if (this.clearBtn) {
            this.clearBtn.classList.toggle('hidden', q.length === 0);
        }

        rows.forEach(row => {
            const text = row.dataset.search || '';
            if (!q || text.includes(q)) {
                row.style.display = 'flex';
                matchCount++;
            } else {
                row.style.display = 'none';
            }
        });

        this.emptyState.classList.toggle('hidden', matchCount > 0);
    }

    bindEvents() {
        this.btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.toggle();
        });

        this.searchInput.addEventListener('input', (e) => {
            this.filterOptions(e.target.value);
            this.focusedOptionIndex = -1;
        });

        this.clearBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            this.searchInput.value = '';
            this.filterOptions('');
            this.searchInput.focus();
        });

        this.wrapper.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape' || !this.isOpen) return;
            e.preventDefault();
            this.close();
            this.btn.focus();
        });

        this.searchInput.addEventListener('keydown', (e) => {
            const visibleRows = Array.from(this.optionsList.querySelectorAll('.option-row')).filter(r => r.style.display !== 'none');

            if (e.key === 'ArrowDown' && visibleRows.length > 0) {
                e.preventDefault();
                this.focusedOptionIndex = Math.min(this.focusedOptionIndex + 1, visibleRows.length - 1);
                this.highlightRow(visibleRows[this.focusedOptionIndex]);
            } else if (e.key === 'ArrowUp' && visibleRows.length > 0) {
                e.preventDefault();
                this.focusedOptionIndex = Math.max(this.focusedOptionIndex - 1, 0);
                this.highlightRow(visibleRows[this.focusedOptionIndex]);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (visibleRows.length === 1) {
                    this.selectOptionByIndex(parseInt(visibleRows[0].dataset.index, 10));
                } else if (this.focusedOptionIndex >= 0 && visibleRows[this.focusedOptionIndex]) {
                    this.selectOptionByIndex(parseInt(visibleRows[this.focusedOptionIndex].dataset.index, 10));
                }
            }
        });

        document.addEventListener('click', (e) => {
            if (!this.wrapper.contains(e.target)) {
                this.close();
            }
        });

        this.select.addEventListener('change', () => {
            this.syncFromSelect();
        });
    }

    highlightRow(row) {
        if (!row) return;
        this.optionsList.querySelectorAll('.option-row').forEach(r => {
            r.style.outline = '';
        });
        row.style.outline = '2px solid var(--gn-focus)';
        row.style.outlineOffset = '-2px';
        row.scrollIntoView({ block: 'nearest' });
    }

    interceptValueChanges() {
        const select = this.select;
        const self = this;
        const originalDescriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

        if (originalDescriptor) {
            Object.defineProperty(select, 'value', {
                get() {
                    return originalDescriptor.get.call(this);
                },
                set(val) {
                    originalDescriptor.set.call(this, val);
                    self.syncFromSelect();
                },
                configurable: true
            });
        }
    }

    observeDOM() {
        const observer = new MutationObserver(() => {
            this.renderOptions();
        });

        observer.observe(this.select, {
            childList: true,
            subtree: true
        });
    }
}

export function initSearchableSelects(scope = document) {
    const selects = scope.querySelectorAll('select:not([data-no-searchable]):not([multiple])');
    selects.forEach(select => {
        if (select.dataset.searchableEnhanced === 'true') return;
        new SearchableSelect(select);
    });
}

if (typeof window !== 'undefined') {
    window.SearchableSelect = SearchableSelect;
    window.initSearchableSelects = initSearchableSelects;
    window.syncSearchableSelect = function (selectElement) {
        if (typeof selectElement === 'string') {
            selectElement = document.querySelector(selectElement);
        }
        if (selectElement && selectElement.dispatchEvent) {
            selectElement.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };
}
