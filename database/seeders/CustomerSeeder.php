<?php

namespace Database\Seeders;

use App\Models\BillingInstance;
use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenant1 = BillingInstance::firstOrCreate(
            ['tenant_code' => 'BILL-001'],
            [
                'name' => 'PT Gayuh Media Informatika',
                'domain_url' => 'https://billingtest.gayuh.net.id.test',
                'api_key' => BillingInstance::generateApiKey(),
                'callback_url' => 'https://billingtest.gayuh.net.id.test/help/api_callback',
                'is_active' => true,
            ]
        );



        $customersData = [
            // Tenant 1 Customers
            [
                'billing_node_id' => $tenant1->id,
                'remote_customer_id' => 101,
                'no_services' => '220509133210',
                'name' => 'Soleha-(W6)',
                'phone' => '089512345678',
                'address' => 'Jl. Darussalam Selatan No. 12, Tangerang',
                'odp_name' => 'ODP-TNG-W6-01',
                'latitude' => '-6.178300',
                'longitude' => '106.631800',
                'package_name' => 'Home 20 Mbps',
                'monthly_fee' => 220000.00,
                'status' => 'active',
            ],
            [
                'billing_node_id' => $tenant1->id,
                'remote_customer_id' => 102,
                'no_services' => '300003',
                'name' => 'Juwati-(S15)',
                'phone' => '6285591326727',
                'address' => 'Pintu Air Teko II No. 45',
                'odp_name' => 'ODP-TEKO-S15-02',
                'latitude' => '-6.175000',
                'longitude' => '106.640000',
                'package_name' => 'Home 30 Mbps',
                'monthly_fee' => 300000.00,
                'status' => 'active',
            ],
            [
                'billing_node_id' => $tenant1->id,
                'remote_customer_id' => 103,
                'no_services' => '220509133215',
                'name' => 'Putri zahra-(V6)',
                'phone' => '62895365184751',
                'address' => 'Darussalam Selatan II 001/004',
                'odp_name' => 'ODP-TNG-V6-03',
                'latitude' => '-6.180000',
                'longitude' => '106.635000',
                'package_name' => 'Home 20 Mbps',
                'monthly_fee' => 220000.00,
                'status' => 'isolated',
            ],
            [
                'billing_node_id' => $tenant1->id,
                'remote_customer_id' => 104,
                'no_services' => '220509133216',
                'name' => 'Mailah-(V6)',
                'phone' => '089512345679',
                'address' => 'Darussalam Selatan Blok B No. 3',
                'odp_name' => 'ODP-TNG-V6-03',
                'latitude' => '-6.181000',
                'longitude' => '106.636000',
                'package_name' => 'Home 10 Mbps',
                'monthly_fee' => 150000.00,
                'status' => 'active',
            ],
            [
                'billing_node_id' => $tenant1->id,
                'remote_customer_id' => 105,
                'no_services' => '220509133217',
                'name' => 'Soniah ahmad-(U11)',
                'phone' => '089587654321',
                'address' => 'Jl. Kebon Jeruk No. 8, Tangerang',
                'odp_name' => 'ODP-TNG-U11-04',
                'latitude' => '-6.185000',
                'longitude' => '106.639000',
                'package_name' => 'Home 50 Mbps',
                'monthly_fee' => 450000.00,
                'status' => 'inactive',
            ],


        ];

        Customer::upsert(
            $customersData,
            ['billing_node_id', 'remote_customer_id'],
            ['no_services', 'name', 'phone', 'address', 'odp_name', 'latitude', 'longitude', 'package_name', 'monthly_fee', 'status', 'updated_at']
        );
    }
}
