<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BillingInstance;
use App\Models\TechnicianGroup;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketDateFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private BillingInstance $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->tenant = BillingInstance::create([
            'tenant_code' => 'BILL-FILTER',
            'name' => 'Billing Filter Test',
            'api_key' => 'filter-test-api-key',
            'is_active' => true,
        ]);
    }

    private function createTicketAt(string $ticketNumber, string $customerName, string $timestamp, array $extra = []): Ticket
    {
        $ticket = Ticket::create(array_merge([
            'ticket_number' => $ticketNumber,
            'billing_instance_id' => $this->tenant->id,
            'no_services' => 'SVC-' . substr($ticketNumber, -3),
            'customer_name' => $customerName,
            'problem_description' => 'Gangguan koneksi',
            'status' => 'pending',
            'created_by_name' => $this->admin->name,
            'created_by_role' => $this->admin->role,
        ], $extra));

        $dt = Carbon::parse($timestamp, config('app.timezone', 'Asia/Jakarta'));
        $ticket->forceFill(['created_at' => $dt, 'updated_at' => $dt])->saveQuietly();

        return $ticket;
    }

    public function test_filter_by_specific_day_returns_only_matching_tickets(): void
    {
        $this->createTicketAt('TKT-DAY-001', 'Pelanggan Kemarin', '2026-12-12 23:55:00');
        $this->createTicketAt('TKT-DAY-002', 'Pelanggan Hari Ini Pagi', '2026-12-13 00:05:00');
        $this->createTicketAt('TKT-DAY-003', 'Pelanggan Hari Ini Sore', '2026-12-13 17:30:00');
        $this->createTicketAt('TKT-DAY-004', 'Pelanggan Besok', '2026-12-14 00:01:00');

        $response = $this->actingAs($this->admin)->get('/tickets?period=day&date=2026-12-13');

        $response->assertStatus(200);
        $response->assertSee('Pelanggan Hari Ini Pagi');
        $response->assertSee('Pelanggan Hari Ini Sore');
        $response->assertDontSee('Pelanggan Kemarin');
        $response->assertDontSee('Pelanggan Besok');
        $response->assertSee('13 Des 2026');
    }

    public function test_filter_by_week_uses_monday_through_sunday_window(): void
    {
        // Week of 2026-12-09 (Wed) spans Mon 2026-12-07 through Sun 2026-12-13.
        $this->createTicketAt('TKT-WK-001', 'Minggu Sebelumnya', '2026-12-06 23:59:59');
        $this->createTicketAt('TKT-WK-002', 'Senin Awal Pekan', '2026-12-07 00:00:01');
        $this->createTicketAt('TKT-WK-003', 'Minggu Akhir Pekan', '2026-12-13 23:59:00');
        $this->createTicketAt('TKT-WK-004', 'Senin Pekan Depan', '2026-12-14 00:00:01');

        $response = $this->actingAs($this->admin)->get('/tickets?period=week&week_date=2026-12-09');

        $response->assertStatus(200);
        $response->assertSee('Senin Awal Pekan');
        $response->assertSee('Minggu Akhir Pekan');
        $response->assertDontSee('Minggu Sebelumnya');
        $response->assertDontSee('Senin Pekan Depan');
        $response->assertSee('7 Des s.d. 13 Des 2026');
    }

    public function test_filter_by_month_and_year_returns_only_matching_month(): void
    {
        $this->createTicketAt('TKT-MO-001', 'Pelanggan November', '2026-11-30 23:59:59');
        $this->createTicketAt('TKT-MO-002', 'Pelanggan Awal Desember', '2026-12-01 00:01:00');
        $this->createTicketAt('TKT-MO-003', 'Pelanggan Akhir Desember', '2026-12-31 23:59:00');
        $this->createTicketAt('TKT-MO-004', 'Pelanggan Januari', '2027-01-01 00:01:00');

        $response = $this->actingAs($this->admin)->get('/tickets?period=month&month=12&year=2026');

        $response->assertStatus(200);
        $response->assertSee('Pelanggan Awal Desember');
        $response->assertSee('Pelanggan Akhir Desember');
        $response->assertDontSee('Pelanggan November');
        $response->assertDontSee('Pelanggan Januari');
        $response->assertSee('Desember 2026');
    }

    public function test_filter_by_date_range_supports_bounded_and_open_ended_queries(): void
    {
        $this->createTicketAt('TKT-RG-001', 'Awal Bulan', '2026-12-02 10:00:00');
        $this->createTicketAt('TKT-RG-002', 'Dalam Rentang', '2026-12-08 10:00:00');
        $this->createTicketAt('TKT-RG-003', 'Setelah Rentang', '2026-12-12 10:00:00');

        $bounded = $this->actingAs($this->admin)->get('/tickets?period=range&date_from=2026-12-05&date_to=2026-12-10');
        $bounded->assertStatus(200)
            ->assertSee('Dalam Rentang')
            ->assertDontSee('Awal Bulan')
            ->assertDontSee('Setelah Rentang');

        $fromOnly = $this->actingAs($this->admin)->get('/tickets?period=range&date_from=2026-12-08');
        $fromOnly->assertStatus(200)
            ->assertSee('Dalam Rentang')
            ->assertSee('Setelah Rentang')
            ->assertDontSee('Awal Bulan');
    }

    public function test_invalid_date_inputs_render_accessible_error_without_500(): void
    {
        $this->createTicketAt('TKT-ERR-001', 'Pelanggan Valid', '2026-12-13 09:00:00');

        $inverted = $this->actingAs($this->admin)->get('/tickets?period=range&date_from=2026-12-15&date_to=2026-12-10');
        $inverted->assertStatus(200)
            ->assertSee('Dari Tanggal tidak boleh lebih besar daripada Sampai Tanggal.')
            ->assertSee('role="alert"', false);

        $badCalendar = $this->actingAs($this->admin)->get('/tickets?period=day&date=2026-02-31');
        $badCalendar->assertStatus(200)
            ->assertSee('Format tanggal tidak valid.');
    }

    public function test_empty_period_shows_clear_empty_state_and_reset_action(): void
    {
        $this->createTicketAt('TKT-EMP-001', 'Pelanggan Lain', '2026-12-13 09:00:00');

        $response = $this->actingAs($this->admin)->get('/tickets?period=day&date=2026-01-05');

        $response->assertStatus(200)
            ->assertSee('Tidak ada tiket pada Tanggal 5 Jan 2026.')
            ->assertSee('Tampilkan semua waktu');
    }

    public function test_csv_and_pdf_exports_respect_date_and_technician_group_filters(): void
    {
        $groupA = TechnicianGroup::create(['name' => 'Tim Utara', 'code' => 'UTARA', 'is_active' => true]);
        $groupB = TechnicianGroup::create(['name' => 'Tim Selatan', 'code' => 'SELATAN', 'is_active' => true]);

        $this->createTicketAt('TKT-EXP-001', 'Target Ekspor', '2026-12-13 10:00:00', ['technician_group_id' => $groupA->id]);
        $this->createTicketAt('TKT-EXP-002', 'Beda Tanggal', '2026-12-01 10:00:00', ['technician_group_id' => $groupA->id]);
        $this->createTicketAt('TKT-EXP-003', 'Beda Grup', '2026-12-13 11:00:00', ['technician_group_id' => $groupB->id]);

        $csv = $this->actingAs($this->admin)->get('/tickets/export/csv?period=day&date=2026-12-13&technician_group_id=' . $groupA->id);
        $csv->assertStatus(200);
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Target Ekspor', $content);
        $this->assertStringNotContainsString('Beda Tanggal', $content);
        $this->assertStringNotContainsString('Beda Grup', $content);

        $pdf = $this->actingAs($this->admin)->get('/tickets/export/pdf?period=day&date=2026-12-13&technician_group_id=' . $groupA->id);
        $pdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
    }

    public function test_technician_role_remains_scoped_when_filtering_by_date(): void
    {
        $tech1 = User::factory()->create(['role' => 'technician', 'is_active' => true]);
        $tech2 = User::factory()->create(['role' => 'technician', 'is_active' => true]);

        $this->createTicketAt('TKT-TECH-001', 'Milik Tech 1', '2026-12-13 08:00:00', ['assigned_technician_id' => $tech1->id]);
        $this->createTicketAt('TKT-TECH-002', 'Milik Tech 2', '2026-12-13 09:00:00', ['assigned_technician_id' => $tech2->id]);

        $response = $this->actingAs($tech1)->get('/tickets?period=day&date=2026-12-13');

        $response->assertStatus(200)
            ->assertSee('Milik Tech 1')
            ->assertDontSee('Milik Tech 2');
    }

    public function test_status_pills_preserve_active_period_and_counts_match_period(): void
    {
        $this->createTicketAt('TKT-ST-001', 'Pending Hari Ini', '2026-12-13 08:00:00', ['status' => 'pending']);
        $this->createTicketAt('TKT-ST-002', 'Close Hari Ini', '2026-12-13 09:00:00', ['status' => 'close']);
        $this->createTicketAt('TKT-ST-003', 'Pending Kemarin', '2026-12-12 09:00:00', ['status' => 'pending']);

        $response = $this->actingAs($this->admin)->get('/tickets?period=day&date=2026-12-13&status=pending');

        $response->assertStatus(200)
            ->assertViewHas('totalCount', 2)
            ->assertViewHas('pendingCount', 1)
            ->assertViewHas('closeCount', 1)
            ->assertSee('period=day&amp;date=2026-12-13&amp;status=close', false)
            ->assertSee('aria-label="Hapus filter periode"', false);
    }

    public function test_filter_controls_expose_accessible_labels_and_disable_inactive_panels(): void
    {
        $response = $this->actingAs($this->admin)->get('/tickets?period=month&month=12&year=2026');

        $response->assertStatus(200)
            ->assertSee('for="ticketFilterDate"', false)
            ->assertSee('id="ticketFilterDate"', false)
            ->assertSee('for="ticketFilterWeekDate"', false)
            ->assertSee('id="ticketFilterWeekDate"', false)
            ->assertSee('for="ticketFilterMonth"', false)
            ->assertSee('id="ticketFilterMonth"', false)
            ->assertSee('for="ticketFilterYear"', false)
            ->assertSee('id="ticketFilterYear"', false)
            ->assertSee('for="ticketFilterDateFrom"', false)
            ->assertSee('id="ticketFilterDateFrom"', false)
            ->assertSee('for="ticketFilterDateTo"', false)
            ->assertSee('id="ticketFilterDateTo"', false)
            ->assertSee('aria-label="Hari sebelumnya"', false)
            ->assertSee('aria-label="Hari berikutnya"', false)
            ->assertSee('aria-label="Minggu sebelumnya"', false)
            ->assertSee('aria-label="Minggu berikutnya"', false)
            ->assertSee('aria-label="Bulan sebelumnya"', false)
            ->assertSee('aria-label="Bulan berikutnya"', false);
    }
}
