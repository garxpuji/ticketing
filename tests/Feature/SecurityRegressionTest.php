<?php

namespace Tests\Feature;

use App\Models\BillingInstance;
use App\Models\Odp;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function billing(string $code, string $key): BillingInstance
    {
        return BillingInstance::create([
            'tenant_code' => $code,
            'name' => $code,
            'domain_url' => 'https://' . strtolower($code) . '.example.test',
            'api_key' => $key,
            'is_active' => true,
        ]);
    }

    private function loginAs(string $role = 'operator'): User
    {
        $user = User::factory()->create([
            'email' => 'sesi@example.com',
            'password' => 'password123',
            'role' => $role,
            'is_active' => true,
        ]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])->assertRedirect(route('dashboard'));
        $this->get('/activities')->assertOk();

        return $user;
    }

    public function test_bulk_register_creates_unguessable_unique_keys(): void
    {
        $this->artisan('billing:bulk-register')->assertSuccessful();

        $instances = BillingInstance::all();
        $this->assertCount(40, $instances->pluck('api_key')->unique());
        $this->assertFalse($instances->contains->hasPredictableApiKey());

        $this->artisan('billing:bulk-register')->assertSuccessful();
        $this->assertEquals($instances->pluck('api_key', 'id'), BillingInstance::pluck('api_key', 'id'));
    }

    public function test_weak_keys_are_rotated_and_strong_keys_are_kept(): void
    {
        $weak = $this->billing('BILL2-X', 'key-bill2-x-secret-' . substr(md5('bill2-x.example.test'), 0, 10));
        $strong = $this->billing('BILL2-Y', 'kunci-kuat');
        $old = $weak->api_key;

        $this->artisan('billing:rotate-key', ['--weak' => true, '--force' => true])->assertSuccessful();

        $this->assertSame('kunci-kuat', $strong->fresh()->api_key);
        $this->getJson('/api/v1/tickets', ['X-API-KEY' => $old])->assertUnauthorized();
        $this->getJson('/api/v1/tickets', ['X-API-KEY' => $weak->fresh()->api_key])->assertOk();
    }

    public function test_revoked_key_and_deactivated_tenant_are_rejected_immediately(): void
    {
        $billing = $this->billing('AAA', 'k1');
        $this->getJson('/api/v1/tickets', ['X-API-KEY' => 'k1'])->assertOk();

        $billing->update(['api_key' => 'k2']);
        $this->getJson('/api/v1/tickets', ['X-API-KEY' => 'k1'])->assertUnauthorized();
        $this->getJson('/api/v1/tickets', ['X-API-KEY' => 'k2'])->assertOk();

        $billing->update(['is_active' => false]);
        $this->getJson('/api/v1/tickets', ['X-API-KEY' => 'k2'])->assertUnauthorized();
    }

    public function test_deactivated_user_loses_existing_session(): void
    {
        $user = $this->loginAs();
        User::whereKey($user->id)->update(['is_active' => false]);
        Auth::forgetGuards();

        $this->get('/activities')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_reset_ends_other_sessions(): void
    {
        $user = $this->loginAs();
        User::whereKey($user->id)->update(['password' => Hash::make('password-baru')]);
        Auth::forgetGuards();

        $this->get('/activities')->assertRedirect(route('login'));
    }

    public function test_admin_changing_own_password_stays_logged_in(): void
    {
        $admin = $this->loginAs('admin');
        $this->put(route('users.update', $admin->id), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'admin', 'is_active' => '1', 'password' => 'password-baru',
        ])->assertSessionHas('success');
        Auth::forgetGuards();

        $this->get('/activities')->assertOk();
    }

    public function test_odp_photo_extension_ignores_client_filename(): void
    {
        Queue::fake();
        Storage::fake('public');
        $odp = Odp::create(['code_odp' => 'ODP-Z', 'name' => 'Z', 'latitude' => '-6', 'longitude' => '106', 'total_ports' => 16, 'used_ports' => 0, 'status' => 'active']);
        $path = tempnam(sys_get_temp_dir(), 'odp');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==') . '<script>alert(1)</script>');

        $this->actingAs(User::factory()->create(['role' => 'operator', 'is_active' => true]))
            ->post(route('odp.update', $odp->id), [
                'code_odp' => 'ODP-Z', 'latitude' => -6, 'longitude' => 106, 'total_ports' => 16, 'status' => 'active',
                'photo' => new UploadedFile($path, 'x.html', 'image/png', null, true),
            ])->assertSessionHasNoErrors();
        @unlink($path);

        $this->assertStringEndsWith('.png', $odp->fresh()->photo_path);
        Storage::disk('public')->assertExists($odp->fresh()->photo_path);
    }

    public function test_odp_inline_handlers_never_embed_data_as_script(): void
    {
        $view = file_get_contents(resource_path('views/maps/odp.blade.php'));

        $this->assertDoesNotMatchRegularExpression('/onclick="[^"]*\'\$\{/', $view);
    }

    public function test_billing_requests_verify_tls_unless_disabled(): void
    {
        $billing = $this->billing('AAA', 'k1');

        config(['services.billing.verify_ssl' => true]);
        $this->assertArrayNotHasKey('verify', $billing->httpClient(5)->getOptions());
        config(['services.billing.verify_ssl' => false]);
        $this->assertFalse($billing->httpClient(5)->getOptions()['verify']);

        Http::fake();
        $billing->httpClient(5)->get('https://aaa.example.test/central/odps');
        Http::assertSent(fn ($request) => $request->hasHeader('X-API-KEY', 'k1'));
    }

    public function test_excel_export_never_contains_formulas(): void
    {
        $payload = '=HYPERLINK("http://evil.test","klik")';
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $technician = User::factory()->create(['role' => 'technician', 'is_active' => true, 'name' => $payload]);
        $billing = $this->billing('AAA', 'k1');
        $billing->update(['name' => $payload]);
        Ticket::create([
            'ticket_number' => $payload,
            'billing_instance_id' => $billing->id,
            'assigned_technician_id' => $technician->id,
            'no_services' => $payload,
            'customer_name' => $payload,
            'customer_phone' => $payload,
            'customer_address' => $payload,
            'problem_description' => $payload,
            'status' => 'process',
        ])->timelines()->create(['status' => 'process', 'remark' => $payload]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $this->actingAs($admin)->get('/tickets/export/excel')->assertOk()->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        foreach ($sheet->getCoordinates() as $coordinate) {
            $this->assertNotSame(DataType::TYPE_FORMULA, $sheet->getCell($coordinate)->getDataType(), $coordinate);
        }
        foreach (['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K'] as $column) {
            $this->assertSame($payload, $sheet->getCell($column . '5')->getValue(), $column);
        }
    }

    public function test_production_seeder_does_not_create_default_credentials(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(DatabaseSeeder::class)->run();
        $this->app['env'] = 'testing';

        $this->assertSame(1, User::count());
        $this->assertFalse(Hash::check('password', User::first()->password));
        $this->assertSame(0, BillingInstance::count());
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function centralRequests(): array
    {
        $cases = [];
        foreach (['customers', 'odps', 'customer_network', 'send_ticket', 'callback', 'odp_sync', 'customer_port'] as $method) {
            $cases["{$method} tanpa key"] = [$method, 'rahasia', '', true];
            $cases["{$method} key salah"] = [$method, 'rahasia', 'salah', true];
            $cases["{$method} key belum diisi"] = [$method, '', '', true];
            $cases["{$method} key benar"] = [$method, 'rahasia', 'rahasia', false];
        }

        return $cases;
    }

    #[DataProvider('centralRequests')]
    public function test_billing_central_controller_requires_api_key(string $method, string $configured, string $given, bool $rejected): void
    {
        $script = <<<'PHP'
        error_reporting(E_ALL & ~E_DEPRECATED);
        define('BASEPATH', '/');
        [, $file, $method, $configured, $given] = $argv;
        class Any { function __call($n, $a) { return in_array($n, ['result_array', 'row_array']) ? [] : ($n === 'table_exists' ? false : $this); } }
        class Input { public $raw_input_stream = ''; function get() { return ''; } function post() { return []; } }
        class Output { public $code = 200; function set_status_header($c) { $this->code = $c; return $this; } function set_content_type() { return $this; } function set_output() { return $this; } }
        class Mikweb { public $timeout; function connect() { return false; } }
        class Config { function load() { return true; } }
        class CI_Controller { public $load, $db, $input, $output, $config; function __construct() { $this->load = new Any; $this->db = new Any; $this->input = new Input; $this->output = new Output; $this->config = new Config; } }
        function config_item($k) { return $GLOBALS['configured']; }
        $_SERVER['HTTP_X_API_KEY'] = $given;
        require $file;
        $c = new Central;
        $c->$method();
        echo $c->output->code;
        PHP;

        $process = new Process([PHP_BINARY, '-r', $script, '--', base_path('docs/Central.php'), $method, $configured, $given], null, ['CENTRAL_API_KEY' => false]);
        $process->mustRun();

        $code = trim($process->getOutput());
        $rejected ? $this->assertSame('401', $code) : $this->assertNotSame('401', $code);
    }
}
