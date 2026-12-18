import { initSearchableSelects } from './components/searchable-select';
import { initTicketDateFilter } from './components/ticket-date-filter';

window.toggleTheme = function () {
    const root = document.documentElement;
    root.dataset.themeToggled = '';
    const dark = root.classList.toggle('dark');
    localStorage.setItem('theme', dark ? 'dark' : 'light');
    window.dispatchEvent(new Event('gayuhnet:theme'));
};

window.customerStatus = function (value) {
    switch (String(value).toLowerCase()) {
        case 'aktif':
        case 'active':
            return { label: 'Aktif', badge: 'gn-status-close' };
        case 'isolir':
        case 'isolated':
            return { label: 'Isolir', badge: 'gn-status-orange' };
        case 'free':
            return { label: 'Free', badge: 'gn-status-pending' };
        case 'inactive':
        case 'nonaktif':
            return { label: 'Nonaktif', badge: 'gn-status-danger' };
        default:
            return { label: value || 'Belum diketahui', badge: 'gn-surface-alt' };
    }
};

window.showToast = function (message, type = 'success', duration = 3500) {
    let container = document.getElementById('globalToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'globalToastContainer';
        container.setAttribute('aria-live', 'polite');
        container.className = 'fixed bottom-20 lg:bottom-5 right-4 z-50 flex flex-col gap-2 max-w-sm pointer-events-none';
        document.body.appendChild(container);
    }
    const host = document.activeElement?.closest('dialog[open]') || document.body;
    if (container.parentElement !== host) host.appendChild(container);

    const toast = document.createElement('div');
    toast.className = 'pointer-events-auto gn-toast flex items-center justify-between gap-3 px-4 py-3 rounded-xl shadow-lg border text-xs sm:text-sm font-semibold';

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
    function dismiss() {
        if (toast.classList.contains('is-leaving')) return;
        clearTimeout(timer);
        toast.classList.add('is-leaving');
        Promise.allSettled(toast.getAnimations().map(animation => animation.finished))
            .then(() => toast.remove());
    }
    const timer = setTimeout(dismiss, duration);
    closeBtn.addEventListener('click', dismiss);

    toast.appendChild(content);
    toast.appendChild(closeBtn);
    container.appendChild(toast);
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

    modal.showModal();
};

window.closeConfirmModal = function () {
    const modal = document.getElementById('globalConfirmModal');
    modal?.close();
};

function initMobilePanels() {
    const motion = matchMedia('(width < 40rem) and (prefers-reduced-motion: no-preference)');
    document.querySelectorAll('[data-mobile-toggle]').forEach(button => {
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        let animation;
        function reset() {
            animation?.cancel();
            animation = null;
            panel.classList.remove('gn-collapsing');
            panel.inert = false;
        }

        motion.addEventListener('change', reset);
        button.hidden = false;
        button.addEventListener('click', () => {
            const opening = button.getAttribute('aria-expanded') !== 'true';
            const start = panel.getBoundingClientRect().height;
            const opacity = opening && !animation ? 0.45 : getComputedStyle(panel).opacity;
            reset();
            button.setAttribute('aria-expanded', String(opening));
            if (!motion.matches) return;

            // Keep the closing panel in the layout until its height reaches zero.
            panel.classList.toggle('gn-collapsing', !opening);
            panel.inert = !opening;
            const end = opening ? panel.scrollHeight : 0;
            animation = panel.animate([
                { height: start + 'px', overflow: 'clip', opacity },
                { height: end + 'px', overflow: 'clip', opacity: opening ? 1 : 0.45 },
            ], { duration: 200, easing: 'ease-out', fill: 'both' });
            animation.onfinish = event => {
                if (event.target === animation) reset();
            };
        });
    });
}

// Keep Tab inside the active dialog, including nested confirmations.
document.addEventListener('keydown', event => {
    if (event.key !== 'Tab' || event.defaultPrevented) return;
    const dialog = event.target.closest('dialog[open]');
    if (!dialog) return;
    const controls = [...dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')]
        .filter(el => el.tabIndex >= 0 && !el.matches(':disabled') && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
    const first = controls[0];
    const last = controls.at(-1);
    if (event.target === dialog || event.target === (event.shiftKey ? first : last)) {
        event.preventDefault();
        (event.shiftKey ? last : first)?.focus();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    initTicketDateFilter();
    initMobilePanels();

    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            if (this.dataset.submitting === 'true') {
                e.preventDefault();
                return;
            }

            const submitBtn = e.submitter || this.querySelector('button[type="submit"]');
            if (!(submitBtn instanceof HTMLButtonElement) || submitBtn.hasAttribute('data-no-loading')) return;

            const content = [...submitBtn.childNodes];
            const minWidth = submitBtn.style.minWidth;
            const hasLabel = submitBtn.textContent.trim() !== '';
            this.dataset.submitting = 'true';
            submitBtn.style.minWidth = `${submitBtn.offsetWidth}px`;
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');

            const spinner = document.createElement('i');
            spinner.className = 'fa-solid fa-circle-notch fa-spin text-xs';
            spinner.setAttribute('aria-hidden', 'true');
            submitBtn.replaceChildren(spinner);
            if (hasLabel) submitBtn.append(' ' + (submitBtn.dataset.loadingText || 'Memproses...'));

            // Downloads and back/forward navigation can leave the current page in place.
            const restore = () => {
                clearTimeout(timeout);
                window.removeEventListener('pageshow', restore);
                this.dataset.submitting = 'false';
                submitBtn.disabled = false;
                submitBtn.style.minWidth = minWidth;
                submitBtn.removeAttribute('aria-busy');
                submitBtn.replaceChildren(...content);
            };
            const timeout = setTimeout(restore, 8000);
            window.addEventListener('pageshow', restore);
        });
    });

    initSearchableSelects();
});
