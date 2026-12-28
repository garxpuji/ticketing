<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\BillingInstance;
use App\Models\Odp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BroadcastOdpToBillingInstancesJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public bool $deleteWhenMissingModels = true;
    public int $timeout = 30;
    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600, 1800];

    /**
     * Without a billing instance this fans out one job per active billing,
     * so an unreachable server only delays and retries itself.
     */
    public function __construct(
        public Odp $odp,
        public ?string $oldCode = null,
        public ?int $billingInstanceId = null
    ) {}

    public function handle(): void
    {
        if ($this->billingInstanceId === null) {
            BillingInstance::where('is_active', true)->pluck('id')
                ->each(fn (int $id) => self::dispatch($this->odp, $this->oldCode, $id));
            return;
        }

        $tenant = BillingInstance::where('is_active', true)->find($this->billingInstanceId);
        if (!$tenant) {
            return;
        }

        $connection = $tenant->getDatabaseConnection() ?: ($tenant->tenant_code === 'BILL-001' ? DB::connection('billing_ci3') : null);

        if ($connection) {
            try {
                $this->pushToDatabase($connection);
                return;
            } catch (\Throwable $e) {
                if (empty($tenant->domain_url)) {
                    throw $e;
                }
                Log::warning("[{$tenant->tenant_code}] database billing gagal, ODP dikirim lewat API: " . $e->getMessage());
            }
        }

        if (!empty($tenant->domain_url)) {
            $this->pushToApi($tenant);
        }
    }

    private function pushToApi(BillingInstance $tenant): void
    {
        $response = $tenant->httpClient(10)->post(rtrim($tenant->domain_url, '/') . '/central/odp_sync', [
            'code_odp'    => $this->odp->code_odp,
            'old_code'    => $this->oldCode,
            'latitude'    => $this->odp->latitude,
            'longitude'   => $this->odp->longitude,
            'total_ports' => $this->odp->total_ports,
            'notes'       => $this->odp->notes ?? $this->odp->name,
        ]);

        // Billing still runs an older Central.php, so retrying is pointless.
        if ($response->notFound()) {
            Log::warning("[{$tenant->tenant_code}] belum mendukung /central/odp_sync. ODP {$this->odp->code_odp} belum terkirim.");
            return;
        }

        $response->throw();
    }

    private function pushToDatabase(Connection $connection): void
    {
        $code = $this->cleanCode($this->odp->code_odp);
        $data = [
            'latitude'   => $this->odp->latitude,
            'longitude'  => $this->odp->longitude,
            'total_port' => $this->odp->total_ports,
            'remark'     => $this->odp->notes ?? $this->odp->name,
        ];

        $rows = fn (string $code) => $connection->table('m_odp')->whereIn('code_odp', ["ODP-{$code}", $code]);

        if ($rows($code)->exists()) {
            $rows($code)->update($data);
        } elseif ($this->oldCode && $rows($this->cleanCode($this->oldCode))->exists()) {
            $rows($this->cleanCode($this->oldCode))->update($data + ['code_odp' => $code]);
        } else {
            $connection->table('m_odp')->insert($data + ['code_odp' => $code, 'created' => time(), 'create_by' => 0]);
        }
    }

    private function cleanCode(string $code): string
    {
        return (string) preg_replace('/^ODP-/i', '', $code);
    }
}
