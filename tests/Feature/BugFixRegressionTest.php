<?php

namespace Tests\Feature;

use App\Jobs\BroadcastOdpToBillingInstancesJob;
use App\Jobs\DispatchBillingWebhookJob;
use App\Jobs\PushCustomerPortJob;
use App\Jobs\SyncBillingCustomersJob;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\OdpSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BugFixRegressionTest extends TestCase
{
    use RefreshDatabase;

    private BillingInstance $billing;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        $this->billing = BillingInstance::create([
            'tenant_code' => 'BILL-A',
            'name' => 'Billing A',
            'domain_url' => 'https://bill-a.example.test',
            'api_key' => 'kunci-a',
            'is_active' => true,
        ]);
    }

    private function loginAs(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $this->actingAs($user);

        return $user;
    }

    private function odp(string $code, array $extra = []): Odp
    {
        return Odp::create($extra + [
            'code_odp' => $code, 'name' => $code, 'latitude' => '-6.1', 'longitude' => '107.1',
            'total_ports' => 16, 'used_ports' => 0, 'status' => 'active',
        ]);
    }

    private function customer(int $remoteId, array $extra = []): Customer
    {
        return Customer::create($extra + [
            'billing_node_id' => $this->billing->id, 'remote_customer_id' => $remoteId,
            'no_services' => "10{$remoteId}", 'name' => "Pelanggan {$remoteId}", 'status' => 'active',
        ]);
    }

    private function ticket(array $extra = []): Ticket
    {
        return Ticket::create($extra + [
            'ticket_number' => 'TKT-1', 'billing_instance_id' => $this->billing->id, 'no_services' => '101',
            'customer_name' => 'Pelanggan', 'problem_description' => 'LOS', 'status' => 'pending',
        ]);
    }

    private function billingCustomer(Customer $customer, array $extra = []): array
    {
        return $extra + [
            'customer_id' => $customer->remote_customer_id, 'no_services' => $customer->no_services,
            'name' => $customer->name, 'latitude' => '', 'longitude' => '', 'odp_name' => null, 'no_port_odp' => null,
        ];
    }

    public function test_odp_sync_takes_missing_coordinates_from_billing_only(): void
    {
        $this->odp('ODP-A1', ['total_ports' => 8]);
        Http::fake(['*/central/odps' => Http::response(['data' => [
            ['code' => 'A1', 'latitude' => '-9', 'longitude' => '99', 'total_ports' => 8],
            ['code' => 'A2', 'latitude' => '-6.25', 'longitude' => '107.25', 'total_ports' => 24],
            ['code' => 'A3', 'latitude' => 'salah', 'longitude' => '107', 'total_ports' => 0],
        ]])]);

        app(OdpSyncService::class)->syncTenant($this->billing);

        $odps = Odp::all()->keyBy('code_odp');
        $this->assertSame(['-6.1', '107.1', 8], [$odps['ODP-A1']->latitude, $odps['ODP-A1']->longitude, $odps['ODP-A1']->total_ports]);
        $this->assertSame(['-6.25', '107.25', 24], [$odps['ODP-A2']->latitude, $odps['ODP-A2']->longitude, $odps['ODP-A2']->total_ports]);
        $this->assertNull($odps['ODP-A3']->latitude);
    }

    public function test_coordinates_set_on_the_map_survive_billing_sync(): void
    {
        $customer = $this->customer(1);
        $this->loginAs('operator');
        $this->postJson("/customers/{$customer->id}/coordinates", ['latitude' => -6.5, 'longitude' => 107.5])->assertOk();

        Http::fake(['*/central/customers*' => Http::response(['data' => [$this->billingCustomer($customer)]]), '*' => Http::response([], 404)]);
        $this->artisan('sync:billing-customers', ['tenant_code' => 'BILL-A'])->assertSuccessful();

        $this->assertSame('-6.5', $customer->fresh()->latitude);
    }

    public function test_port_change_reaches_billing_through_the_api(): void
    {
        Http::fake(['*/central/customer_port' => Http::response(['status' => true])]);
        $odp = $this->odp('ODP-A1');
        $customer = $this->customer(1);
        $this->loginAs('operator');

        $this->postJson("/maps/odp/{$odp->id}/assign-port", ['port_number' => 3, 'customer_id' => $customer->id])->assertOk();
        $this->assertNull($customer->fresh()->port_changed_at);

        $this->postJson("/maps/odp/{$odp->id}/detach-port", ['customer_id' => $customer->id])->assertOk();

        $sent = Http::recorded()->map(fn ($pair) => [$pair[0]['customer_id'], $pair[0]['no_services'], $pair[0]['code_odp'], $pair[0]['port_number']])->all();
        $this->assertSame([[1, '101', 'ODP-A1', 3], [1, '101', null, null]], $sent);
    }

    public function test_unsent_port_change_survives_sync_and_is_sent_again(): void
    {
        $odp = $this->odp('ODP-A1');
        $customer = $this->customer(1);
        $this->loginAs('operator');
        $supported = false;
        Http::fake([
            '*/central/customers*' => Http::response(['data' => [$this->billingCustomer($customer)]]),
            '*/central/customer_port' => function () use (&$supported) {
                return $supported ? Http::response(['status' => true]) : Http::response('Not found', 404);
            },
            '*' => Http::response([], 404),
        ]);

        $this->postJson("/maps/odp/{$odp->id}/assign-port", ['port_number' => 3, 'customer_id' => $customer->id])->assertOk();
        $this->artisan('sync:billing-customers', ['tenant_code' => 'BILL-A'])->assertSuccessful();

        $customer->refresh();
        $this->assertSame(['ODP-A1', 3], [$customer->odp_name, $customer->port_number]);
        $this->assertNotNull($customer->port_changed_at);

        $supported = true;
        $this->artisan('sync:billing-customers', ['tenant_code' => 'BILL-A'])->assertSuccessful();
        $this->assertNull($customer->fresh()->port_changed_at);
    }

    public function test_rejected_port_push_is_retried(): void
    {
        $customer = $this->customer(1);
        Customer::whereKey($customer->id)->update(['odp_name' => 'ODP-A1', 'port_number' => 2, 'port_changed_at' => now()]);
        Http::fake(['*' => Http::response(['status' => false], 422)]);

        try {
            (new PushCustomerPortJob($customer->id))->handle();
            $this->fail('Penolakan billing harus membuat job gagal.');
        } catch (RequestException) {
            $this->assertNotNull($customer->fresh()->port_changed_at);
        }
    }

    public function test_moving_a_customer_frees_the_old_odp(): void
    {
        Queue::fake();
        $old = $this->odp('ODP-A1', ['total_ports' => 1]);
        $new = $this->odp('ODP-A2');
        $customer = $this->customer(1);
        $this->loginAs('operator');

        $this->postJson("/maps/odp/{$old->id}/assign-port", ['port_number' => 1, 'customer_id' => $customer->id])->assertOk();
        $this->assertSame('full', $old->fresh()->status);
        $this->postJson("/maps/odp/{$new->id}/assign-port", ['port_number' => 1, 'customer_id' => $customer->id])->assertOk();

        $this->assertSame([0, 'active'], [$old->fresh()->used_ports, $old->fresh()->status]);
        $this->assertSame(1, $new->fresh()->used_ports);
    }

    public function test_renaming_an_odp_keeps_its_customers_and_rejects_duplicates(): void
    {
        Queue::fake();
        $odp = $this->odp('ODP-A1');
        $this->odp('ODP-A2');
        $customer = $this->customer(1, ['odp_name' => 'ODP-A1', 'port_number' => 1]);
        $this->loginAs('operator');
        $data = ['latitude' => -6, 'longitude' => 107, 'total_ports' => 16, 'status' => 'active'];

        $this->post("/maps/odp/{$odp->id}", $data + ['code_odp' => 'a2'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('ODP-A1', $odp->fresh()->code_odp);

        $this->post("/maps/odp/{$odp->id}", $data + ['code_odp' => 'b9'])->assertSessionHas('success');
        $this->assertSame('ODP-B9', $odp->fresh()->code_odp);
        $this->assertSame('ODP-B9', $customer->fresh()->odp_name);
        $this->assertNotNull($customer->fresh()->port_changed_at);
        Queue::assertPushed(BroadcastOdpToBillingInstancesJob::class, fn ($job) => $job->oldCode === 'ODP-A1');
    }

    public function test_odp_broadcast_retries_each_billing_separately(): void
    {
        $odp = $this->odp('ODP-A1');
        $down = BillingInstance::create(['tenant_code' => 'BILL-B', 'name' => 'B', 'domain_url' => 'https://bill-b.example.test', 'api_key' => 'kunci-b', 'is_active' => true]);

        Queue::fake();
        (new BroadcastOdpToBillingInstancesJob($odp))->handle();
        Queue::assertPushed(BroadcastOdpToBillingInstancesJob::class, 2);

        Http::fake(['*bill-a*' => Http::response(['status' => true]), '*bill-b*' => Http::response([], 503)]);
        (new BroadcastOdpToBillingInstancesJob($odp, null, $this->billing->id))->handle();
        $this->expectException(RequestException::class);
        (new BroadcastOdpToBillingInstancesJob($odp, null, $down->id))->handle();
    }

    public function test_failed_ticket_webhook_is_retried_with_the_current_status(): void
    {
        $ticket = $this->ticket(['status' => 'close']);
        $job = new DispatchBillingWebhookJob($this->billing, ['event' => 'status_updated', 'status' => 'process'], $ticket->id);

        Http::fakeSequence()->push([], 503)->push(['status' => true, 'help_id' => 9]);
        try {
            $job->handle();
            $this->fail('Error dari billing harus membuat job gagal.');
        } catch (RequestException) {
        }
        $job->handle();

        [$request] = Http::recorded()->last();
        $this->assertSame('close', $request['status']);
        $expected = hash_hmac('sha256', $request->header('X-Central-Timestamp')[0] . '.' . $request->body(), 'kunci-a');
        $this->assertSame($expected, $request->header('X-Central-Signature')[0]);
        $this->assertNull($ticket->fresh()->remote_ticket_id);
    }

    public function test_resent_ticket_is_stored_once_per_billing(): void
    {
        BillingInstance::create(['tenant_code' => 'BILL-B', 'name' => 'B', 'api_key' => 'kunci-b', 'is_active' => true]);
        $data = ['remote_ticket_id' => '77', 'no_services' => '101', 'customer_name' => 'X', 'problem_description' => 'LOS'];

        $first = $this->postJson('/api/v1/tickets', $data, ['X-API-KEY' => 'kunci-a'])->assertCreated();
        $this->postJson('/api/v1/tickets', $data, ['X-API-KEY' => 'kunci-a'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.ticket_id', $first->json('data.ticket_id'));
        $this->postJson('/api/v1/tickets', $data, ['X-API-KEY' => 'kunci-b'])->assertCreated();
        unset($data['remote_ticket_id']);
        $this->postJson('/api/v1/tickets', $data, ['X-API-KEY' => 'kunci-a'])->assertCreated();
        $this->postJson('/api/v1/tickets', $data, ['X-API-KEY' => 'kunci-a'])->assertCreated();

        $this->assertSame(4, Ticket::count());
    }

    public function test_mysqldump_warnings_stay_out_of_the_backup(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dump-' . uniqid();
        File::makeDirectory($dir);
        if (PHP_OS_FAMILY === 'Windows') {
            File::put("$dir/mysqldump.bat", "@echo off\r\necho Deprecated program name 1>&2\r\nfor /L %%i in (1,1,20) do echo -- isi dump\r\nexit /b 0\r\n");
        } else {
            File::put("$dir/mysqldump", "#!/bin/sh\necho 'Deprecated program name' >&2\nfor i in \$(seq 20); do echo '-- isi dump'; done\n");
            chmod("$dir/mysqldump", 0755);
        }
        $path = getenv('PATH');
        putenv("PATH=$dir" . PATH_SEPARATOR . $path);

        try {
            $dump = new ReflectionMethod(DatabaseBackupService::class, 'tryMysqldump');
            $done = $dump->invoke(app(DatabaseBackupService::class), ['host' => 'x', 'database' => 'x', 'username' => 'x'], "$dir/out.sql");

            $this->assertTrue($done);
            $this->assertStringNotContainsString('Deprecated', File::get("$dir/out.sql"));
            $this->assertStringContainsString('-- isi dump', File::get("$dir/out.sql"));
            $this->assertFileDoesNotExist("$dir/out.sql.err");
        } finally {
            putenv("PATH=$path");
            File::deleteDirectory($dir);
        }
    }

    public function test_csv_export_includes_action_and_closing_time(): void
    {
        $ticket = $this->ticket(['status' => 'close']);
        TicketTimeline::create(['ticket_id' => $ticket->id, 'status' => 'close', 'remark' => 'Ubah status ke Selesai: Ganti kabel dropcore']);
        DB::table('ticket_timelines')->update(['created_at' => '2026-01-02 03:04:05']);
        $this->loginAs('admin');

        $csv = $this->get('/tickets/export/csv')->assertOk()->streamedContent();

        $this->assertStringContainsString('Ganti kabel dropcore', $csv);
        $this->assertStringContainsString('2026-01-02 03:04:05', $csv);
    }

    public function test_tickets_can_only_be_assigned_to_active_technicians(): void
    {
        Queue::fake();
        $ticket = $this->ticket();
        $admin = $this->loginAs('admin');
        $inactive = User::factory()->create(['role' => 'technician', 'is_active' => false]);
        $active = User::factory()->create(['role' => 'technician', 'is_active' => true]);

        foreach ([$admin, $inactive] as $user) {
            $this->post("/tickets/{$ticket->id}/assign", ['technician_id' => $user->id])->assertSessionHasErrors('technician_id');
        }
        $this->post("/tickets/{$ticket->id}/assign", ['technician_id' => $active->id])->assertSessionHasNoErrors();
        $this->assertSame($active->id, $ticket->fresh()->assigned_technician_id);
    }

    public function test_phone_numbers_are_unique_between_users(): void
    {
        $admin = $this->loginAs('admin');
        $user = User::factory()->create(['role' => 'technician', 'phone' => '0811', 'is_active' => true]);
        $data = ['name' => 'Baru', 'email' => 'baru@example.test', 'phone' => '0811', 'role' => 'technician', 'password' => 'password123'];

        $this->post(route('users.store'), $data)->assertSessionHasErrors('phone');
        $this->put(route('users.update', $user->id), ['name' => 'Sama', 'email' => $user->email, 'phone' => '0811', 'role' => 'technician', 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->post(route('users.store'), ['phone' => '0812'] + $data)->assertSessionHasNoErrors();
    }

    public function test_billing_can_push_free_customers(): void
    {
        $row = fn (int $id, string $status) => ['remote_customer_id' => $id, 'no_services' => "$id", 'name' => "P$id", 'status' => $status];

        $this->postJson('/api/v1/sync-customer', [$row(1, 'active'), $row(2, 'free')], ['X-API-KEY' => 'kunci-a'])->assertOk();
        $this->assertSame('free', Customer::where('remote_customer_id', 2)->value('status'));
        $this->postJson('/api/v1/sync-customer', $row(3, 'ngawur'), ['X-API-KEY' => 'kunci-a'])->assertUnprocessable();
    }

    public function test_only_staff_can_start_a_billing_sync(): void
    {
        Queue::fake();
        $this->loginAs('technician');
        $this->post(route('customers.syncBilling'), ['tenant_code' => 'all'])->assertForbidden();
        $this->get(route('customers.index'))->assertOk()->assertDontSee('customerSync');

        $this->loginAs('operator');
        $this->get(route('customers.index'))->assertOk()->assertSee('customerSync');
        $this->post(route('customers.syncBilling'), ['tenant_code' => 'TIDAK-ADA'])->assertSessionHas('error');
        Queue::assertNothingPushed();
        $this->post(route('customers.syncBilling'), ['tenant_code' => 'BILL-A'])->assertSessionHas('success');
        Queue::assertPushed(SyncBillingCustomersJob::class, 1);
    }

    #[DataProvider('malformedUrls')]
    public function test_malformed_search_urls_are_bad_requests(string $url): void
    {
        $this->loginAs('admin');
        $this->get($url)->assertBadRequest();
    }

    public static function malformedUrls(): array
    {
        return [['/tickets?search[]=x'], ['/customers?search[]=x'], ['/customers/live-search?q[]=a']];
    }

    public function test_central_controller_stores_odps_and_ports_from_central(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ci3');
        $pdo = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE m_odp (id_odp INTEGER PRIMARY KEY, code_odp TEXT, latitude TEXT, longitude TEXT, total_port INT, remark TEXT, created INT, create_by INT);
            CREATE TABLE customer (customer_id INTEGER PRIMARY KEY, no_services TEXT, id_odp INT, no_port_odp INT);
            INSERT INTO m_odp (id_odp, code_odp, latitude, longitude) VALUES (1, 'A1-CABANG', '1', '1'), (2, 'A1-C1', '1', '1'), (3, 'ODP-B1', '1', '1');
            INSERT INTO customer VALUES (7, '107', NULL, NULL), (8, '108', 3, 4);");
        $call = function (string $method, array $body) use ($file) {
            $process = new Process([PHP_BINARY, base_path('tests/Fixtures/run-central.php'), $file, $method, json_encode($body)], null, ['CENTRAL_API_KEY' => false]);
            return json_decode($process->mustRun()->getOutput(), true)['code'];
        };
        $row = fn (string $sql) => $pdo->query($sql)->fetch(PDO::FETCH_NUM);

        try {
            $port = ['customer_id' => 7, 'no_services' => '107', 'port_number' => 5];
            $this->assertSame(200, $call('customer_port', $port + ['code_odp' => 'ODP-A1']));
            $this->assertEquals([2, 5], $row('SELECT id_odp, no_port_odp FROM customer WHERE customer_id = 7'));

            $this->assertSame(200, $call('customer_port', $port + ['code_odp' => 'ODP-Z9', 'latitude' => '-6', 'longitude' => '107', 'total_ports' => 8]));
            $this->assertEquals(['Z9', '-6', 8], $row('SELECT code_odp, latitude, total_port FROM m_odp JOIN customer USING (id_odp) WHERE customer_id = 7'));

            $this->assertSame(200, $call('customer_port', ['customer_id' => 7, 'no_services' => '107', 'code_odp' => null, 'port_number' => null]));
            $this->assertSame([null, null], $row('SELECT id_odp, no_port_odp FROM customer WHERE customer_id = 7'));

            $this->assertSame(422, $call('customer_port', ['customer_id' => 8, 'no_services' => '999', 'code_odp' => null]));
            $this->assertSame(400, $call('customer_port', []));
            $this->assertEquals([3, 4], $row('SELECT id_odp, no_port_odp FROM customer WHERE customer_id = 8'));

            $this->assertSame(200, $call('odp_sync', ['code_odp' => 'ODP-B2', 'old_code' => 'ODP-B1', 'latitude' => '-7', 'longitude' => '108', 'total_ports' => 24]));
            $this->assertEquals(['B2', '-7', 24], $row('SELECT code_odp, latitude, total_port FROM m_odp WHERE id_odp = 3'));
            $this->assertSame(200, $call('odp_sync', ['code_odp' => 'ODP-B2', 'latitude' => null, 'longitude' => null, 'total_ports' => 16]));
            $this->assertEquals(['-7', 16], $row('SELECT latitude, total_port FROM m_odp WHERE id_odp = 3'));
            $this->assertSame(200, $call('odp_sync', ['code_odp' => 'ODP-C1', 'latitude' => '-8', 'longitude' => '109', 'total_ports' => 8]));
            $this->assertSame(400, $call('odp_sync', []));
            $this->assertEquals([5], $row('SELECT COUNT(*) FROM m_odp'));
        } finally {
            $pdo = null;
            @unlink($file);
        }
    }
}
