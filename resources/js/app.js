import { initSearchableSelects } from './components/searchable-select';
import { initTicketDateFilter } from './components/ticket-date-filter';

window.showToast = function (message, type = 'success', duration = 3500) {
    let container = document.getElementById('globalToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'globalToastContainer';
        container.setAttribute('aria-live', 'polite');
        container.className = 'fixed bottom-20 lg:bottom-5 right-4 z-50 flex flex-col gap-2 max-w-sm pointer-events-none';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = 'pointer-events-auto transition-opacity duration-200 opacity-0 flex items-center justify-between gap-3 px-4 py-3 rounded-xl shadow-lg border text-xs sm:text-sm font-semibold';

    let iconHtml = '';
    if (type === 'success') {
        toast.classList.add('gn-status-close');
        toast.style.borderColor = 'currentColor';
        iconHtml = '<i class="fa-solid fa-circle-check text-base" aria-hidden="true"></i>';
    } else if (type === 'error') {
        toast.classList.add('gn-status-danger');
        toast.style.borderColor = 'currentColor';
        iconHtml = '<i class="fa-solid fa-circle-exclamation text-base" aria-hidden="true"></i>';
    } else if (type === 'warning') {
        toast.classList.add('gn-status-process');
        toast.style.borderColor = 'currentColor';
        iconHtml = '<i class="fa-solid fa-triangle-exclamation text-base" aria-hidden="true"></i>';
    } else {
        toast.classList.add('gn-status-pending');
        toast.style.borderColor = 'currentColor';
        iconHtml = '<i class="fa-solid fa-circle-info text-base" aria-hidden="true"></i>';
    }

    const content = document.createElement('div');
    content.className = 'flex items-center gap-2.5';
    content.innerHTML = iconHtml;

    const textSpan = document.createElement('span');
    textSpan.className = 'leading-snug';
    textSpan.textContent = String(message ?? '');
    content.appendChild(textSpan);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
    closeBtn.className = 'w-7 h-7 flex items-center justify-center rounded-md opacity-80 hover:opacity-100';
    closeBtn.innerHTML = '<i class="fa-solid fa-xmark text-xs" aria-hidden="true"></i>';
    closeBtn.addEventListener('click', () => toast.remove());

    toast.appendChild(content);
    toast.appendChild(closeBtn);
    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.remove('opacity-0');
        toast.classList.add('opacity-100');
    });

    setTimeout(() => {
        toast.classList.remove('opacity-100');
        toast.classList.add('opacity-0');
        setTimeout(() => toast.remove(), 200);
    }, duration);
};

window.confirmAction = function ({
    title = 'Konfirmasi Tindakan',
    message = 'Apakah Anda yakin ingin melanjutkan tindakan ini?',
    confirmText = 'Ya, Lanjutkan',
    confirmClass = 'gn-btn-danger',
    icon = 'fa-solid fa-triangle-exclamation',
    iconBg = 'gn-status-danger',
    onConfirm = () => {}
} = {}) {
    const modal = document.getElementById('globalConfirmModal');
    if (!modal) {
        if (confirm(message)) {
            onConfirm();
        }
        return;
    }

    document.getElementById('globalConfirmTitle').textContent = title;
    document.getElementById('globalConfirmMessage').textContent = message;

    const iconWrapper = document.getElementById('globalConfirmIconWrapper');
    if (iconWrapper) {
        iconWrapper.className = `w-10 h-10 rounded-lg flex items-center justify-center text-base shrink-0 ${iconBg}`;
        iconWrapper.innerHTML = `<i class="${icon}" aria-hidden="true"></i>`;
    }

    const btn = document.getElementById('globalConfirmBtn');
    btn.className = `min-h-[44px] sm:min-h-[38px] px-4 py-2 text-xs ${confirmClass}`;
    btn.textContent = confirmText;

    // Clone clears listeners bound by previous confirmations.
    const newBtn = btn.cloneNode(true);
    btn.parentNode.replaceChild(newBtn, btn);

    newBtn.addEventListener('click', () => {
        closeConfirmModal();
        onConfirm();
    });

    modal.classList.remove('hidden');
    newBtn.focus();
};

window.closeConfirmModal = function () {
    const modal = document.getElementById('globalConfirmModal');
    if (modal) modal.classList.add('hidden');
};

document.addEventListener('DOMContentLoaded', () => {
    initTicketDateFilter();

    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            if (this.dataset.submitting === 'true') {
                e.preventDefault();
                return;
            }

            const submitBtn = this.querySelector('button[type="submit"]:not([data-no-loading])');
            if (submitBtn) {
                this.dataset.submitting = 'true';
                submitBtn.dataset.originalHtml = submitBtn.innerHTML;
                submitBtn.disabled = true;
                submitBtn.style.minWidth = `${submitBtn.offsetWidth}px`;

                const label = submitBtn.dataset.loadingText || 'Memproses...';
                submitBtn.innerHTML = `<i class="fa-solid fa-circle-notch fa-spin text-xs" aria-hidden="true"></i> <span>${label}</span>`;

                // Restore button if navigation does not occur (e.g. file download or blocked submit).
                setTimeout(() => {
                    this.dataset.submitting = 'false';
                    submitBtn.disabled = false;
                    if (submitBtn.dataset.originalHtml) {
                        submitBtn.innerHTML = submitBtn.dataset.originalHtml;
                    }
                }, 8000);
            }
        });
    });

    initSearchableSelects();
});
