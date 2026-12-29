<?php

namespace Tests\Feature;

use App\Console\Commands\SyncBillingCustomersCommand;
use App\Jobs\PushCustomerPortJob;
use App\Jobs\SendTicketTelegramNotificationJob;
use App\Jobs\SyncBillingCustomersJob;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\TechnicianGroup;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\OdpSyncService;
use App\Services\TelegramService;
use App\Support\GpsCoordinates;
use App\Support\PhoneNumber;
use App\Support\PingResult;
use Database\Seeders\ProductionOdpSeeder;
use Illuminate\Console\OutputStyle;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DataConsistencyRegressionTest extends TestCase
{
    use RefreshDatabase;

    private BillingInstance $billing;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->billing = $this->billing('BILL-A');
    }

    private function billing(string $code): BillingInstance
    {
        return BillingInstance::create([
            'tenant_code' => $code, 'name' => $code, 'domain_url' => 'https://' . strtolower($code) . '.example.test',
            'api_key' => "kunci-$code", 'is_active' => true,
        ]);
    }

    private function loginAs(string $role, array $extra = []): User
    {
        $user = $this->user($role, $extra);
        $this->actingAs($user);

        return $user;
    }

    private function user(string $role, array $extra = []): User
    {
        return User::factory()->create($extra + ['role' => $role, 'is_active' => true]);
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

    private function ticket(string $number, array $extra = []): Ticket
    {
        return Ticket::create($extra + [
            'ticket_number' => $number, 'billing_instance_id' => $this->billing->id, 'no_services' => '101',
            'customer_name' => 'Pelanggan', 'problem_description' => 'LOS', 'status' => 'pending',
        ]);
    }

    private function billingRow(Customer $customer, array $extra = []): array
    {
        return $extra + [
            'customer_id' => $customer->remote_customer_id, 'no_services' => $customer->no_services,
            'name' => $customer->name, 'odp_name' => $customer->odp_name, 'no_port_odp' => $customer->port_number,
        ];
    }

    private function sync(): void
    {
        $this->artisan('sync:billing-customers', ['tenant_code' => 'BILL-A'])->assertSuccessful();
    }

    public static function coordinates(): array
    {
        return [
            'koma tersisa' => ['-6.13, ', '106.67', '-6.13', '106.67'],
            'tanda kutip' => ['"-6.13,', ' 106.67 "', '-6.13', '106.67'],
            'terbalik' => ['106.67', '-6.13', '-6.13', '106.67'],
            'satu kolom' => ['-6.13, 106.67', 'https://maps.app.goo.gl/x', '-6.13', '106.67'],
            'derajat' => ["6°08'49.5\"S ", "106°39'29.1\"E", '-6.1470833', '106.6580833'],
            'derajat, huruf di kolom lain' => ["6┬░08'49.5\"", "S 106┬░39'29.1\"E", '-6.1470833', '106.6580833'],
            'derajat tanpa arah' => ["6°08'49.5", "106°39'29.1", null, null],
            'bukan koordinat' => ['belum ada', '-', null, null],
            'nol' => ['0', '0', null, null],
            'kosong' => [null, '', null, null],
        ];
    }

    #[DataProvider('coordinates')]
    public function test_billing_coordinates_are_cleaned(?string $lat, ?string $lng, ?string $wantLat, ?string $wantLng): void
    {
        $gps = GpsCoordinates::normalize($lat, $lng);

        $this->assertSame([$wantLat, $wantLng], [$gps['latitude'] ?? null, $gps['longitude'] ?? null]);
    }

    public function test_sync_stores_clean_coordinates_and_the_map_corrects_old_rows(): void
    {
        $customer = $this->customer(1, ['latitude' => '106.67', 'longitude' => '-6.13']);
        $this->loginAs('admin');

        $shown = $this->get('/maps')->assertOk()->viewData('markedCustomers')->first();
        $this->assertSame(['-6.13', '106.67'], [$shown->latitude, $shown->longitude]);

        Http::fake([
            '*/central/customers*' => Http::response(['data' => [$this->billingRow($customer, ['latitude' => '106.67, ', 'longitude' => '"-6.13'])]]),
            '*' => Http::response([], 404),
        ]);
        $this->sync();

        $this->assertSame(['-6.13', '106.67'], [$customer->fresh()->latitude, $customer->fresh()->longitude]);
    }

    public function test_ticket_location_comes_from_its_own_customer(): void
    {
        Queue::fake();
        $this->customer(1, ['latitude' => null, 'longitude' => null]);
        $this->customer(2, ['latitude' => '107.2,', 'longitude' => '-6.2']);
        $this->loginAs('operator');
        $form = ['billing_instance_id' => $this->billing->id, 'customer_name' => 'P', 'problem_description' => 'LOS', 'latitude' => '-1', 'longitude' => '100'];

        $this->post('/tickets', $form + ['no_services' => '101'])->assertSessionHasNoErrors();
        $this->post('/tickets', $form + ['no_services' => '102'])->assertSessionHasNoErrors();

        $this->assertNull(Ticket::where('no_services', '101')->first()->latitude);
        $this->assertSame('-6.2', Ticket::where('no_services', '102')->first()->latitude);

        unset($form['billing_instance_id']);
        $this->post('/tickets', $form + ['no_services' => '101'])->assertSessionHasErrors('billing_instance_id');
    }

    public static function pings(): array
    {
        $linux = fn (string $loss, string $rtt = '') => "3 packets transmitted, x received, $loss packet loss, time 2003ms\n$rtt";
        $windows = fn (string $replies) => "$replies\r\nPing statistics for 10.0.0.9:\r\n    Packets: Sent = 3, Received = 3, Lost = 0 (0% loss),";
        $rtt = 'rtt min/avg/max/mdev = 8.1/9.2/10.3/0.5 ms';

        return [
            [$linux('0%', $rtt), 0, false, 'online', 0.0, 9.2],
            [$linux('33.3333%', $rtt), 0, false, 'unstable', 33.3, 9.2],
            [$linux('66.6667%', $rtt), 0, false, 'unstable', 66.7, 9.2],
            [$linux('100%'), 1, false, 'offline', 100.0, null],
            [$windows(str_repeat("Reply from 10.0.0.9: bytes=32 time=2ms TTL=64\r\n", 3)) . "\r\n    Minimum = 2ms, Maximum = 2ms, Average = 2ms", 0, true, 'online', 0.0, 2.0],
            [$windows(str_repeat("Reply from 10.0.0.1: TTL expired in transit.\r\n", 3)), 0, true, 'offline', 100.0, null],
            [$windows("Reply from 10.0.0.9: bytes=32 time<1ms TTL=64\r\n" . str_repeat("Reply from 10.0.0.1: Destination host unreachable.\r\n", 2)), 0, true, 'unstable', 66.7, 1.0],
        ];
    }

    #[DataProvider('pings')]
    public function test_ping_status_matches_real_replies(string $output, int $exit, bool $windows, string $status, float $loss, ?float $avg): void
    {
        $result = PingResult::parse($output, $exit, $windows);

        $this->assertSame([$status, $loss, $avg], [$result['status'], $result['packet_loss'], $result['avg']]);
    }

    public function test_pdf_with_more_than_one_part_is_complete(): void
    {
        for ($i = 1; $i <= 101; $i++) {
            $this->ticket("TKT-$i");
        }
        $this->loginAs('admin');

        $pdf = $this->get('/tickets/export/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
    }

    public function test_port_sent_during_a_sync_is_not_overwritten(): void
    {
        $this->odp('ODP-A1');
        $pending = $this->customer(1);
        $moved = $this->customer(2);
        $edited = $this->customer(3);
        Queue::fake();
        $pending->movePort('ODP-A1', 3);
        $old = array_map(fn ($c) => $this->billingRow($c, ['odp_name' => null, 'no_port_odp' => null]), [$pending, $moved]);
        $old[] = $this->billingRow($edited, ['odp_name' => 'A1', 'no_port_odp' => 9]);

        Http::fake([
            '*/central/customer_port' => Http::response(['status' => true]),
            '*/central/customers*' => function () use ($pending, $moved, $old) {
                // Both changes reach billing after it prepared this answer.
                $moved->movePort('ODP-A1', 4);
                (new PushCustomerPortJob($pending->id))->handle();
                (new PushCustomerPortJob($moved->id))->handle();

                return Http::response(['data' => $old]);
            },
            '*' => Http::response([], 404),
        ]);
        $this->sync();

        $this->assertSame([3, 4, 9], [$pending->fresh()->port_number, $moved->fresh()->port_number, $edited->fresh()->port_number]);
        $this->assertSame(3, Customer::where('odp_name', 'ODP-A1')->count());
    }

    public function test_sync_removes_only_customers_missing_from_billing(): void
    {
        $gone = $this->customer(1);
        $kept = $this->customer(2);
        $other = Customer::create(['billing_node_id' => $this->billing('BILL-B')->id, 'remote_customer_id' => 1, 'no_services' => '1', 'name' => 'B', 'status' => 'active']);
        Http::fake(['*/central/customers*' => Http::response(['data' => [$this->billingRow($kept)]]), '*' => Http::response([], 404)]);

        $this->sync();

        $this->assertEqualsCanonicalizing([$kept->id, $other->id], Customer::pluck('id')->all());
        $this->assertNull($gone->fresh());
    }

    public function test_fresh_odp_sync_only_clears_odps_of_that_billing(): void
    {
        foreach (['ODP-A1', 'ODP-SAMA', 'ODP-B1', 'ODP-KOSONG'] as $code) {
            $this->odp($code);
        }
        $other = $this->billing('BILL-B')->id;
        $this->customer(1, ['odp_name' => 'ODP-A1']);
        $this->customer(2, ['odp_name' => 'ODP-SAMA']);
        $this->customer(3, ['odp_name' => 'ODP-SAMA', 'billing_node_id' => $other]);
        $this->customer(4, ['odp_name' => 'ODP-B1', 'billing_node_id' => $other]);
        Http::fake(['*/central/odps' => Http::response(['data' => [['code' => 'C1']]])]);

        app(OdpSyncService::class)->syncTenant($this->billing, true);

        $this->assertEqualsCanonicalizing(['ODP-SAMA', 'ODP-B1', 'ODP-KOSONG', 'ODP-C1'], Odp::pluck('code_odp')->all());
    }

    public function test_deleted_odp_stays_deleted_until_it_is_used_again(): void
    {
        Queue::fake();
        $odp = $this->odp('ODP-A1');
        $customer = $this->customer(1, ['odp_name' => 'ODP-A1', 'port_number' => 1]);
        $this->loginAs('admin');

        $this->delete("/maps/odp/{$odp->id}")->assertSessionHas('error');
        $this->assertNotNull($odp->fresh());

        $customer->update(['odp_name' => null, 'port_number' => null]);
        $this->delete("/maps/odp/{$odp->id}")->assertSessionHas('success');

        $row = $this->billingRow($customer);
        Http::fake([
            '*/central/customers*' => function () use (&$row) { return Http::response(['data' => [$row]]); },
            '*/central/odps' => Http::response(['data' => [['code' => 'A1']]]),
            '*' => Http::response([], 404),
        ]);
        $this->sync();
        $this->assertSame(0, Odp::count());

        $row = ['odp_name' => 'A1', 'no_port_odp' => 2] + $row;
        $this->sync();
        $this->assertSame(['-6.1', 1], [Odp::sole()->latitude, Odp::sole()->used_ports]);

        $customer->fresh()->update(['odp_name' => null, 'port_number' => null]);
        $this->delete('/maps/odp/' . Odp::sole()->id);
        $this->post('/maps/odp', ['code_odp' => 'A1', 'latitude' => -7, 'longitude' => 108, 'total_ports' => 8, 'status' => 'active'])->assertSessionHas('success');
        $this->assertSame('-7', Odp::sole()->latitude);
    }

    public function test_used_ports_agree_and_a_conflicting_port_is_emptied(): void
    {
        Queue::fake();
        $odp = $this->odp('ODP-A1');
        $customers = [
            $this->customer(1, ['odp_name' => 'ODP-A1', 'port_number' => 1]),
            $this->customer(2, ['odp_name' => 'ODP-A1', 'port_number' => 1]),
            $this->customer(3, ['odp_name' => 'ODP-A1']),
        ];
        Http::fake(['*/central/customers*' => Http::response(['data' => array_map(fn ($c) => $this->billingRow($c), $customers)]), '*' => Http::response([], 404)]);
        $this->sync();
        $this->loginAs('operator');

        $this->assertSame(2, $odp->fresh()->used_ports);
        $this->getJson("/maps/odp/{$odp->id}/ports")->assertJsonPath('odp.used_ports', 2);

        $new = $this->customer(4);
        $this->postJson("/maps/odp/{$odp->id}/assign-port", ['port_number' => 1, 'customer_id' => $new->id])->assertOk();

        $this->assertSame([$new->id], Customer::where('port_number', 1)->pluck('id')->all());
        $this->assertSame(4, $odp->fresh()->used_ports);
    }

    public function test_direct_database_sync_keeps_ip_and_isolation(): void
    {
        config(['database.connections.billing_ci3' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $ci3 = DB::connection('billing_ci3');
        $ci3->statement('create table m_odp (id_odp, code_odp)');
        $ci3->statement('create table customer (customer_id, name, no_services, email, address, no_wa, c_status, connection, latitude, longitude, user_profile, cust_amount, user_mikrotik, id_odp, no_port_odp)');
        $ci3->table('m_odp')->insert(['id_odp' => 1, 'code_odp' => 'A1']);
        $ci3->table('customer')->insert(['customer_id' => 1, 'name' => 'P', 'no_services' => '101', 'c_status' => 'Aktif', 'connection' => 1, 'id_odp' => 1, 'latitude' => '106.67', 'longitude' => '-6.13']);
        $customer = $this->customer(1, ['ip_address' => '10.0.0.5', 'status' => 'isolated']);

        $command = app(SyncBillingCustomersCommand::class);
        $command->setLaravel(app());
        $command->setInput($input = new ArrayInput([], $command->getDefinition()));
        $command->setOutput(new OutputStyle($input, new NullOutput()));
        $synced = (new ReflectionMethod($command, 'syncFromDirectDatabase'))->invoke($command, $this->billing, collect());
        DB::purge('billing_ci3');

        $customer->refresh();
        $this->assertSame(1, $synced);
        $this->assertSame(['10.0.0.5', 'isolated', 'ODP-A1', '-6.13'], [$customer->ip_address, $customer->status, $customer->odp_name, $customer->latitude]);
    }

    public function test_users_with_ticket_history_cannot_be_deleted(): void
    {
        $technician = $this->user('technician');
        $unused = $this->user('technician');
        $this->ticket('TKT-1', ['status' => 'close', 'assigned_technician_id' => $technician->id]);
        $this->loginAs('admin');

        $this->delete("/users/{$technician->id}")->assertSessionHas('error');
        $this->delete("/users/{$unused->id}")->assertSessionHas('success');

        $this->assertNotNull($technician->fresh());
        $this->assertNull($unused->fresh());
    }

    public function test_failed_telegram_message_is_retried_per_chat(): void
    {
        config(['services.telegram.bot_token' => 'token', 'services.telegram.chat_id' => '-1']);
        Http::fake(['*' => Http::response(['ok' => false], 429)]);
        Queue::fake();
        $group = fn (string $code) => TechnicianGroup::create(['name' => $code, 'code' => $code, 'telegram_chat_id' => "-$code", 'is_active' => true])->id;
        $ticket = $this->ticket('TKT-1', ['technician_group_id' => $group('11'), 'assigned_technician_id' => $this->user('technician', ['technician_group_id' => $group('22')])->id]);

        (new SendTicketTelegramNotificationJob($ticket, 'ticket_created'))->handle(app(TelegramService::class));

        Http::assertNothingSent();
        $jobs = Queue::pushed(SendTicketTelegramNotificationJob::class);
        $this->assertSame(['-11', '-22'], $jobs->map(fn ($job) => $job->destination['chat_id'])->all());

        $this->expectException(\RuntimeException::class);
        $jobs->first()->handle(app(TelegramService::class));
    }

    public function test_api_prefers_the_ticket_number_of_billing(): void
    {
        $first = $this->ticket('TKT-1');
        $this->ticket('TKT-2', ['remote_ticket_id' => (string) $first->id]);
        $last = $this->ticket('TKT-3');
        $show = fn (string $id) => $this->getJson("/api/v1/tickets/$id", ['X-API-KEY' => 'kunci-BILL-A']);

        $show((string) $first->id)->assertJsonPath('data.ticket_number', 'TKT-2');
        $show((string) $last->id)->assertJsonPath('data.ticket_number', 'TKT-3');
        $show('TKT-1')->assertJsonPath('data.ticket_number', 'TKT-1');
        $show($last->id . 'abc')->assertNotFound();
    }

    public function test_notes_are_not_cut_at_the_word_dari(): void
    {
        $clean = fn (string $note, string $device = 'Windows 10 127.0.0.1 Chrome 153.0.0.0') => (new Ticket)->cleanActionRemark("Ubah status ke Selesai: $note dari $device");

        $this->assertSame('Ganti IP dari 192.168.1.1 ke 10.0.0.1', $clean('Ganti IP dari 192.168.1.1 ke 10.0.0.1'));
        $this->assertSame('Pindah dari Android TV ke STB', $clean('Pindah dari Android TV ke STB', 'iOS ::1 Safari 604.1'));
        $this->assertSame('Normal', $clean('Normal', 'Android 2001:db8::1 Firefox 130.0'));
    }

    public function test_group_of_the_previous_technician_does_not_stay(): void
    {
        Queue::fake();
        $group = fn (string $code) => TechnicianGroup::create(['name' => $code, 'code' => $code, 'is_active' => true])->id;
        [$chosen, $own] = [$group('G1'), $group('G2')];
        [$plain, $member] = [$this->user('technician'), $this->user('technician', ['technician_group_id' => $own])];
        $ticket = $this->ticket('TKT-1', ['technician_group_id' => $chosen]);
        $this->loginAs('operator');

        foreach ([[$plain, $chosen], [$member, $own], [$plain, null]] as [$technician, $expected]) {
            $this->post("/tickets/{$ticket->id}/assign", ['technician_id' => $technician->id])->assertSessionHas('success');
            $this->assertSame($expected, $ticket->fresh()->technician_group_id);
        }
    }

    public function test_dashboard_counts_tickets_on_the_day_they_were_closed(): void
    {
        $old = $this->ticket('TKT-1', ['status' => 'close']);
        $this->ticket('TKT-2', ['status' => 'close']);
        TicketTimeline::create(['ticket_id' => $old->id, 'status' => 'close', 'remark' => 'ok']);
        DB::table('ticket_timelines')->update(['created_at' => now()->subDays(30)]);
        $this->loginAs('admin');

        // TKT-1 was closed 30 days ago; TKT-2 has no closing entry, so its last change counts.
        $this->assertSame([0, 0, 0, 0, 0, 0, 1], $this->get('/dashboard')->assertOk()->viewData('trendClosed'));
    }

    public function test_every_customer_appears_once_across_pages(): void
    {
        foreach (range(1, 60) as $i) {
            $this->customer($i);
        }
        DB::table('customers')->update(['updated_at' => now()]);
        $this->loginAs('admin');

        foreach (['/customers?page=' => 'customers', '/maps?unmarked_page=' => 'unmarkedCustomers'] as $url => $list) {
            // SQLite keeps insertion order anyway and MySQL quotes with backticks, so check the tie-breaker in the query itself.
            DB::enableQueryLog();
            $ids = collect(range(1, 5))->flatMap(fn (int $page) => $this->get($url . $page)->viewData($list)->pluck('id'));
            $queries = collect(DB::getQueryLog())->pluck('query')->map(fn (string $sql) => str_replace('`', '"', $sql))
                ->filter(fn (string $sql) => str_contains($sql, 'order by "updated_at" desc'));
            DB::flushQueryLog();

            $this->assertCount(60, $ids->unique());
            $this->assertNotEmpty($queries);
            $queries->each(fn (string $sql) => $this->assertStringContainsString('"updated_at" desc, "id" asc', $sql));
        }
    }

    public function test_unreachable_router_does_not_erase_the_last_ip(): void
    {
        [$offline, $online] = [$this->customer(1, ['ip_address' => '10.0.0.5']), $this->customer(2, ['ip_address' => '10.0.0.6'])];
        Http::fake(['*/central/customers*' => Http::response(['data' => [
            $this->billingRow($offline, ['ip_address' => null]), $this->billingRow($online, ['ip_address' => '10.0.0.7']),
        ]]), '*' => Http::response([], 404)]);

        $this->sync();

        $this->assertSame(['10.0.0.5', '10.0.0.7'], [$offline->fresh()->ip_address, $online->fresh()->ip_address]);
    }

    public function test_customer_push_changes_only_the_fields_it_contains(): void
    {
        $odp = $this->odp('ODP-A1');
        $other = $this->odp('ODP-B1');
        $kept = ['ip_address' => '10.0.0.5', 'odp_name' => 'ODP-A1', 'port_number' => 4, 'latitude' => '-6.1', 'longitude' => '107.1', 'status' => 'isolated', 'phone' => '08'];
        $customer = $this->customer(1, $kept);
        $push = fn (array $data) => $this->postJson('/api/v1/sync-customer', $data, ['X-API-KEY' => 'kunci-BILL-A'])->assertOk();
        $base = ['remote_customer_id' => 1, 'no_services' => '101', 'name' => 'Baru'];

        $push([$base, ['remote_customer_id' => 2] + $base]);
        $this->assertEquals($kept + ['name' => 'Baru'], $customer->fresh()->only([...array_keys($kept), 'name']));
        $this->assertSame('active', Customer::where('remote_customer_id', 2)->sole()->status);
        $this->assertSame(1, $odp->fresh()->used_ports);

        $push([['odp_name' => 'b1', 'phone' => null, 'latitude' => -6.5, 'longitude' => 107.5] + $base]);
        $customer->refresh();
        $this->assertSame(['ODP-B1', null, null, '-6.5'], [$customer->odp_name, $customer->port_number, $customer->phone, $customer->latitude]);
        $this->assertSame([0, 1], [$odp->fresh()->used_ports, $other->fresh()->used_ports]);

        $push(['no_port_odp' => 3, 'latitude' => -6.7, 'longitude' => 107] + $base);
        $this->assertSame([3, '-6.7'], [$customer->fresh()->port_number, $customer->fresh()->latitude]);
    }

    public function test_ticket_api_accepts_numeric_coordinates(): void
    {
        Queue::fake();
        $this->postJson('/api/v1/tickets', ['no_services' => '1', 'customer_name' => 'P', 'problem_description' => 'LOS', 'latitude' => -6.1, 'longitude' => 107], ['X-API-KEY' => 'kunci-BILL-A'])->assertCreated();

        $this->assertSame('-6.1', Ticket::sole()->latitude);
    }

    public function test_odp_list_and_edit_use_the_real_port_count(): void
    {
        Queue::fake();
        $odp = $this->odp('ODP-A1', ['total_ports' => 3]);
        foreach ([1, 1, 2] as $i => $port) {
            $this->customer($i + 1, ['odp_name' => 'ODP-A1', 'port_number' => $port]);
        }
        $odp->refreshPortUsage();
        $this->loginAs('admin');

        $shown = $this->get('/maps/odp')->viewData('odpList')->sole();
        $this->assertSame([2, 'active'], [$shown->used_ports, $shown->status]);

        $form = ['code_odp' => 'ODP-A1', 'latitude' => -6, 'longitude' => 107, 'total_ports' => 2, 'used_ports' => 0, 'status' => 'active'];
        $this->post("/maps/odp/{$odp->id}", $form)->assertSessionHas('success');
        $this->assertSame([2, 'full'], [$odp->fresh()->used_ports, $odp->fresh()->status]);
    }

    public function test_odp_notes_and_photo_of_central_survive_a_sync(): void
    {
        $billing = ['code' => 'A1', 'total_ports' => 16, 'notes' => 'catatan billing', 'photo' => 'billing.jpg'];
        Http::fake([
            '*/central/odp_sync' => Http::response(['status' => true]),
            '*/central/odps' => function () use (&$billing) { return Http::response(['data' => [$billing]]); },
        ]);
        $odp = $this->odp('ODP-A1', ['photo_path' => 'odps/survei.jpg']);
        $sync = function () use ($odp) { app(OdpSyncService::class)->syncTenant($this->billing); return $odp->refresh()->notes; };
        $this->loginAs('operator');
        $save = fn (?string $notes) => $this->post("/maps/odp/{$odp->id}", ['code_odp' => 'ODP-A1', 'latitude' => -6, 'longitude' => 107, 'total_ports' => 16, 'status' => 'active', 'notes' => $notes])->assertSessionHas('success');

        $save(null);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'odp_sync') && $request['notes'] === null);
        $this->assertSame('catatan billing', $sync());
        $save('Kabel diganti');
        $this->assertSame('Kabel diganti', $sync());
        $save(null);
        $this->assertSame('', $sync());
        $this->assertSame('odps/survei.jpg', $odp->photo_path);
    }

    public function test_odp_sync_reports_a_billing_without_data(): void
    {
        Http::fake(['*' => Http::response([], 401)]);
        $this->loginAs('operator');

        $this->postJson('/maps/odp/sync', ['billing_node_id' => $this->billing->id])->assertOk()->assertJsonPath('success', false);
    }

    public function test_queue_waits_longer_than_the_longest_job(): void
    {
        foreach (glob(app_path('Jobs/*.php')) as $file) {
            $timeout = (new \ReflectionClass('App\\Jobs\\' . basename($file, '.php')))->getDefaultProperties()['timeout'] ?? 60;
            $this->assertGreaterThan($timeout, config('queue.connections.database.retry_after'), $file);
            $this->assertGreaterThan($timeout, config('queue.connections.redis.retry_after'), $file);
        }
    }

    public function test_telegram_reports_the_status_at_the_time_of_each_update(): void
    {
        config(['services.telegram.bot_token' => 'token', 'services.telegram.chat_id' => '-1', 'queue.default' => 'database']);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->loginAs('admin');
        $ticket = $this->ticket('TKT-1');

        foreach (['process', 'close'] as $status) {
            $this->post("/tickets/{$ticket->id}/status", ['status' => $status, 'remark' => $status])->assertSessionHas('success');
        }
        $this->artisan('queue:work', ['--stop-when-empty' => true]);

        $titles = Http::recorded(fn ($request) => str_contains($request->url(), 'bottoken'))->map(fn ($pair) => strtok($pair[0]['text'], "\n"))->values();
        $this->assertCount(2, $titles);
        $this->assertStringContainsString('DIPROSES', $titles[0]);
        $this->assertStringContainsString('SELESAI', $titles[1]);
    }

    public function test_edge_is_not_recorded_as_chrome(): void
    {
        Queue::fake();
        $this->loginAs('admin');
        $ticket = $this->ticket('TKT-1');

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0')
            ->post("/tickets/{$ticket->id}/status", ['status' => 'process', 'remark' => 'cek']);

        $this->assertStringEndsWith('Edge 140.0.0.0', TicketTimeline::sole()->remark);
        $this->assertSame('cek', $ticket->cleanActionRemark(TicketTimeline::sole()->remark));
    }

    /** A billing database holding only the columns the direct sync reads. */
    private function billingDatabase(array $odps, array $customers = []): SQLiteConnection
    {
        $connection = new class(new PDO('sqlite::memory:')) extends SQLiteConnection {
            public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
            {
                return $query === 'SHOW TABLES' ? [(object) ['table' => 'm_odp']] : parent::select($query, $bindings, $useReadPdo, $fetchUsing);
            }
        };
        $connection->statement('CREATE TABLE m_odp (id_odp, code_odp, latitude, longitude, total_port, remark, document, color_tube_fo, no_pole, created, create_by)');
        $connection->statement('CREATE TABLE customer (customer_id, id_odp, no_port_odp)');
        $connection->table('m_odp')->insert($odps);
        $connection->table('customer')->insert($customers);

        return $connection;
    }

    public function test_unreachable_router_is_not_reported_as_an_offline_customer(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ci3');
        $pdo = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE customer (customer_id, no_services, name, router INTEGER, user_mikrotik, mode_user);
            CREATE TABLE router (id INTEGER, alias, ip_address, username, password, port);
            INSERT INTO customer VALUES (1, '101', 'Budi', 1, 'budi', 'PPPOE');
            INSERT INTO router VALUES (1, 'POS1', '10.0.0.1', 'a', 'b', 8728);");
        $pdo = null;
        $network = fn (string $router) => json_decode((new Process(
            [PHP_BINARY, base_path('tests/Fixtures/run-central.php'), $file, 'customer_network', '{}', '101'],
            null, ['CENTRAL_API_KEY' => false, 'ROUTER' => $router]
        ))->mustRun()->getOutput(), true)['body'];

        try {
            [$up, $down] = [$network('up'), $network('down')];
        } finally {
            unlink($file);
        }
        $this->assertFalse($up['data']['is_online']);
        $this->assertNull($down['data']['is_online']);

        Http::fakeSequence('*/central/customer_network/*')->push($up)->push($down)->push($down);
        $customer = $this->customer(1, ['ip_address' => '127.0.0.1']);
        $this->loginAs('technician');
        $ping = fn () => $this->postJson("/customers/{$customer->id}/ping");

        $ping()->assertOk()->assertJsonPath('status', 'offline_mikrotik');
        $ping()->assertOk()->assertJsonPath('success', true)->assertJsonPath('customer.ip_address', '127.0.0.1')->assertJsonPath('session.is_online', null);

        $customer->update(['ip_address' => null]);
        $this->assertStringContainsString('router MikroTik', $ping()->assertUnprocessable()->json('message'));
    }

    public function test_direct_sync_never_guesses_the_odp(): void
    {
        $guesses = [$this->odp('ODP-X9'), $this->odp('ODP-A1')];
        $customers = [
            $this->customer(1, ['odp_name' => 'ODP-CBG-05', 'port_number' => 3]),
            $this->customer(2, ['odp_name' => 'ODP-A1-2', 'port_number' => 4]),
            $this->customer(3, ['odp_name' => 'ODP-LAMA', 'port_number' => 5]),
        ];
        $tenant = new class extends BillingInstance {
            public ?SQLiteConnection $fake = null;
            protected $table = 'billing_instances';
            public function getDatabaseConnection() { return $this->fake; }
        };
        $tenant = $tenant->newQuery()->find($this->billing->id);
        $tenant->fake = $this->billingDatabase(
            [['id_odp' => $guesses[0]->id, 'code_odp' => 'CBG-05'], ['id_odp' => 50, 'code_odp' => 'A1-2'], ['id_odp' => 51, 'code_odp' => 'B7-C2']],
            [['customer_id' => 1, 'id_odp' => $guesses[0]->id, 'no_port_odp' => 6], ['customer_id' => 2, 'id_odp' => 50, 'no_port_odp' => 7], ['customer_id' => 3, 'id_odp' => 51, 'no_port_odp' => 8]]
        );
        $command = app(SyncBillingCustomersCommand::class);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new NullOutput()));
        (new ReflectionMethod($command, 'enrichPortsFromDirectDatabase'))->invoke($command, $tenant);

        $this->assertSame(
            [['ODP-CBG-05', 6], ['ODP-A1-2', 7], ['ODP-B7', 8]],
            array_map(fn (Customer $customer) => array_values($customer->fresh()->only(['odp_name', 'port_number'])), $customers)
        );
    }

    public function test_odp_data_of_central_wins_over_billing(): void
    {
        Http::fake([
            '*/central/odp_sync' => Http::response([], 404),
            '*/central/odps' => Http::response(['data' => [
                ['code' => 'A1', 'name' => 'Nama billing', 'address' => 'Alamat billing', 'total_ports' => 24],
                ['code' => 'A2', 'total_ports' => 24],
                ['code' => 'A3', 'name' => 'Depan Balai Desa', 'total_ports' => 24],
            ]]),
        ]);
        $this->loginAs('operator');
        $form = ['latitude' => -6.1, 'longitude' => 107.1, 'status' => 'active'];
        $this->post('/maps/odp', $form + ['code_odp' => 'A1', 'name' => 'Depan Masjid', 'total_ports' => 32])->assertSessionHas('success');
        // 16 is also the default, so only the edit itself tells that it was chosen on purpose.
        $this->post('/maps/odp/' . $this->odp('ODP-A2')->id, $form + ['code_odp' => 'ODP-A2', 'name' => 'Pos 2', 'total_ports' => 16])->assertSessionHas('success');
        $this->odp('ODP-A3', ['name' => 'ODP A3']);

        $this->assertSame(3, app(OdpSyncService::class)->syncTenant($this->billing));
        $odps = Odp::all()->keyBy('code_odp')->map(fn (Odp $odp) => [$odp->name, $odp->total_ports, $odp->address]);
        $this->assertSame(['Depan Masjid', 32, null], $odps['ODP-A1']);
        $this->assertSame(['Pos 2', 16, null], $odps['ODP-A2']);
        $this->assertSame(['Depan Balai Desa', 24, null], $odps['ODP-A3']);

        $connection = $this->billingDatabase([
            ['code_odp' => 'A1', 'total_port' => 8, 'latitude' => '-6.9', 'longitude' => '107.9'],
            ['code_odp' => 'NEW', 'total_port' => 8, 'latitude' => '-6.9', 'longitude' => '107.9'],
        ]);
        (new ReflectionMethod(OdpSyncService::class, 'syncFromDirectDatabase'))->invoke(app(OdpSyncService::class), $this->billing, $connection, false, null);
        $odps = Odp::all()->keyBy('code_odp')->map(fn (Odp $odp) => [$odp->name, $odp->total_ports, $odp->latitude]);
        $this->assertSame(['Depan Masjid', 32, '-6.1'], $odps['ODP-A1']);
        $this->assertSame(['ODP NEW', 8, '-6.9'], $odps['ODP-NEW']);
    }

    public function test_customers_above_the_odp_capacity_can_be_seen_and_detached(): void
    {
        Queue::fake();
        $odp = $this->odp('ODP-A1');
        $customer = $this->customer(1, ['odp_name' => 'ODP-A1', 'port_number' => 20]);
        $this->loginAs('operator');

        $ports = collect($this->getJson("/maps/odp/{$odp->id}/ports")->assertOk()->json('ports'));
        $this->assertSame([...range(1, 16), 20], $ports->pluck('port_number')->all());
        $this->assertSame([20], $ports->where('over_capacity', true)->pluck('port_number')->values()->all());
        $this->assertSame($customer->id, $ports->last()['customer']['id']);

        $this->postJson("/maps/odp/{$odp->id}/detach-port", ['port_number' => 20, 'customer_id' => $customer->id])->assertOk();
        $this->assertCount(16, $this->getJson("/maps/odp/{$odp->id}/ports")->json('ports'));
    }

    public function test_odp_sync_from_the_page_recounts_ports(): void
    {
        Http::fake(['*/central/odps' => Http::response(['data' => [['code' => 'BARU', 'total_ports' => 16], ['code' => 'A1', 'total_ports' => 24]]])]);
        $odp = $this->odp('ODP-A1', ['name' => 'ODP A1']);
        foreach (range(1, 16) as $port) {
            $this->customer($port, ['odp_name' => 'ODP-A1', 'port_number' => $port]);
        }
        $this->customer(17, ['odp_name' => 'ODP-BARU', 'port_number' => 1]);
        $odp->refreshPortUsage();
        $this->assertSame('full', $odp->status);

        $this->loginAs('operator');
        $this->postJson('/maps/odp/sync', ['billing_node_id' => $this->billing->id])->assertOk();

        $this->assertSame([16, 24, 'active'], array_values($odp->fresh()->only(['used_ports', 'total_ports', 'status'])));
        $this->assertSame([1, 'active'], array_values(Odp::firstWhere('code_odp', 'ODP-BARU')->only(['used_ports', 'status'])));
    }

    public function test_odp_name_is_not_sent_to_billing_as_a_note(): void
    {
        $odp = $this->odp('ODP-A1', ['name' => 'ODP A1']);
        $customer = $this->customer(1);
        Http::fake(['*/central/customer_port' => Http::response(['status' => true])]);
        $this->loginAs('operator');
        $this->postJson("/maps/odp/{$odp->id}/assign-port", ['customer_id' => $customer->id, 'port_number' => 1])->assertOk();
        Http::assertSent(fn ($request) => $request['code_odp'] === 'ODP-A1' && $request['notes'] === null);

        $connection = $this->billingDatabase([]);
        (new ReflectionMethod(PushCustomerPortJob::class, 'pushToDatabase'))->invoke(new PushCustomerPortJob($customer->id), $connection, $customer->fresh(), $odp);
        $this->assertSame('-', $connection->table('m_odp')->value('remark'));
    }

    public function test_fresh_customer_sync_keeps_what_was_set_in_central(): void
    {
        $verified = $this->customer(1, ['latitude' => '-6.5', 'longitude' => '107.5']);
        $verified->forceFill(['gps_verified_at' => now()])->save();
        $moved = $this->customer(2, ['odp_name' => 'ODP-A1', 'port_number' => 4]);
        $moved->forceFill(['port_changed_at' => now()])->save();
        $plain = $this->customer(3);
        $gone = $this->customer(4);
        $gone->forceFill(['gps_verified_at' => now()])->save();
        $gps = ['latitude' => '-6.9', 'longitude' => '107.9'];
        Http::fake([
            '*/central/customers' => Http::response(['data' => [
                $this->billingRow($verified, $gps), $this->billingRow($moved, ['odp_name' => 'B1', 'no_port_odp' => 9]), $this->billingRow($plain, $gps),
            ]]),
            '*' => Http::response([], 404),
        ]);

        $this->artisan('sync:billing-customers', ['tenant_code' => 'BILL-A', '--fresh' => true])->assertSuccessful();

        $this->assertSame('-6.5', $verified->fresh()->latitude);
        $this->assertSame(['ODP-A1', 4], array_values($moved->fresh()->only(['odp_name', 'port_number'])));
        $this->assertNull($plain->fresh());
        $this->assertSame('-6.9', Customer::firstWhere('remote_customer_id', 3)->latitude);
        $this->assertSame(3, Customer::count());
    }

    public function test_api_accepts_numbers_for_text_fields(): void
    {
        Queue::fake();
        $key = ['X-API-KEY' => 'kunci-BILL-A'];
        $ticket = ['remote_ticket_id' => 512, 'no_services' => 101, 'customer_name' => 'P', 'customer_phone' => 62812, 'problem_description' => 'LOS'];

        $this->postJson('/api/v1/tickets', $ticket, $key)->assertCreated();
        $this->postJson('/api/v1/tickets', $ticket, $key)->assertOk();
        $this->assertSame(['512', '101', '62812'], array_values(Ticket::sole()->only(['remote_ticket_id', 'no_services', 'customer_phone'])));

        $customer = ['remote_customer_id' => 1, 'no_services' => 101, 'name' => 'A', 'phone' => 62812];
        $this->postJson('/api/v1/sync-customer', $customer, $key)->assertOk();
        $this->postJson('/api/v1/sync-customer', [$customer, ['remote_customer_id' => 2, 'no_services' => 102] + $customer], $key)->assertOk();
        $this->assertSame(['101', '102'], Customer::orderBy('id')->pluck('no_services')->all());
    }

    public function test_api_ticket_uses_the_location_known_in_central(): void
    {
        Queue::fake();
        $customer = $this->customer(1, ['latitude' => '-6.5', 'longitude' => '107.5']);
        $send = function (array $gps = []) {
            $this->postJson('/api/v1/tickets', $gps + ['no_services' => '101', 'customer_name' => 'P', 'problem_description' => 'LOS'], ['X-API-KEY' => 'kunci-BILL-A'])->assertCreated();
            return Ticket::latest('id')->first()->latitude;
        };
        $billing = ['latitude' => '-6.9', 'longitude' => '107.9'];

        $this->assertSame('-6.5', $send());
        $this->assertSame('-6.9', $send($billing));
        $customer->forceFill(['gps_verified_at' => now()])->save();
        $this->assertSame('-6.5', $send($billing));
    }

    public function test_inactive_groups_stay_inactive_and_keep_their_technicians(): void
    {
        $this->loginAs('admin');
        $this->post('/technician-groups', ['name' => 'Tim', 'code' => 'T1'])->assertSessionHas('success');
        $group = TechnicianGroup::sole();
        $this->assertFalse($group->is_active);

        $options = function (string $select) {
            preg_match('/<select[^>]*id="' . $select . '".*?<\/select>/s', $this->get('/users')->assertOk()->getContent(), $match);
            return $match[0];
        };
        $this->assertStringContainsString("value=\"{$group->id}\"", $options('edit_technician_group_id'));
        $this->assertStringNotContainsString("value=\"{$group->id}\"", $options('create_user_group'));
    }

    public function test_late_telegram_messages_describe_the_moment_of_the_event(): void
    {
        config(['services.telegram.bot_token' => 'token', 'queue.default' => 'database']);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->loginAs('admin');
        $ticket = $this->ticket('TKT-1');
        $this->travelTo(now('Asia/Jakarta')->setTime(8, 0));
        foreach (['Andi' => '-11', 'Beni' => '-22'] as $name => $chat) {
            $group = TechnicianGroup::create(['name' => "Tim $name", 'code' => $name, 'telegram_chat_id' => $chat, 'is_active' => true]);
            $this->post("/tickets/{$ticket->id}/assign", ['technician_id' => $this->user('technician', ['name' => $name, 'technician_group_id' => $group->id])->id])->assertSessionHas('success');
        }
        $this->travelTo(now('Asia/Jakarta')->setTime(11, 0));
        $this->artisan('queue:work', ['--stop-when-empty' => true]);

        $messages = Http::recorded(fn ($request) => str_contains($request->url(), 'bottoken'))->map(fn ($pair) => $pair[0])->values();
        $this->assertSame(['-11', '-22'], $messages->map(fn ($message) => $message['chat_id'])->all());
        foreach (['Andi', 'Beni'] as $i => $name) {
            $this->assertStringContainsString("Teknisi:</b> {$name}", $messages[$i]['text']);
            $this->assertStringContainsString("Tim:</b> Tim {$name}", $messages[$i]['text']);
            $this->assertStringContainsString(' 08:00:00 WIB', $messages[$i]['text']);
        }
        $this->assertSame('Beni', $ticket->fresh()->assignedTechnician->name);
    }

    public function test_reassigning_does_not_replace_the_handling_note_in_exports(): void
    {
        Queue::fake();
        $this->loginAs('admin');
        $ticket = $this->ticket('TKT-1');
        $assign = fn (string $name) => $this->post("/tickets/{$ticket->id}/assign", ['technician_id' => $this->user('technician', ['name' => $name])->id])->assertSessionHas('success');
        $action = fn () => Ticket::with('timelines')->sole()->action_remark;

        $assign('Andi');
        $this->assertSame('Ditugaskan ke teknisi: Andi', $action());
        $this->travel(1)->hours();
        $this->post("/tickets/{$ticket->id}/status", ['status' => 'process', 'remark' => 'Kabel dicek'])->assertSessionHas('success');
        $this->travel(1)->hours();
        $assign('Beni');
        $this->assertSame('Kabel dicek', $action());
    }

    public function test_zero_coordinates_are_rejected(): void
    {
        $customer = $this->customer(1);
        $this->loginAs('operator');

        $this->postJson("/customers/{$customer->id}/coordinates", ['latitude' => 0, 'longitude' => 0])->assertUnprocessable();
        $this->assertNull($customer->fresh()->gps_verified_at);
        $this->postJson("/customers/{$customer->id}/coordinates", ['latitude' => -6.2, 'longitude' => 107.2])->assertOk();
        $this->assertNotNull($customer->fresh()->gps_verified_at);
    }

    /** Runs an endpoint of docs/Central.php against a small billing database. */
    private function central(string $method, array $customers, array $sessions = [], string $body = '{}', ?string $argument = null): array
    {
        $file = tempnam(sys_get_temp_dir(), 'ci3');
        $pdo = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE customer (customer_id INTEGER, no_services TEXT, name TEXT, user_mikrotik TEXT, router INTEGER, mode_user TEXT, no_wa, address, latitude, longitude, user_profile, cust_amount, c_status, connection, no_port_odp, id_odp);
            CREATE TABLE m_odp (id_odp, code_odp); CREATE TABLE router (id INTEGER, alias, ip_address, username, password, port);
            INSERT INTO router VALUES (1, 'POS1', '10.0.0.1', 'a', 'b', 8728);");
        $insert = $pdo->prepare("INSERT INTO customer (customer_id, no_services, name, user_mikrotik, router, mode_user) VALUES (?, ?, ?, ?, 1, 'PPPOE')");
        array_map(fn (array $customer) => $insert->execute($customer), $customers);
        $insert = $pdo = null;

        try {
            $process = new Process(
                array_values(array_filter([PHP_BINARY, base_path('tests/Fixtures/run-central.php'), $file, $method, $body, $argument], fn ($part) => $part !== null)),
                null, ['CENTRAL_API_KEY' => false, 'ROUTER' => 'up', 'SESSIONS' => json_encode($sessions)]
            );
            return json_decode($process->mustRun()->getOutput(), true);
        } finally {
            unlink($file);
        }
    }

    public function test_offline_customer_never_gets_the_queue_of_another_customer(): void
    {
        $customers = [[1, '00124', 'Budi', '13_01_01_00124_budi'], [2, '001243', 'Sari', '13_01_01_001243_sari'], [3, '00300', 'Andi', 'pppoe-300'], [4, '00400', 'Dewi', 'andi']];
        $queue = fn (string $name, string $ip) => ['name' => $name, 'target' => "$ip/32", 'disabled' => 'false', 'bytes' => '1/1'];
        $ip = fn (string $number, array ...$queues) => $this->central('customer_network', $customers, ['/queue/simple/print' => $queues], '{}', $number)['body']['data']['ip_address'];

        // "00124" is part of "001243", and Andi's name is the username of Dewi.
        $this->assertNull($ip('00124', $queue('13_01_01_001243_sari', '10.9.9.9')));
        $this->assertNull($ip('00300', $queue('andi', '10.9.9.8')));
        $this->assertSame('10.0.0.7', $ip('00124', $queue('statis 00124', '10.0.0.6'), $queue('13-01-01-00124-BUDI', '10.0.0.7')));
        $this->assertSame('10.0.0.6', $ip('00124', $queue('statis 00124', '10.0.0.6')));
        $this->assertSame('10.0.0.5', $ip('001243', $queue('<pppoe-13_01_01_001243_sari>', '10.0.0.5')));
    }

    public function test_customer_sync_never_borrows_the_ip_of_a_namesake(): void
    {
        $customers = [
            [1, '00100', 'Andi', 'pppoe-100'], [2, '00200', 'Dewi', 'andi'], [3, '2024', 'Rina', 'rina'], [4, '00500', 'Tono', 'budi2024'],
            [5, '00600', 'Joko', 'joko-1'], [6, '00700', 'Joko', 'joko-2'], [7, '00800', 'Wati', 'wati-lama'], [8, '220627140790', 'Riki', ''],
        ];
        $sessions = ['/ppp/active/print' => [
            ['name' => 'andi', 'address' => '10.0.0.2'], ['name' => 'budi2024', 'address' => '10.0.0.4'], ['name' => 'joko', 'address' => '10.0.0.6'],
            ['name' => 'Wati', 'address' => '10.0.0.8'], ['name' => '220627140790_riki', 'address' => '10.0.0.9'],
        ]];

        $ips = array_column($this->central('customers', $customers, $sessions)['body']['data'], 'ip_address', 'customer_id');

        $this->assertSame([1 => null, 2 => '10.0.0.2', 3 => null, 4 => '10.0.0.4', 5 => null, 6 => null, 7 => '10.0.0.8', 8 => '10.0.0.9'], $ips);
    }

    public function test_billing_reports_a_ticket_that_central_did_not_receive(): void
    {
        $answer = $this->central('send_ticket', [], [], '{"no_services": "101"}');

        $this->assertSame(502, $answer['code']);
        $this->assertFalse($answer['body']['success']);
        $this->assertStringContainsString('belum terkirim', $answer['body']['message']);
    }

    public function test_one_bad_row_does_not_block_the_sync_of_a_billing(): void
    {
        $row = fn (int $id, array $extra = []) => $extra + ['customer_id' => $id, 'no_services' => "10$id", 'name' => "P$id", 'odp_name' => 'A1', 'no_port_odp' => $id];
        Http::fake([
            '*/central/customers' => Http::response(['data' => [
                $row(1, ['phone' => '0812345678901 / 0898765432101 (istri)', 'name' => str_repeat('n', 300), 'pppoe_user' => str_repeat('u', 200), 'package_name' => str_repeat('p', 120), 'monthly_fee' => '99999999999']),
                $row(2, ['no_port_odp' => 99999]), $row(3, ['no_services' => str_repeat('9', 60)]), $row(4),
            ]]),
            '*/central/odps' => Http::response(['data' => [['code' => 'A1', 'total_ports' => 99999], ['code' => str_repeat('Z', 120), 'total_ports' => 16]]]),
            '*' => Http::response([], 404),
        ]);
        $this->sync();

        $customers = Customer::orderBy('remote_customer_id')->get()->keyBy('remote_customer_id');
        $this->assertSame([1, 2, 4], $customers->keys()->all());
        $this->assertSame([255, 25, 100, null, null], [
            mb_strlen($customers[1]->name), mb_strlen($customers[1]->phone), mb_strlen($customers[1]->package_name), $customers[1]->pppoe_user, $customers[1]->monthly_fee,
        ]);
        $this->assertSame([null, 4], [$customers[2]->port_number, $customers[4]->port_number]);
        $this->assertSame(['ODP-A1' => 16], Odp::pluck('total_ports', 'code_odp')->all());
    }

    public function test_failed_customer_sync_is_reported_until_it_succeeds(): void
    {
        $down = $this->billing('BILL-B');
        $this->customer(1);
        Http::fake([
            'bill-a.example.test/central/customers' => Http::sequence()->push(['status' => false], 401)->push(['data' => []]),
            'bill-b.example.test/central/customers' => Http::response('mati', 503),
            '*' => Http::response([], 404),
        ]);

        $this->artisan('sync:billing-customers', ['--all' => true])->assertFailed();
        $this->loginAs('operator');
        $this->get('/customers')->assertOk()->assertSee('gagal untuk 2 server billing')->assertSee('Billing menolak API key (HTTP 401).')->assertSee('Billing menjawab HTTP 503.');

        // A billing without customers is not a failure.
        $this->sync();
        $this->get('/customers')->assertSee('gagal untuk 1 server billing')->assertDontSee('HTTP 401');
        $this->loginAs('technician');
        $this->get('/customers')->assertOk()->assertDontSee('server billing. Data');

        $this->expectException(\RuntimeException::class);
        (new SyncBillingCustomersJob($down->tenant_code))->handle();
    }

    public function test_updating_a_billing_keeps_its_key_and_database(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $this->billing->update(['db_database' => 'bill_a', 'db_host' => '10.0.0.5', 'db_port' => '3307', 'db_username' => 'u', 'db_password' => 'p', 'is_active' => false]);
        $before = $this->billing->fresh();

        $this->artisan('billing:add', ['tenant_code' => 'BILL-A', 'name' => 'Nama Baru', 'domain_url' => $before->domain_url])
            ->expectsConfirmation('Apakah Anda ingin mengupdate data tenant ini?', 'yes')
            ->expectsConfirmation('Billing ini memakai database [bill_a]. Ubah konfigurasinya?', 'no')
            ->expectsConfirmation('Billing ini nonaktif. Aktifkan lagi?', 'no')
            ->assertSuccessful();

        $fields = ['api_key', 'db_database', 'db_host', 'db_port', 'db_username', 'db_password', 'callback_url', 'is_active'];
        $after = $before->fresh();
        $this->assertSame('Nama Baru', $after->name);
        $this->assertSame($before->only($fields), $after->only($fields));

        $this->withoutMockingConsoleOutput();
        $this->artisan('billing:add', ['tenant_code' => 'BILL-Z', 'name' => 'Z', 'domain_url' => 'https://z.example.test', '--db-name' => 'bill_z', '--db-host' => '10.0.0.9', '--no-interaction' => true]);
        $this->assertSame(['bill_z', '10.0.0.9', '3306', true], array_values(BillingInstance::firstWhere('tenant_code', 'BILL-Z')->only(['db_database', 'db_host', 'db_port', 'is_active'])));
    }

    public function test_bulk_register_keeps_names_and_disabled_billings(): void
    {
        $this->artisan('billing:bulk-register')->assertSuccessful();
        $billing = BillingInstance::firstWhere('tenant_code', 'BILL2-GMI');
        $billing->update(['is_active' => false, 'name' => 'GMI Pusat', 'callback_url' => 'https://lain.example.test/cb']);

        $this->artisan('billing:bulk-register')->assertSuccessful();
        $this->assertSame([false, 'GMI Pusat', 'https://lain.example.test/cb'], array_values($billing->fresh()->only(['is_active', 'name', 'callback_url'])));
        $this->artisan('billing:bulk-register', ['--protocol' => 'http'])->assertSuccessful();
        $this->assertSame('http://bill2-gmi.gayuh.net.id/central/callback', $billing->fresh()->callback_url);
    }

    public static function phoneNumbers(): array
    {
        return [
            ['081234567890', '6281234567890'], ['81234567890', '6281234567890'], ['6281234567890', '6281234567890'], ['+62 812-3456-7890', '6281234567890'],
            ['(+62) 0812 3456 7890', '6281234567890'], ['006281234567890', '6281234567890'], ['0812345678901 / 0898765432101', '62812345678901'],
            ['+81 90 1234 5678', '819012345678'], ['-', null], ['', null], [null, null], ['123', null], ['081234567890 081298765432', null],
        ];
    }

    #[DataProvider('phoneNumbers')]
    public function test_whatsapp_numbers_are_international(?string $phone, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::whatsapp($phone));
    }

    public function test_every_page_links_to_the_right_whatsapp_number(): void
    {
        $this->loginAs('admin', ['phone' => '081200000001']);
        $this->customer(1, ['phone' => '81200000002', 'latitude' => '-6.2', 'longitude' => '107.2']);
        $this->customer(2, ['phone' => '081200000003']);
        $ticket = $this->ticket('TKT-1', ['customer_phone' => '081200000004']);

        $this->get('/users')->assertSee('https://wa.me/6281200000001"', false);
        $this->get('/customers')->assertSee('https://wa.me/6281200000002"', false)->assertSee('https://wa.me/6281200000003"', false);
        $map = $this->get('/maps')->assertSee('https://wa.me/6281200000003"', false);
        $this->assertSame('6281200000002', $map->viewData('markedCustomers')->sole()->whatsapp);
        $this->get("/tickets/{$ticket->id}")->assertSee('https://wa.me/6281200000004"', false);
        $ticket->update(['customer_phone' => '-']);
        $this->get("/tickets/{$ticket->id}")->assertOk()->assertDontSee('wa.me');
    }

    public function test_new_ticket_message_is_short_and_not_repeated(): void
    {
        config(['services.telegram.bot_token' => 'token', 'services.telegram.chat_id' => '-1']);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->loginAs('operator');
        $ticket = ['billing_instance_id' => $this->billing->id, 'no_services' => '101', 'customer_name' => 'A'];

        $this->post('/tickets', $ticket + ['problem_description' => 'Lampu LOS merah'])->assertSessionHas('success');
        $long = str_repeat('panjang & ', 600);
        $this->post('/tickets', $ticket + ['problem_description' => $long, 'customer_address' => $long])->assertSessionHas('success');
        $this->post('/tickets/' . Ticket::max('id') . '/status', ['status' => 'process', 'remark' => $long])->assertSessionHas('success');

        $texts = Http::recorded(fn ($request) => str_contains($request->url(), 'bottoken'))->map(fn ($pair) => html_entity_decode(strip_tags($pair[0]['text'])))->values();
        $this->assertCount(3, $texts);
        $this->assertSame(1, substr_count($texts[0], 'Lampu LOS merah'));
        $this->assertLessThan(4096, $texts->max(fn (string $text) => mb_strlen($text)));
        $this->assertSame(trim($long), Ticket::latest('id')->first()->problem_description);
    }

    public function test_backup_follows_the_compression_choice(): void
    {
        $choices = [];
        $this->mock(DatabaseBackupService::class)->shouldReceive('createBackup')->andReturnUsing(function (bool $compress) use (&$choices) {
            $choices[] = $compress;
            return ['success' => false, 'error' => 'uji'];
        });
        $this->loginAs('admin');
        $this->post('/backups', ['gzip' => '1']);
        $this->post('/backups');

        $this->assertSame([true, false], $choices);
    }

    public function test_customer_search_leaves_missing_values_empty(): void
    {
        $this->customer(1);
        $this->loginAs('operator');

        $this->getJson('/customers/live-search?q=101')->assertJsonPath('customers.0.customer_phone', null)->assertJsonPath('customers.0.odp_name', null);
    }

    public function test_api_refuses_a_picture_that_does_not_fit(): void
    {
        $ticket = ['no_services' => '101', 'customer_name' => 'P', 'problem_description' => 'LOS', 'picture' => str_repeat('a', 300)];

        $this->postJson('/api/v1/tickets', $ticket, ['X-API-KEY' => 'kunci-BILL-A'])->assertUnprocessable()->assertJsonValidationErrors('picture');
    }

    public function test_billing_sends_tickets_to_the_configured_central(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ci3');
        $port = random_int(20000, 60000);
        $router = "$file.php";
        file_put_contents($router, '<?php echo json_encode(["success" => true, "path" => $_SERVER["REQUEST_URI"], "key" => $_SERVER["HTTP_X_API_KEY"]]);');
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", $router]);
        $server->start();
        try {
            $server->waitUntil(fn (string $type, string $output) => str_contains($output, 'started'));
            $answer = json_decode((new Process(
                [PHP_BINARY, base_path('tests/Fixtures/run-central.php'), $file, 'send_ticket', '{"no_services": "101"}'],
                null, ['CENTRAL_API_KEY' => false, 'CENTRAL_URL' => false, 'CONFIG_URL' => "http://127.0.0.1:$port/api/v1/"]
            ))->mustRun()->getOutput(), true);
        } finally {
            $server->stop(0);
            unlink($file);
            unlink($router);
        }

        $this->assertSame(['code' => 200, 'body' => ['success' => true, 'path' => '/api/v1/tickets', 'key' => 'rahasia']], $answer);
    }

    public function test_customer_ids_must_be_numbers(): void
    {
        $key = ['X-API-KEY' => 'kunci-BILL-A'];
        $row = fn (mixed $id) => ['remote_customer_id' => $id, 'no_services' => "1$id", 'name' => 'A'];

        $this->postJson('/api/v1/sync-customer', [$row('CUST-1'), $row('CUST-2')], $key)->assertUnprocessable();
        $this->postJson('/api/v1/sync-customer', $row('CUST-1'), $key)->assertUnprocessable();
        $this->assertSame(0, Customer::count());
        $this->postJson('/api/v1/sync-customer', [$row('7'), $row(8)], $key)->assertOk();

        Http::fake(['*/central/customers' => Http::response(['data' => [$row('X-1'), $row('X-2'), $row('9')]]), '*' => Http::response([], 404)]);
        $this->sync();
        $this->assertSame([9], Customer::pluck('remote_customer_id')->all());
    }

    public function test_seeding_odps_again_keeps_the_changes_made_in_central(): void
    {
        $seed = fn () => $this->artisan('db:seed', ['--class' => ProductionOdpSeeder::class, '--force' => true])->assertSuccessful();
        $seed();
        $total = Odp::count();
        $this->assertGreaterThan(300, $total);
        // The survey point of ODP-I7 lies in Spain.
        $this->assertNull(Odp::firstWhere('code_odp', 'ODP-I7')->latitude);
        $this->assertSame($total - 1, Odp::hasGpsCoordinates()->count());

        $odp = Odp::firstWhere('code_odp', 'ODP-A1');
        $odp->update($edited = ['name' => 'Depan Masjid', 'latitude' => '-6.5', 'notes' => 'dicek', 'status' => 'damaged']);
        Odp::firstWhere('code_odp', 'ODP-A2')->delete();
        Odp::firstWhere('code_odp', 'ODP-A3')->forceDelete();
        $seed();

        $this->assertSame($edited, $odp->fresh()->only(array_keys($edited)));
        $this->assertNull(Odp::firstWhere('code_odp', 'ODP-A2'));
        $this->assertNotNull(Odp::firstWhere('code_odp', 'ODP-A3'));
    }

    public function test_exports_refuse_an_invalid_period(): void
    {
        $this->ticket('TKT-1');
        $this->loginAs('admin');
        $period = ['period' => 'range', 'date_from' => '2026-12-31', 'date_to' => '2026-01-01', 'status' => 'pending'];

        foreach (['csv', 'excel', 'pdf'] as $format) {
            $this->get(route("tickets.export.$format", $period))->assertRedirect(route('tickets.index', $period))
                ->assertSessionHas('error', 'Ekspor dibatalkan. Dari Tanggal tidak boleh lebih besar daripada Sampai Tanggal.');
        }
        $this->get(route('tickets.export.csv', ['status' => 'pending']))->assertOk();
    }

    public function test_all_billings_are_synced_every_night(): void
    {
        Queue::fake();
        $this->billing('BILL-B');
        $this->travelTo(now()->setTime(3, 0));

        $this->artisan('schedule:run')->assertSuccessful();

        Queue::assertPushed(SyncBillingCustomersJob::class, 1);
        Queue::pushed(SyncBillingCustomersJob::class)->first()->handle();
        $this->assertSame(['BILL-A', 'BILL-B'], Queue::pushed(SyncBillingCustomersJob::class)->pluck('tenantCode')->filter()->sort()->values()->all());
    }

    public function test_input_longer_than_the_columns_is_refused(): void
    {
        Queue::fake();
        $this->loginAs('admin');
        $odp = ['code_odp' => 'A1', 'latitude' => '-6.1', 'longitude' => '107.1', 'total_ports' => 16, 'status' => 'active'];
        $long = '6.' . str_repeat('1', 60);

        $this->postJson('/maps/odp', ['code_odp' => str_repeat('K', 97)] + $odp)->assertJsonValidationErrors('code_odp');
        $this->postJson('/maps/odp', ['latitude' => "-$long"] + $odp)->assertJsonValidationErrors('latitude');
        $this->postJson('/maps/odp', ['code_odp' => str_repeat('K', 96), 'latitude' => -6.123456789012345] + $odp)->assertOk();
        $this->postJson("/customers/{$this->customer(1)->id}/coordinates", ['latitude' => "-$long", 'longitude' => 107])->assertJsonValidationErrors('latitude');

        $ticket = ['billing_instance_id' => $this->billing->id, 'no_services' => '101', 'customer_name' => 'A', 'problem_description' => 'LOS'];
        $this->postJson('/tickets', ['problem_description' => str_repeat('a', 16001)] + $ticket)->assertJsonValidationErrors('problem_description');
        $this->postJson('/tickets', ['problem_description' => str_repeat("\u{1F600}", 16000)] + $ticket)->assertSessionHas('success');
        $this->postJson('/tickets/' . Ticket::sole()->id . '/status', ['status' => 'process', 'remark' => str_repeat('a', 15001)])->assertJsonValidationErrors('remark');
        $this->postJson('/users', ['name' => 'A', 'email' => str_repeat('a', 250) . '@example.test', 'role' => 'admin', 'password' => 'rahasia-sekali'])->assertJsonValidationErrors('email');
    }

    public function test_central_waits_longer_than_billing_waits_for_a_router(): void
    {
        $customers = [[1, '101', 'Budi', 'budi']];
        $waits = [
            'customers' => $this->central('customers', $customers)['longest_wait'],
            'customer_network' => $this->central('customer_network', $customers, [], '{}', '101')['longest_wait'],
        ];
        $this->assertSame(['customers' => 3, 'customer_network' => 3], $waits);

        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[basename(dirname($request->url())) === 'central' ? basename($request->url()) : 'customer_network'] = $options['timeout'];
            return Http::response(['status' => true, 'data' => []]);
        });
        $this->sync();
        $customer = $this->customer(1, ['ip_address' => '127.0.0.1']);
        $this->loginAs('technician');
        $this->postJson("/customers/{$customer->id}/ping")->assertOk();

        // A billing can have several routers that are down at the same time.
        $this->assertGreaterThanOrEqual(10 * $waits['customers'], $timeouts['customers']);
        $this->assertGreaterThanOrEqual(2 * $waits['customer_network'], $timeouts['customer_network']);
    }

    /** Http::fake() skips Guzzle, which is where an unsupported option is refused, so this uses a real server. */
    public function test_telegram_messages_really_leave_the_application(): void
    {
        $port = random_int(20000, 60000);
        $router = tempnam(sys_get_temp_dir(), 'tg') . '.php';
        file_put_contents($router, '<?php file_put_contents(__FILE__ . ".log", $_SERVER["REQUEST_URI"] . " " . file_get_contents("php://input") . "\n", FILE_APPEND); echo json_encode(["ok" => true]);');
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", $router]);
        $server->start();
        $this->app->forgetInstance(HttpFactory::class);
        Http::clearResolvedInstances();

        try {
            $server->waitUntil(fn (string $type, string $output) => str_contains($output, 'started'));
            foreach ([true, false] as $forceIpv4) {
                config(['services.telegram' => ['bot_token' => 'token', 'chat_id' => '-1', 'base_url' => "http://127.0.0.1:$port", 'force_ipv4' => $forceIpv4, 'verify_ssl' => true]]);
                $ticket = $this->ticket('TKT-' . (int) $forceIpv4);
                (new SendTicketTelegramNotificationJob($ticket, 'technician_assigned', 'Ditugaskan', null, ['chat_id' => '-1', 'topic_id' => null, 'source' => 'uji']))->handle(new TelegramService);
                $this->assertTrue((new TelegramService)->sendTestMessage('-1')['success']);
            }
            $received = file("$router.log");
        } finally {
            $server->stop(0);
            @unlink($router);
            @unlink("$router.log");
        }

        $this->assertCount(4, $received);
        $this->assertStringStartsWith('/bottoken/sendMessage {', $received[0]);
        $this->assertStringContainsString('PENUGASAN TEKNISI', $received[0]);
    }
}
