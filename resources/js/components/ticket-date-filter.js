const SHORT_MONTHS = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

function pad2(num) {
    return String(num).padStart(2, '0');
}

function formatYmd(date) {
    return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

function parseYmd(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) {
        return null;
    }

    const [y, m, d] = value.split('-').map(Number);
    const parsed = new Date(y, m - 1, d);
    if (
        parsed.getFullYear() !== y ||
        parsed.getMonth() !== m - 1 ||
        parsed.getDate() !== d
    ) {
        return null;
    }

    return parsed;
}

function addDays(date, days) {
    const next = new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
    return next;
}

function formatShortIndonesian(date) {
    return `${date.getDate()} ${SHORT_MONTHS[date.getMonth()]} ${date.getFullYear()}`;
}

function getMondayWeekBounds(anchor) {
    // JS getDay() returns 0 for Sunday; shift so Monday is 0 and Sunday is 6.
    const offsetFromMonday = (anchor.getDay() + 6) % 7;
    const monday = addDays(anchor, -offsetFromMonday);
    const sunday = addDays(monday, 6);
    return { monday, sunday };
}

export function initTicketDateFilter() {
    const form = document.getElementById('ticketFilterForm');
    if (!form || form.dataset.dateFilterInitialized === 'true') {
        return;
    }
    form.dataset.dateFilterInitialized = 'true';

    const periodInput = form.querySelector('#ticketPeriodInput');
    const periodButtons = Array.from(form.querySelectorAll('[data-period-btn]'));
    const panels = Array.from(form.querySelectorAll('[data-period-panel]'));
    const errorBox = form.querySelector('#ticketDateErrorBox');
    const errorText = form.querySelector('#ticketDateErrorText');

    const dateInput = form.querySelector('#ticketFilterDate');
    const weekDateInput = form.querySelector('#ticketFilterWeekDate');
    const weekPreview = form.querySelector('#ticketWeekRangePreview');
    const monthSelect = form.querySelector('#ticketFilterMonth');
    const yearSelect = form.querySelector('#ticketFilterYear');
    const dateFromInput = form.querySelector('#ticketFilterDateFrom');
    const dateToInput = form.querySelector('#ticketFilterDateTo');

    const todayStr = form.dataset.today || formatYmd(new Date());
    const todayDate = parseYmd(todayStr) || new Date();

    function showError(message) {
        if (!errorBox || !errorText) return;
        form.querySelector('[aria-controls="ticketAdvanced"]')?.setAttribute('aria-expanded', 'true');
        errorText.textContent = message;
        errorBox.classList.remove('hidden');
    }

    function clearError() {
        if (!errorBox || !errorText) return;
        errorText.textContent = '';
        errorBox.classList.add('hidden');
    }

    function updateWeekPreview() {
        if (!weekPreview || !weekDateInput) return;
        const anchor = parseYmd(weekDateInput.value) || todayDate;
        const { monday, sunday } = getMondayWeekBounds(anchor);

        if (monday.getFullYear() === sunday.getFullYear()) {
            weekPreview.textContent = `Rentang: Sen, ${monday.getDate()} ${SHORT_MONTHS[monday.getMonth()]} s.d. Min, ${formatShortIndonesian(sunday)}`;
        } else {
            weekPreview.textContent = `Rentang: Sen, ${formatShortIndonesian(monday)} s.d. Min, ${formatShortIndonesian(sunday)}`;
        }
    }

    function ensureYearOption(yearValue) {
        if (!yearSelect) return;
        const strVal = String(yearValue);
        const exists = Array.from(yearSelect.options).some((opt) => opt.value === strVal);
        if (!exists) {
            const option = document.createElement('option');
            option.value = strVal;
            option.textContent = strVal;
            yearSelect.appendChild(option);
        }
    }

    function setPeriod(period, focusInput = false) {
        if (!periodInput) return;
        periodInput.value = period;
        periodInput.disabled = period === '';
        clearError();

        periodButtons.forEach((btn) => {
            const isActive = (btn.dataset.period || '') === period;
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            btn.classList.toggle('is-active', isActive);
        });

        panels.forEach((panel) => {
            const isMatch = (panel.dataset.periodPanel || '') === period;
            panel.classList.toggle('hidden', !isMatch);

            // Disable inactive period inputs so submitted URLs stay free of unused query params.
            panel.querySelectorAll('input, select').forEach((field) => {
                field.disabled = !isMatch;
            });
        });

        if (period === 'day' && dateInput) {
            if (!dateInput.value) dateInput.value = todayStr;
            if (focusInput) dateInput.focus();
        } else if (period === 'week' && weekDateInput) {
            if (!weekDateInput.value) weekDateInput.value = todayStr;
            updateWeekPreview();
            if (focusInput) weekDateInput.focus();
        } else if (period === 'month' && monthSelect && yearSelect) {
            if (!monthSelect.value) monthSelect.value = String(todayDate.getMonth() + 1);
            if (!yearSelect.value) {
                ensureYearOption(todayDate.getFullYear());
                yearSelect.value = String(todayDate.getFullYear());
            }
            if (focusInput) monthSelect.focus();
        } else if (period === 'range' && dateFromInput && dateToInput) {
            if (focusInput) dateFromInput.focus();
        }
    }

    periodButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            setPeriod(btn.dataset.period || '', true);
        });
    });

    form.querySelectorAll('[data-date-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!dateInput) return;
            const preset = btn.dataset.datePreset;
            const target = preset === 'yesterday' ? addDays(todayDate, -1) : todayDate;
            dateInput.value = formatYmd(target);
            clearError();
        });
    });

    form.querySelectorAll('[data-date-step]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!dateInput) return;
            const step = parseInt(btn.dataset.dateStep || '0', 10);
            const current = parseYmd(dateInput.value) || todayDate;
            dateInput.value = formatYmd(addDays(current, step));
            clearError();
        });
    });

    if (weekDateInput) {
        weekDateInput.addEventListener('change', () => {
            updateWeekPreview();
            clearError();
        });
    }

    form.querySelectorAll('[data-week-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!weekDateInput) return;
            const preset = btn.dataset.weekPreset;
            const target = preset === 'last' ? addDays(todayDate, -7) : todayDate;
            weekDateInput.value = formatYmd(target);
            updateWeekPreview();
            clearError();
        });
    });

    form.querySelectorAll('[data-week-step]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!weekDateInput) return;
            const step = parseInt(btn.dataset.weekStep || '0', 10);
            const current = parseYmd(weekDateInput.value) || todayDate;
            weekDateInput.value = formatYmd(addDays(current, step));
            updateWeekPreview();
            clearError();
        });
    });

    form.querySelectorAll('[data-month-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!monthSelect || !yearSelect) return;
            const preset = btn.dataset.monthPreset;
            const target = preset === 'last'
                ? new Date(todayDate.getFullYear(), todayDate.getMonth() - 1, 1)
                : new Date(todayDate.getFullYear(), todayDate.getMonth(), 1);
            ensureYearOption(target.getFullYear());
            monthSelect.value = String(target.getMonth() + 1);
            yearSelect.value = String(target.getFullYear());
            clearError();
        });
    });

    form.querySelectorAll('[data-month-step]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!monthSelect || !yearSelect) return;
            const step = parseInt(btn.dataset.monthStep || '0', 10);
            const y = parseInt(yearSelect.value, 10) || todayDate.getFullYear();
            const m = (parseInt(monthSelect.value, 10) || (todayDate.getMonth() + 1)) - 1;
            const target = new Date(y, m + step, 1);
            ensureYearOption(target.getFullYear());
            monthSelect.value = String(target.getMonth() + 1);
            yearSelect.value = String(target.getFullYear());
            clearError();
        });
    });

    form.querySelectorAll('[data-range-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!dateFromInput || !dateToInput) return;
            const days = parseInt(btn.dataset.rangePreset || '7', 10);
            const start = addDays(todayDate, -(days - 1));
            dateFromInput.value = formatYmd(start);
            dateToInput.value = formatYmd(todayDate);
            clearError();
        });
    });

    [dateInput, dateFromInput, dateToInput, monthSelect, yearSelect].forEach((field) => {
        if (field) {
            field.addEventListener('change', clearError);
        }
    });

    form.addEventListener('submit', (e) => {
        const activePeriod = periodInput ? periodInput.value : '';

        if (activePeriod === 'day' && dateInput && !parseYmd(dateInput.value)) {
            e.preventDefault();
            showError('Pilih tanggal yang valid untuk filter harian.');
            dateInput.focus();
            return;
        }

        if (activePeriod === 'week' && weekDateInput && !parseYmd(weekDateInput.value)) {
            e.preventDefault();
            showError('Pilih tanggal acuan minggu yang valid.');
            weekDateInput.focus();
            return;
        }

        if (activePeriod === 'range' && dateFromInput && dateToInput) {
            const fromVal = dateFromInput.value.trim();
            const toVal = dateToInput.value.trim();

            if (!fromVal && !toVal) {
                e.preventDefault();
                showError('Isi minimal Dari Tanggal atau Sampai Tanggal untuk filter rentang.');
                dateFromInput.focus();
                return;
            }

            const fromDate = fromVal ? parseYmd(fromVal) : null;
            const toDate = toVal ? parseYmd(toVal) : null;

            if ((fromVal && !fromDate) || (toVal && !toDate)) {
                e.preventDefault();
                showError('Format rentang tanggal tidak valid. Pilih tanggal melalui kalender.');
                (!fromDate ? dateFromInput : dateToInput).focus();
                return;
            }

            if (fromDate && toDate && fromDate > toDate) {
                e.preventDefault();
                showError('Dari Tanggal tidak boleh lebih besar daripada Sampai Tanggal.');
                dateFromInput.focus();
                return;
            }
        }

        form.setAttribute('aria-busy', 'true');
    });

    // Preserve any server-rendered validation error on initial load.
    const hadServerError = errorBox && !errorBox.classList.contains('hidden');
    const serverErrorMsg = errorText ? errorText.textContent : '';
    setPeriod(periodInput ? periodInput.value : '', false);
    if (hadServerError && serverErrorMsg) {
        showError(serverErrorMsg);
    }
    updateWeekPreview();
}
