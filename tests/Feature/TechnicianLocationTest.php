<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\DispatchBillingWebhookJob;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class TechnicianLocationTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;
    private Customer $customer;
    private string $url;
    private const CLOSE = ['status' => 'close', 'remark' => 'Sudah normal'];
    private const GPS = ['latitude' => '-6.2345678', 'longitude' => '106.7654321'];

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $tech = User::factory()->create(['role' => 'technician', 'is_active' => true]);
        $this->actingAs($tech);
        $billing = BillingInstance::create(['tenant_code' => 'A', 'name' => 'A', 'api_key' => 'demo-a', 'is_active' => true]);
        $this->customer = Customer::create([
            'billing_node_id' => $billing->id, 'remote_customer_id' => 1,
            'no_services' => 'DEMO', 'name' => 'Dina', 'latitude' => '-7', 'longitude' => '107',
        ]);
        $this->ticket = Ticket::create([
            'ticket_number' => 'DEMO-1', 'billing_instance_id' => $billing->id,
            'assigned_technician_id' => $tech->id, 'customer_name' => 'Dina',
            'no_services' => 'DEMO', 'status' => 'process', 'latitude' => '-7', 'longitude' => '107',
        ]);
        $this->url = route('tickets.updateStatus', $this->ticket->id);
    }

    public function test_close_requires_new_valid_coordinates_even_with_existing_gps(): void
    {
        $this->get(route('tickets.show', $this->ticket->id))->assertOk()->assertSee('Bagikan lokasi saya');
        foreach ([[], ['latitude' => 91, 'longitude' => 181], ['latitude' => 0, 'longitude' => 0]] as $gps) {
            $this->post($this->url, self::CLOSE + $gps)->assertSessionHasErrors('latitude');
        }
        $this->post($this->url, self::CLOSE + ['latitude' => -6])->assertSessionHasErrors('longitude');
        $this->assertSame('process', $this->ticket->refresh()->status);
        $this->assertSame('-7', $this->customer->refresh()->latitude);
        $this->assertCount(0, $this->ticket->timelines);
        Bus::assertNothingDispatched();
    }

    public function test_close_updates_only_matching_billing_and_preserves_location_on_sync(): void
    {
        $other = BillingInstance::create(['tenant_code' => 'B', 'name' => 'B', 'api_key' => 'demo-b', 'is_active' => true]);
        $second = $this->customer->replicate();
        $second->billing_node_id = $other->id;
        $second->save();
        $this->post($this->url, self::CLOSE + self::GPS)->assertSessionHas('success');
        $this->assertDatabaseHas('tickets', ['id' => $this->ticket->id, 'status' => 'close'] + self::GPS);
        $this->assertDatabaseHas('customers', ['id' => $this->customer->id] + self::GPS);
        $this->assertNotNull($this->customer->refresh()->gps_verified_at);
        $this->assertSame('-7', $second->refresh()->latitude);
        Bus::assertDispatched(DispatchBillingWebhookJob::class);
        $rows = [];
        foreach ([$this->customer, $second] as $customer) {
            $rows[] = ['billing_node_id' => $customer->billing_node_id, 'remote_customer_id' => 1,
                'name' => 'Dina Baru', 'no_services' => 'DEMO', 'latitude' => '-8', 'longitude' => '109'];
        }
        Customer::syncFromBilling($rows);
        $this->assertDatabaseHas('customers', ['id' => $this->customer->id, 'name' => 'Dina Baru'] + self::GPS);
        $this->assertSame('-8', $second->refresh()->latitude);
        $this->post($this->url, self::CLOSE + ['latitude' => -8, 'longitude' => 109])->assertSessionHas('error');
        $this->assertCount(1, $this->ticket->timelines);
        $this->assertSame(self::GPS['latitude'], $this->customer->refresh()->latitude);
    }

    public function test_missing_or_ambiguous_customer_keeps_ticket_open(): void
    {
        $copy = $this->customer->replicate();
        $copy->remote_customer_id = 2;
        $copy->save();
        $this->post($this->url, self::CLOSE + self::GPS)->assertSessionHasErrors('latitude');
        $this->ticket->update(['no_services' => 'MISSING']);
        $this->post($this->url, self::CLOSE + self::GPS)->assertSessionHasErrors('latitude');
        $this->assertSame('process', $this->ticket->refresh()->status);
        Bus::assertNothingDispatched();
    }

    public function test_other_technicians_cannot_close(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'technician', 'is_active' => true]));
        $this->post($this->url, self::CLOSE + self::GPS)->assertForbidden();
        $this->assertNull($this->customer->refresh()->gps_verified_at);
    }

    public function test_other_statuses_and_operator_close_do_not_require_or_replace_gps(): void
    {
        $this->post($this->url, ['status' => 'pending', 'remark' => 'Menunggu'])->assertSessionHas('success');
        $this->post($this->url, ['status' => 'process', 'remark' => 'Cek'] + self::GPS)->assertSessionHas('success');
        $this->actingAs(User::factory()->create(['role' => 'operator', 'is_active' => true]));
        $this->get(route('tickets.show', $this->ticket->id))->assertDontSee('Bagikan lokasi saya');
        $this->post($this->url, self::CLOSE)->assertSessionHas('success');
        $this->assertSame('-7', $this->ticket->refresh()->latitude);
        $this->assertNull($this->customer->refresh()->gps_verified_at);
    }
}
