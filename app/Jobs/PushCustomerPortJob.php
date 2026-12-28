<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PushCustomerPortJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue;

    public int $tries = 5;
    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public int $customerId) {}

    public function handle(): void
    {
        $customer = Customer::with('billingNode')->find($this->customerId);
        $billing = $customer?->billingNode;

        if (!$customer?->port_changed_at || !$billing || empty($customer->remote_customer_id)) {
            return;
        }

        $odp = $customer->odp_name ? Odp::where('code_odp', $customer->odp_name)->first() : null;
        $connection = $billing->getDatabaseConnection() ?: ($billing->tenant_code === 'BILL-001' ? DB::connection('billing_ci3') : null);

        $delivered = false;

        if ($connection) {
            try {
                $this->pushToDatabase($connection, $customer, $odp);
                $delivered = true;
            } catch (\Throwable $e) {
                if (empty($billing->domain_url)) {
                    throw $e;
                }
                Log::warning("[{$billing->tenant_code}] database billing gagal, port dikirim lewat API: " . $e->getMessage());
            }
        }

        if (!$delivered && !$this->pushToApi($billing, $customer, $odp)) {
            return;
        }

        // Keep the marker if someone changed the port again while this push was running.
        Customer::whereKey($customer->id)
            ->where('port_changed_at', $customer->port_changed_at)
            ->where('odp_name', $customer->odp_name)
            ->where('port_number', $customer->port_number)
            ->toBase()
            ->update(['port_changed_at' => null]);
    }

    private function pushToApi(BillingInstance $billing, Customer $customer, ?Odp $odp): bool
    {
        if (empty($billing->domain_url)) {
            return false;
        }

        $response = $billing->httpClient(10)->post(rtrim($billing->domain_url, '/') . '/central/customer_port', [
            'customer_id' => $customer->remote_customer_id,
            'no_services' => $customer->no_services,
            'code_odp'    => $customer->odp_name,
            'port_number' => $customer->port_number,
            'latitude'    => $odp?->latitude,
            'longitude'   => $odp?->longitude,
            'total_ports' => $odp?->total_ports,
            'notes'       => $odp?->notes ?? $odp?->name,
        ]);

        // Billing still runs an older Central.php: retrying is pointless, the next sync pushes again.
        if ($response->notFound()) {
            Log::warning("[{$billing->tenant_code}] belum mendukung /central/customer_port. Port pelanggan {$customer->no_services} belum terkirim.");
            return false;
        }

        $response->throw();

        if ($response->json('status') !== true) {
            throw new \RuntimeException("Billing [{$billing->tenant_code}] menolak perubahan port {$customer->no_services}.");
        }

        return true;
    }

    private function pushToDatabase(Connection $connection, Customer $customer, ?Odp $odp): void
    {
        $remoteOdpId = null;

        if ($customer->odp_name) {
            $code = (string) preg_replace('/^ODP-/i', '', $customer->odp_name);
            $remoteOdpId = $connection->table('m_odp')->whereIn('code_odp', [$customer->odp_name, $code])->value('id_odp')
                ?? $connection->table('m_odp')->where('code_odp', 'like', "{$code}-C%")->get(['id_odp', 'code_odp'])
                    ->first(fn ($row) => Odp::normalizeCode($row->code_odp) === Odp::normalizeCode($code))?->id_odp
                ?? $connection->table('m_odp')->insertGetId([
                    'code_odp'   => $code,
                    'latitude'   => $odp?->latitude,
                    'longitude'  => $odp?->longitude,
                    'total_port' => $odp?->total_ports ?? 16,
                    'remark'     => $odp?->notes ?? $odp?->name,
                    'created'    => time(),
                    'create_by'  => 0,
                ], 'id_odp');
        }

        $connection->table('customer')
            ->where('customer_id', $customer->remote_customer_id)
            ->update(['id_odp' => $remoteOdpId, 'no_port_odp' => $customer->port_number]);
    }
}
