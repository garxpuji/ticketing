<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TicketFilterService
{
    public const PERIOD_ALL = '';
    public const PERIOD_DAY = 'day';
    public const PERIOD_WEEK = 'week';
    public const PERIOD_MONTH = 'month';
    public const PERIOD_RANGE = 'range';

    /** @var list<string> */
    public const DATE_QUERY_KEYS = [
        'period',
        'date',
        'week_date',
        'month',
        'year',
        'date_from',
        'date_to',
    ];

    /** @var array<int, string> */
    public const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /** @var array<int, string> */
    public const SHORT_MONTH_NAMES = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * Apply role scoping, standard directory filters, and date/period filters to a ticket query.
     *
     * @return array{
     *     period: string,
     *     start: ?Carbon,
     *     end: ?Carbon,
     *     label: ?string,
     *     error: ?string,
     *     is_active: bool,
     *     inputs: array{
     *         date: string,
     *         week_date: string,
     *         month: int,
     *         year: int,
     *         date_from: string,
     *         date_to: string
     *     }
     * }
     */
    public function apply(Builder $query, Request $request, User $user, bool $includeStatus = true): array
    {
        if ($user->role === UserRole::Technician->value) {
            $query->where('assigned_technician_id', $user->id);
        } else {
            if ($request->filled('billing_instance_id')) {
                $query->where('billing_instance_id', $request->input('billing_instance_id'));
            }
            if ($request->filled('technician_id')) {
                $query->where('assigned_technician_id', $request->input('technician_id'));
            }
            if ($request->filled('technician_group_id')) {
                $query->where('technician_group_id', $request->input('technician_group_id'));
            }
        }

        if ($includeStatus && $request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function (Builder $q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('no_services', 'like', "%{$search}%");
            });
        }

        $dateFilter = $this->resolveDateFilter($request);

        if ($dateFilter['error'] === null && $dateFilter['is_active']) {
            if ($dateFilter['start'] !== null) {
                $query->where('created_at', '>=', $dateFilter['start']);
            }
            if ($dateFilter['end'] !== null) {
                $query->where('created_at', '<=', $dateFilter['end']);
            }
        }

        return $dateFilter;
    }

    /**
     * Resolve and validate the requested date/day/week/month filter window.
     *
     * @return array{
     *     period: string,
     *     start: ?Carbon,
     *     end: ?Carbon,
     *     label: ?string,
     *     error: ?string,
     *     is_active: bool,
     *     inputs: array{
     *         date: string,
     *         week_date: string,
     *         month: int,
     *         year: int,
     *         date_from: string,
     *         date_to: string
     *     }
     * }
     */
    public function resolveDateFilter(Request $request): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $todayStr = $now->format('Y-m-d');

        $period = $this->resolvePeriod($request);

        $rawDate = trim((string) $request->query('date', ''));
        $rawWeekDate = trim((string) $request->query('week_date', ''));
        $rawMonth = trim((string) $request->query('month', ''));
        $rawYear = trim((string) $request->query('year', ''));
        $rawFrom = trim((string) $request->query('date_from', ''));
        $rawTo = trim((string) $request->query('date_to', ''));

        $inputs = [
            'date' => $rawDate !== '' ? $rawDate : $todayStr,
            'week_date' => $rawWeekDate !== '' ? $rawWeekDate : $todayStr,
            'month' => ctype_digit($rawMonth) ? (int) $rawMonth : $now->month,
            'year' => ctype_digit($rawYear) ? (int) $rawYear : $now->year,
            'date_from' => $rawFrom,
            'date_to' => $rawTo,
        ];

        $result = [
            'period' => $period,
            'start' => null,
            'end' => null,
            'label' => null,
            'error' => null,
            'is_active' => false,
            'inputs' => $inputs,
        ];

        if ($period === self::PERIOD_ALL) {
            return $result;
        }

        if ($period === self::PERIOD_DAY) {
            $target = $this->parseStrictDate($inputs['date'], $tz);
            if ($target === null) {
                $result['error'] = 'Format tanggal tidak valid. Pilih tanggal melalui pemilih kalender.';
                return $result;
            }

            $result['start'] = $target->copy()->startOfDay();
            $result['end'] = $target->copy()->endOfDay();
            $result['is_active'] = true;

            if ($target->isSameDay($now)) {
                $result['label'] = 'Hari ini (' . $this->formatShortDate($target) . ')';
            } elseif ($target->isSameDay($now->copy()->subDay())) {
                $result['label'] = 'Kemarin (' . $this->formatShortDate($target) . ')';
            } else {
                $result['label'] = 'Tanggal ' . $this->formatShortDate($target);
            }

            return $result;
        }

        if ($period === self::PERIOD_WEEK) {
            $anchor = $this->parseStrictDate($inputs['week_date'], $tz);
            if ($anchor === null) {
                $result['error'] = 'Format tanggal acuan minggu tidak valid. Pilih tanggal yang tersedia di kalender.';
                return $result;
            }

            $start = $anchor->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
            $end = $anchor->copy()->endOfWeek(CarbonInterface::SUNDAY)->endOfDay();
            $rangeText = $this->formatDateRange($start, $end);
            $currentWeekStart = $now->copy()->startOfWeek(CarbonInterface::MONDAY);

            $result['start'] = $start;
            $result['end'] = $end;
            $result['is_active'] = true;

            if ($start->isSameDay($currentWeekStart)) {
                $result['label'] = "Minggu ini ({$rangeText})";
            } elseif ($start->isSameDay($currentWeekStart->copy()->subWeek())) {
                $result['label'] = "Minggu lalu ({$rangeText})";
            } else {
                $result['label'] = "Minggu {$rangeText}";
            }

            return $result;
        }

        if ($period === self::PERIOD_MONTH) {
            if (($rawMonth !== '' && !ctype_digit($rawMonth)) || ($rawYear !== '' && !ctype_digit($rawYear))) {
                $result['error'] = 'Bulan atau tahun tidak valid.';
                return $result;
            }

            $month = $inputs['month'];
            $year = $inputs['year'];

            if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
                $result['error'] = 'Pilih bulan antara Januari sampai Desember dan tahun yang valid.';
                return $result;
            }

            $start = Carbon::create($year, $month, 1, 0, 0, 0, $tz)->startOfDay();
            $end = $start->copy()->endOfMonth()->endOfDay();
            $monthName = self::MONTH_NAMES[$month] . ' ' . $year;

            $result['start'] = $start;
            $result['end'] = $end;
            $result['is_active'] = true;

            if ($start->isSameMonth($now)) {
                $result['label'] = "Bulan ini ({$monthName})";
            } elseif ($start->isSameMonth($now->copy()->subMonthNoOverflow())) {
                $result['label'] = "Bulan lalu ({$monthName})";
            } else {
                $result['label'] = "Bulan {$monthName}";
            }

            return $result;
        }

        if ($period === self::PERIOD_RANGE) {
            if ($rawFrom === '' && $rawTo === '') {
                $result['error'] = 'Isi minimal Dari Tanggal atau Sampai Tanggal untuk filter rentang.';
                return $result;
            }

            $start = $rawFrom !== '' ? $this->parseStrictDate($rawFrom, $tz) : null;
            $end = $rawTo !== '' ? $this->parseStrictDate($rawTo, $tz) : null;

            if (($rawFrom !== '' && $start === null) || ($rawTo !== '' && $end === null)) {
                $result['error'] = 'Format rentang tanggal tidak valid. Pilih tanggal melalui pemilih kalender.';
                return $result;
            }

            if ($start !== null && $end !== null && $start->gt($end)) {
                $result['error'] = 'Dari Tanggal tidak boleh lebih besar daripada Sampai Tanggal.';
                return $result;
            }

            $result['start'] = $start?->copy()->startOfDay();
            $result['end'] = $end?->copy()->endOfDay();
            $result['is_active'] = true;

            if ($start !== null && $end !== null) {
                $result['label'] = $this->formatDateRange($start, $end);
            } elseif ($start !== null) {
                $result['label'] = 'Mulai ' . $this->formatShortDate($start);
            } else {
                $result['label'] = 'Sampai ' . $this->formatShortDate($end);
            }

            return $result;
        }

        $result['period'] = self::PERIOD_ALL;
        $result['error'] = 'Jenis periode waktu tidak dikenali.';

        return $result;
    }

    /**
     * Return selectable years in descending order without database-specific date functions.
     *
     * @return list<int>
     */
    public function availableYears(User $user, ?int $selectedYear = null): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $currentYear = Carbon::now($tz)->year;

        $query = Ticket::query();
        if ($user->role === UserRole::Technician->value) {
            $query->where('assigned_technician_id', $user->id);
        }

        $minDate = $query->min('created_at');
        $maxDate = (clone $query)->max('created_at');

        $minYear = $minDate ? Carbon::parse((string) $minDate, $tz)->year : $currentYear - 1;
        $maxYear = $maxDate ? Carbon::parse((string) $maxDate, $tz)->year : $currentYear;

        $startYear = min($minYear, $currentYear - 1);
        $endYear = max($maxYear, $currentYear);

        if ($selectedYear !== null && $selectedYear >= 2000 && $selectedYear <= 2100) {
            $startYear = min($startYear, $selectedYear);
            $endYear = max($endYear, $selectedYear);
        }

        $years = [];
        for ($y = $endYear; $y >= $startYear; $y--) {
            $years[] = $y;
        }

        return $years;
    }

    /**
     * Build query parameters with date keys stripped while keeping other active filters intact.
     *
     * @return array<string, mixed>
     */
    public function queryWithoutDateFilters(Request $request): array
    {
        return array_filter(
            $request->except([...self::DATE_QUERY_KEYS, 'page']),
            static fn ($value): bool => $value !== null && $value !== ''
        );
    }

    private function resolvePeriod(Request $request): string
    {
        $period = strtolower(trim((string) $request->query('period', '')));

        if ($period !== '') {
            return $period;
        }

        // Allow direct date query links even when period is omitted.
        if ($request->filled('date_from') || $request->filled('date_to')) {
            return self::PERIOD_RANGE;
        }
        if ($request->filled('date')) {
            return self::PERIOD_DAY;
        }
        if ($request->filled('week_date')) {
            return self::PERIOD_WEEK;
        }
        if ($request->filled('month') || $request->filled('year')) {
            return self::PERIOD_MONTH;
        }

        return self::PERIOD_ALL;
    }

    private function parseStrictDate(string $value, string $tz): ?Carbon
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $parsed = Carbon::createFromFormat('!Y-m-d', $value, $tz);

        // Carbon rolls invalid calendar dates like 2026-02-31 into March; reject mismatches.
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            return null;
        }

        return $parsed;
    }

    private function formatShortDate(Carbon $date): string
    {
        $month = self::SHORT_MONTH_NAMES[$date->month] ?? $date->format('M');
        return $date->format('j') . ' ' . $month . ' ' . $date->format('Y');
    }

    private function formatDateRange(Carbon $start, Carbon $end): string
    {
        if ($start->year === $end->year) {
            $startMonth = self::SHORT_MONTH_NAMES[$start->month] ?? $start->format('M');
            $endMonth = self::SHORT_MONTH_NAMES[$end->month] ?? $end->format('M');
            return $start->format('j') . ' ' . $startMonth . ' s.d. ' . $end->format('j') . ' ' . $endMonth . ' ' . $end->format('Y');
        }

        return $this->formatShortDate($start) . ' s.d. ' . $this->formatShortDate($end);
    }
}
