<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            $this->seedProductionAdmin();
            return;
        }

        // Create Users
        User::create([
            'name' => 'Admin Ticket Central',
            'email' => 'admin@central.local',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'phone' => '081234567890',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Operator Helpdesk',
            'email' => 'operator@central.local',
            'password' => bcrypt('password'),
            'role' => 'operator',
            'phone' => '081234567891',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Teknisi Gayuh A',
            'email' => 'teknisi1@central.local',
            'password' => bcrypt('password'),
            'role' => 'technician',
            'phone' => '081234567892',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Teknisi Gayuh B',
            'email' => 'teknisi2@central.local',
            'password' => bcrypt('password'),
            'role' => 'technician',
            'phone' => '081234567893',
            'is_active' => true,
        ]);

        // Create Sample Tenants/Billing Instances
        \App\Models\BillingInstance::firstOrCreate(
            ['tenant_code' => 'BILL-001'],
            [
                'name' => 'PT Gayuh Media Informatika',
                'domain_url' => 'https://billingtest.gayuh.net.id.test',
                'api_key' => \App\Models\BillingInstance::generateApiKey(),
                'callback_url' => 'https://billingtest.gayuh.net.id.test/central/callback',
                'is_active' => true,
                'db_host' => '127.0.0.1',
                'db_port' => '3306',
                'db_database' => 'bill3-gyh',
                'db_username' => 'root',
                'db_password' => '',
            ]
        );


    }

    // Outside local development only one admin is created, with a password shown once.
    private function seedProductionAdmin(): void
    {
        if (User::where('role', 'admin')->exists()) {
            $this->command?->info('Akun admin sudah ada. Tidak ada akun baru yang dibuat.');
            return;
        }

        $password = Str::password(20, symbols: false);

        User::create([
            'name' => 'Admin Ticket Central',
            'email' => 'admin@central.local',
            'password' => $password,
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->command?->warn("Admin: admin@central.local | Password: {$password}");
        $this->command?->warn('Simpan sekarang. Password ini tidak ditampilkan lagi.');
    }
}
