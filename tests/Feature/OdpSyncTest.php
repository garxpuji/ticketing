<?php

namespace Tests\Feature;

use App\Jobs\SyncOdpsJob;
use App\Models\BillingInstance;
use App\Models\Odp;
use App\Models\User;
use App\Services\OdpSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OdpSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $technician;
    private BillingInstance $billing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name'  => 'Admin Test',
            'email' => 'admin@test.com',
            'role'  => 'admin',
        ]);

        $this->technician = User::factory()->create([
            'name'  => 'Teknisi Test',
            'email' => 'teknisi@test.com',
            'role'  => 'technician',
        ]);

        $this->billing = BillingInstance::create([
            'tenant_code' => 'BILL-SYNC-TEST',
            'name'        => 'Billing Sync Test',
            'api_key'     => 'test-key-sync',
            'is_active'   => true,
        ]);
    }

    public function test_sync_odp_requires_authentication(): void
    {
        $response = $this->postJson(route('odp.sync'));
        $response->assertStatus(401);
    }

    public function test_technician_cannot_sync_odp(): void
    {
        $response = $this->actingAs($this->technician)->postJson(route('odp.sync'));
        $response->assertStatus(403);
    }

    public function test_admin_can_trigger_odp_sync_via_controller(): void
    {
        $this->mock(OdpSyncService::class, fn ($mock) => $mock->shouldNotReceive('syncTenant'));
        Queue::fake();

        $this->actingAs($this->admin)->postJson(route('odp.sync'))->assertOk()->assertJson(['success' => true]);

        // One background job per billing, so an unreachable server never blocks the page.
        Queue::assertPushed(SyncOdpsJob::class, 1);
    }

    public function test_odp_sync_artisan_command_executes_successfully(): void
    {
        $this->mock(OdpSyncService::class, function ($mock) {
            $mock->shouldReceive('syncTenant')
                ->once()
                ->andReturn(5);
        });

        $this->artisan('odp:sync', ['--tenant' => 'BILL-SYNC-TEST'])
            ->assertExitCode(0);
    }
}
