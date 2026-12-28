<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\BillingInstance;
use Illuminate\Support\Facades\DB;

class AddBillingInstanceCommand extends Command
{
    protected $signature = 'billing:add 
                            {tenant_code? : Kode tenant unik (contoh: BILL-002)}
                            {name? : Nama perusahaan / instansi billing}
                            {domain_url? : URL domain billing CI3 (contoh: https://bill2.gayuh.net.id.test)}
                            {--api-key= : API key custom (opsional, otomatis dibuat jika kosong)}
                            {--db-host= : Host database MySQL CI3 (opsional)}
                            {--db-port= : Port database MySQL CI3 (bawaan 3306)}
                            {--db-name= : Nama database MySQL CI3 (opsional)}
                            {--db-user= : Username database MySQL CI3}
                            {--db-pass= : Password database MySQL CI3}';

    protected $description = 'Tambahkan koneksi Billing Instance CodeIgniter 3 baru ke Central Ticket System';

    public function handle()
    {
        $this->info("══════════════════════════════════════════════════════");
        $this->info("       TAMBAH BILLING INSTANCE CODEIGNITER 3         ");
        $this->info("══════════════════════════════════════════════════════");

        // 1. Tenant Code
        $tenantCode = $this->argument('tenant_code') ?: $this->ask('Masukkan Tenant Code (contoh: BILL-002)');
        $tenantCode = strtoupper(trim($tenantCode));

        $existing = BillingInstance::where('tenant_code', $tenantCode)->first();

        if ($existing) {
            $this->error("Tenant code [{$tenantCode}] sudah ada di database!");
            if (!$this->confirm('Apakah Anda ingin mengupdate data tenant ini?', false)) {
                return 1;
            }
        }

        // 2. Name
        $name = $this->argument('name') ?: $this->ask('Masukkan Nama Instance Billing (contoh: PT Gayuh Media Cabang 2)', $existing?->name);

        // 3. Domain URL
        $domainUrl = $this->argument('domain_url') ?: $this->ask('Masukkan Domain URL Billing CI3 (contoh: https://bill2.gayuh.net.id.test)', $existing?->domain_url);
        $domainUrl = rtrim(trim($domainUrl), '/');

        // 4. API Key
        $apiKey = $this->option('api-key') ?: $existing?->api_key ?: BillingInstance::generateApiKey();

        // 5. Direct Database (Opsional)
        $withDb = $this->option('db-name') || $this->confirm($existing?->db_database
            ? "Billing ini memakai database [{$existing->db_database}]. Ubah konfigurasinya?"
            : 'Apakah ingin konfigurasi Direct Database MySQL lokal/remote untuk billing ini?', false);
        $dbHost = $existing?->db_host;
        $dbPort = $existing?->db_port ?: 3306;
        $dbName = $existing?->db_database;
        $dbUser = $existing?->db_username;
        $dbPass = $existing?->db_password;

        if ($withDb) {
            $dbHost = $this->option('db-host') ?: $this->ask('DB Host', $dbHost ?: '127.0.0.1');
            $dbPort = $this->option('db-port') ?: $this->ask('DB Port', (string) $dbPort);
            $dbName = $this->option('db-name') ?: $this->ask('DB Database Name', $dbName);
            $dbUser = $this->option('db-user') ?: $this->ask('DB Username', $dbUser ?: 'root');
            $dbPass = $this->option('db-pass') ?: ((string) $this->secret('DB Password (biarkan kosong jika tidak ada atau tidak diubah)') ?: $dbPass);
        }

        $isActive = !$existing || $existing->is_active || $this->confirm('Billing ini nonaktif. Aktifkan lagi?', false);

        $instance = BillingInstance::updateOrCreate(
            ['tenant_code' => $tenantCode],
            [
                'name'         => $name,
                'domain_url'   => $domainUrl,
                'api_key'      => $apiKey,
                'callback_url' => $existing?->domain_url === $domainUrl ? $existing->callback_url : "{$domainUrl}/central/callback",
                'is_active'    => $isActive,
                'db_host'      => $dbHost,
                'db_port'      => $dbPort,
                'db_database'  => $dbName,
                'db_username'  => $dbUser,
                'db_password'  => $dbPass,
            ]
        );

        $this->newLine();
        $this->info("✓ Billing Instance [{$instance->tenant_code}] berhasil disimpan!");
        $this->table(
            ['Field', 'Value'],
            [
                ['Tenant Code', $instance->tenant_code],
                ['Nama', $instance->name],
                ['Domain URL', $instance->domain_url],
                ['API Key', $instance->api_key],
                ['Callback URL', $instance->callback_url],
                ['Status', $instance->is_active ? 'Aktif' : 'Nonaktif'],
                ['DB Database', $instance->db_database ?: '(REST API only)'],
            ]
        );

        // Test API Connection
        $this->info("Mencoba tes koneksi REST API ke [{$domainUrl}/central/customers]...");
        try {
            $res = $instance->httpClient(5)->get("{$domainUrl}/central/customers");

            if ($res->successful()) {
                $count = count($res->json()['data'] ?? $res->json() ?? []);
                $this->info("✓ Tes koneksi REST API BERHASIL! Terhubung dan menemukan {$count} pelanggan.");
            } else {
                $this->warn("⚠ REST API merespon dengan HTTP {$res->status()}. Pastikan Central.php di CI3 sudah terpasang dan API Key cocok.");
            }
        } catch (\Throwable $e) {
            $this->warn("⚠ Tidak dapat menghubungi REST API: " . $e->getMessage());
            $this->line("  Pastikan web server billing CI3 sudah berjalan.");
        }

        $this->newLine();
        $this->info("Untuk melakukan sinkronisasi data dari node ini kapan saja:");
        $this->comment("  php artisan sync:billing-customers {$instance->tenant_code}");

        return 0;
    }
}
