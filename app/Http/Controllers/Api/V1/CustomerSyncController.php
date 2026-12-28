<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SyncCustomerRequest;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CustomerSyncController extends Controller
{
    /**
     * Idempotent Ingestion & Sync API endpoint for CI3 Billing Instances
     * Supports single customer payload and batch array payloads.
     */
    public function sync(SyncCustomerRequest $request): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant identification failed.',
            ], 401);
        }

        $payload = $request->validated();
        $now = Carbon::now();

        // Detect if payload is batch array or single customer object
        $isBatch = is_array($payload) && array_is_list($payload);
        $records = $isBatch ? $payload : [$payload];

        DB::transaction(function () use ($tenant, $records, $now) {
            foreach (array_chunk($records, 300) as $chunk) {
                $this->store($tenant, $chunk, $now);
            }
        }, attempts: 10);

        $count = count($records);

        return response()->json([
            'success' => true,
            'message' => "Berhasil menyinkronkan {$count} data pelanggan dari billing node [{$tenant->tenant_code}] {$tenant->name}.",
            'processed_count' => $count,
            'billing_node' => [
                'id' => $tenant->id,
                'tenant_code' => $tenant->tenant_code,
                'name' => $tenant->name,
            ]
        ], 200);
    }

    private function store(BillingInstance $tenant, array $records, Carbon $now): void
    {
        $existing = Customer::where('billing_node_id', $tenant->id)
            ->whereIn('remote_customer_id', array_map(fn (array $item) => (int) $item['remote_customer_id'], $records))
            ->lockForUpdate()->get()->toBase()->keyBy('remote_customer_id');
        $rows = [];

        foreach ($records as $item) {
            $customer = $existing->get((int) $item['remote_customer_id']);
            // Fields missing from the request keep their value; fields sent as null are cleared.
            $value = fn (string $field) => array_key_exists($field, $item) ? $item[$field] : $customer?->{$field};
            $odpName = filled($value('odp_name')) ? Odp::normalizeCode((string) $value('odp_name')) : null;
            $port = array_key_exists('port_number', $item) || array_key_exists('no_port_odp', $item)
                ? (($item['port_number'] ?? null) ?: ($item['no_port_odp'] ?? null))
                : ($odpName === $customer?->odp_name ? $customer?->port_number : null);

            $rows[] = [
                'billing_node_id' => $tenant->id,
                'remote_customer_id' => (int) $item['remote_customer_id'],
                'no_services' => (string) $item['no_services'],
                'name' => (string) $item['name'],
                'phone' => $value('phone'),
                'address' => $value('address'),
                'odp_name' => $odpName,
                'port_number' => $port ? (int) $port : null,
                'ip_address' => ($item['ip_address'] ?? null) ?: $customer?->ip_address,
                'pppoe_user' => $value('pppoe_user'),
                'latitude' => $value('latitude'),
                'longitude' => $value('longitude'),
                'package_name' => $value('package_name'),
                'monthly_fee' => $value('monthly_fee'),
                'status' => ($item['status'] ?? null) ?: ($customer?->status ?? 'active'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Customer::syncFromBilling($rows);

        $codes = $existing->pluck('odp_name')->merge(array_column($rows, 'odp_name'))->filter()->unique();
        Odp::whereIn('code_odp', $codes)->get()->each->refreshPortUsage();
    }
}
