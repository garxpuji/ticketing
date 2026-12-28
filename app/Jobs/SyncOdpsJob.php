<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\BillingInstance;
use App\Services\OdpSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncOdpsJob implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;
    public int $timeout = 120;
    public int $tries = 2;

    public function __construct(
        public BillingInstance $tenant,
        public bool $fresh = false
    ) {}

    public function handle(OdpSyncService $syncService): void
    {
        $syncService->syncTenant($this->tenant, $this->fresh);
    }
}
