<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GayuhnetInterfaceTest extends TestCase
{
    use RefreshDatabase;

    private BillingInstance $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing = BillingInstance::create([
            'tenant_code' => 'TEST-UI',
            'name' => 'Billing Uji',
            'api_key' => 'test-only',
            'is_active' => true,
        ]);
    }

    public function test_ticket_actions_match_the_role_on_customer_cards_and_rows(): void
    {
        Customer::create([
            'billing_node_id' => $this->billing->id,
            'remote_customer_id' => 1,
            'no_services' => 'TEST001',
            'name' => 'Pelanggan Uji',
        ]);

        foreach (['admin', 'operator', 'technician'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $response = $this->actingAs($user)->get(route('customers.index'));
            $response->assertOk()->assertSee('Pelanggan Uji')->assertSee('openPingModalFromEl(this)');
            $this->assertSame($role === 'technician' ? 0 : 2, substr_count($response->getContent(), 'openCreateTicketFromEl(this)'));
            if ($role === 'technician') {
                $response->assertDontSee('quickTicketModal');
            } else {
                $response->assertSee('id="quickTicketModal"', false);
            }
        }
    }

    public function test_filtered_pagination_keeps_the_query_and_has_one_navigation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        for ($i = 1; $i <= 16; $i++) {
            Ticket::create([
                'ticket_number' => 'UI-'.$i,
                'billing_instance_id' => $this->billing->id,
                'customer_name' => 'Pelanggan '.$i,
                'status' => 'pending',
            ]);
        }

        $first = $this->get('/tickets?status=pending');
        $first->assertOk()->assertSee('Menampilkan 1–15 dari 16 hasil')
            ->assertSee('status=pending&amp;page=2', false);
        $this->assertSame(1, substr_count($first->getContent(), 'aria-label="Navigasi halaman"'));
        $this->get('/tickets?status=pending&page=2')->assertOk()
            ->assertSee('Menampilkan 16–16 dari 16 hasil')
            ->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
    }

    public function test_dashboard_includes_daily_figures_without_chart_javascript(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator', 'is_active' => true]));
        $this->get('/dashboard')->assertOk()
            ->assertSee('id="trendSummary"', false)
            ->assertSee('Jumlah tiket per hari selama tujuh hari terakhir')
            ->assertSee('Belum ada tiket gangguan tercatat.');
    }

    public function test_pdf_uses_dashboard_status_labels_and_no_fixed_billing_count(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $tickets = collect(['pending', 'process', 'close'])->map(fn ($status) => Ticket::create([
            'ticket_number' => 'UI-'.$status,
            'billing_instance_id' => $this->billing->id,
            'customer_name' => 'Pelanggan Uji',
            'status' => $status,
        ]));

        $this->view('tickets.pdf', compact('tickets'))
            ->assertSee('Gayuhnet')->assertSee('Billing Uji')->assertDontSee('60 Billing')
            ->assertSee('Pending')->assertSee('Dalam Proses')->assertSee('Selesai');
    }
}
