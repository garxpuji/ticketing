<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BillingInstance;
use Illuminate\Console\Command;

class RotateBillingKeyCommand extends Command
{
    protected $signature = 'billing:rotate-key
                            {tenant_code? : Kode tenant yang API key-nya diganti}
                            {--weak : Ganti semua API key bawaan yang mudah ditebak}
                            {--force : Lewati konfirmasi}';

    protected $description = 'Ganti API key billing dengan key acak baru';

    public function handle(): int
    {
        $tenantCode = $this->argument('tenant_code');

        if (blank($tenantCode) === !$this->option('weak')) {
            $this->error('Isi tenant_code atau gunakan --weak, salah satu saja.');
            return self::FAILURE;
        }

        $instances = $this->option('weak')
            ? BillingInstance::orderBy('tenant_code')->get()->filter->hasPredictableApiKey()
            : BillingInstance::where('tenant_code', strtoupper((string) $tenantCode))->get();

        if ($instances->isEmpty()) {
            $this->info('Tidak ada API key yang perlu diganti.');
            return $this->option('weak') ? self::SUCCESS : self::FAILURE;
        }

        $this->warn('Key lama langsung ditolak. Integrasi terputus sampai key baru dipasang di server billing.');
        $this->line('Tenant: ' . $instances->pluck('tenant_code')->implode(', '));

        if (!$this->option('force') && !$this->confirm("Ganti {$instances->count()} API key sekarang?")) {
            return self::FAILURE;
        }

        $rows = [];
        foreach ($instances as $instance) {
            $instance->update(['api_key' => BillingInstance::generateApiKey()]);
            $rows[] = [$instance->tenant_code, $instance->domain_url, $instance->api_key];
        }

        $this->table(['Tenant Code', 'Domain URL', 'API Key Baru'], $rows);
        $this->info('Pasang key di application/config/central.php pada tiap server billing.');

        return self::SUCCESS;
    }
}
