<?php

namespace Tests\Feature;

use App\Console\Commands\SyncBillingCustomersCommand;
use App\Jobs\PushCustomerPortJob;
use App\Jobs\SendTicketTelegramNotificationJob;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\TechnicianGroup;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use App\Services\OdpSyncService;
use App\Services\TelegramService;
use App\Support\GpsCoordinates;
use App\Support\PingResult;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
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
            // SQLite keeps insertion order anyway, so check the tie-breaker in the query itself.
            DB::enableQueryLog();
            $ids = collect(range(1, 5))->flatMap(fn (int $page) => $this->get($url . $page)->viewData($list)->pluck('id'));
            $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'order by "updated_at" desc'));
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
}
