<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Jobs\PushCustomerPortJob;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use App\Support\GpsCoordinates;

class SyncBillingCustomersCommand extends Command
{
    protected $signature = 'sync:billing-customers {tenant_code? : Tenant code (e.g. BILL-001)} {--all : Sync all active billing instances} {--fresh : Delete existing customers before syncing, except those with a location or port set in Central}';

    private ?string $failure = null;

    protected $description = 'Sinkronisasi data pelanggan dari server billing CodeIgniter 3 via RESTful API ke Central Ticket System';

    public function handle()
    {
        $tenantCode = $this->argument('tenant_code');

        if (!$tenantCode && !$this->option('all')) {
            $tenantCode = 'BILL-001';
        }

        $query = BillingInstance::where('is_active', true);
        if ($tenantCode) {
            $query->where('tenant_code', $tenantCode);
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->error("Tidak ditemukan Billing Instance aktif" . ($tenantCode ? " dengan tenant_code [{$tenantCode}]" : ""));
            return 1;
        }

        $totalSynced = 0;
        $failed = [];

        foreach ($tenants as $tenant) {
            $this->info("");
            $this->info("══════════════════════════════════════════════════");
            $this->info("  Billing Instance: [{$tenant->tenant_code}] {$tenant->name}");
            $this->info("  Domain URL: {$tenant->domain_url}");
            $this->info("══════════════════════════════════════════════════");

            $this->failure = null;

            try {
                $totalSynced += $this->syncTenant($tenant);
            } catch (\Throwable $e) {
                report($e);
                $this->failure = 'Data dari billing gagal disimpan. Rinciannya ada di log aplikasi.';
            }

            $tenant->recordSync($this->failure);
            if ($this->failure) {
                $failed[] = $tenant->tenant_code;
                $this->error("  ✗ [{$tenant->tenant_code}] {$this->failure}");
            }
        }

        $this->newLine();
        $this->info("═══════════════════════════════════════════════════════");
        $this->info("  SINKRONISASI SELESAI: Total {$totalSynced} pelanggan tersinkronkan");
        $this->info("═══════════════════════════════════════════════════════");

        if ($failed) {
            $this->error('  Gagal: ' . implode(', ', $failed));
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function syncTenant(BillingInstance $tenant): int
    {
        $portsBefore = $this->portSnapshot($tenant);

        // Resend port changes that billing has not accepted yet.
        Customer::where('billing_node_id', $tenant->id)->whereNotNull('port_changed_at')->pluck('id')
            ->each(fn (int $id) => PushCustomerPortJob::dispatch($id));

        $synced = $this->syncViaRestApi($tenant, $portsBefore);

        if (!$synced && !empty($tenant->db_database)) {
            $this->warn("  ⚠ REST API tidak merespon, mencoba fallback direct database...");
            $direct = $this->syncFromDirectDatabase($tenant, $portsBefore);
            if ($direct !== null) {
                $synced = $direct;
                $this->failure = null;
            }
        }

        $this->enrichPortsFromDirectDatabase($tenant);
        app(\App\Services\OdpSyncService::class)->syncTenant($tenant);
        $this->autoDiscoverMissingOdps($tenant);
        $this->recalculateOdpCapacity($tenant);

        return (int) $synced;
    }

    /** @return int|null null when no endpoint gave a usable answer; the reason is then in $failure */
    private function syncViaRestApi(BillingInstance $tenant, Collection $portsBefore): ?int
    {
        if (empty($tenant->domain_url)) {
            $this->warn("  ⚠ Domain URL belum diisi untuk [{$tenant->tenant_code}].");
            $this->failure = 'Domain URL billing belum diisi.';
            return null;
        }

        $domainUrl = rtrim($tenant->domain_url, '/');
        $this->info("  → Menghubungi REST API server billing [{$domainUrl}]...");

        $answered = false;
        $reason = null;

        foreach (['/central/customers', '/api/customers'] as $path) {
            $items = $this->fetchCustomers($tenant, $domainUrl, $path);

            if ($items) {
                $this->info("  ✓ Ditemukan " . count($items) . " pelanggan dari REST API {$path}");
                return $this->ingestCustomerArray($tenant, $items, $portsBefore);
            }

            $answered = $answered || $items === [];
            // The first endpoint is the current one, so its error says the most.
            $reason ??= $this->failure;
        }

        try {
            $response = $tenant->httpClient(15)->get("{$domainUrl}/sync_central/customers");

            if ($response->successful()) {
                $json = $response->json();
                $processed = $json['total_processed'] ?? $json['processed_count'] ?? 0;
                if ($processed > 0) {
                    $this->info("  ✓ REST API Sync sukses: {$processed} pelanggan disinkronkan via /sync_central/customers");
                    $this->failure = null;
                    return (int) $processed;
                }
            }
        } catch (\Exception $e) {
            $this->line("  ℹ Info: /sync_central/customers tidak dapat dihubungi: " . $e->getMessage());
        }

        $this->failure = $answered ? null : $reason;

        return $answered ? 0 : null;
    }

    /** @return array<int, mixed>|null an empty list means billing has no customers, null means it gave no usable answer */
    private function fetchCustomers(BillingInstance $tenant, string $domainUrl, string $path): ?array
    {
        try {
            // Billing asks every MikroTik router first, and each unreachable one adds 3 seconds.
            $response = $tenant->httpClient($path === '/central/customers' ? 60 : 15)->get($domainUrl . $path);
        } catch (\Exception $e) {
            $this->line("  ℹ Info: {$path} tidak merespon: " . $e->getMessage());
            $this->failure = 'Server billing tidak bisa dihubungi.';
            return null;
        }

        if (!$response->successful()) {
            $this->line("  ℹ Info: {$path} menjawab HTTP {$response->status()}");
            $this->failure = $response->status() === 401
                ? 'Billing menolak API key (HTTP 401).'
                : "Billing menjawab HTTP {$response->status()}.";
            return null;
        }

        $data = $response->json();
        $items = is_array($data) ? ($data['data'] ?? (array_is_list($data) ? $data : null)) : null;

        if (!is_array($items)) {
            $this->failure = 'Jawaban billing tidak berisi data pelanggan.';
            return null;
        }

        return $items;
    }

    private function ingestCustomerArray(BillingInstance $tenant, array $items, Collection $portsBefore): ?int
    {
        $now = Carbon::now();
        $upsertData = [];

        $allOdps = Odp::all()->keyBy('code_odp');
        $cleanOdpMap = [];
        foreach ($allOdps as $code => $odpObj) {
            $clean = strtoupper(trim((string)preg_replace('/^ODP-/i', '', $code)));
            $cleanOdpMap[$clean] = $code;
        }

        foreach ($items as $cust) {
            $remoteId = $cust['remote_customer_id'] ?? $cust['customer_id'] ?? $cust['id'] ?? null;
            $noServices = $cust['no_services'] ?? $cust['no_layanan'] ?? null;
            $name = $cust['name'] ?? $cust['nama'] ?? null;

            // Letters would all become ID 0, and those customers would overwrite each other.
            if (!filter_var($remoteId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) || !$noServices || !$name) {
                continue;
            }

            $isIsolated = (!empty($cust['connection']) && (int)$cust['connection'] === 1)
                || (!empty($cust['is_isolir']) && (int)$cust['is_isolir'] === 1);

            $status = $isIsolated ? 'isolated' : $this->mapStatus($cust['status'] ?? $cust['c_status'] ?? 'active');

            $rawOdp = trim((string)($cust['odp_name'] ?? $cust['odp_code'] ?? ''));
            $finalOdpName = null;
            if (!empty($rawOdp)) {
                $clean = strtoupper(trim((string)preg_replace('/^ODP-/i', '', $rawOdp)));
                $clean = strtoupper(trim((string)preg_replace('/-C[0-9]+$/i', '', $clean)));
                $normalizedCode = 'ODP-' . $clean;

                $finalOdpName = $allOdps->get($normalizedCode)?->code_odp
                    ?? ($cleanOdpMap[$clean] ?? null)
                    ?? $normalizedCode;
            }

            $portNumber = !empty($cust['no_port_odp']) 
                ? (int) $cust['no_port_odp'] 
                : (!empty($cust['port_number']) ? (int) $cust['port_number'] : null);

            $ipAddress = !empty($cust['ip_address']) ? (string) $cust['ip_address'] : (!empty($cust['ip']) ? (string) $cust['ip'] : (!empty($cust['ip_local']) ? (string) $cust['ip_local'] : null));
            $pppoeUser = !empty($cust['pppoe_user']) ? (string) $cust['pppoe_user'] : (!empty($cust['user_mikrotik']) ? (string) $cust['user_mikrotik'] : (!empty($cust['username']) ? (string) $cust['username'] : null));

            $upsertData[] = [
                'billing_node_id'    => $tenant->id,
                'remote_customer_id' => (int) $remoteId,
                'no_services'        => (string) $noServices,
                'name'               => (string) $name,
                'phone'              => $cust['phone'] ?? $cust['no_wa'] ?? null,
                'address'            => isset($cust['address']) ? trim($cust['address']) : null,
                'odp_name'           => $finalOdpName,
                'port_number'        => $portNumber,
                'ip_address'         => $ipAddress,
                'pppoe_user'         => $pppoeUser,
                'latitude'           => isset($cust['latitude']) ? (string) $cust['latitude'] : null,
                'longitude'          => isset($cust['longitude']) ? (string) $cust['longitude'] : null,
                'package_name'       => $cust['package_name'] ?? $cust['user_profile'] ?? null,
                'monthly_fee'        => isset($cust['monthly_fee']) ? (float) $cust['monthly_fee'] : (isset($cust['cust_amount']) ? (float) $cust['cust_amount'] : null),
                'status'             => $status,
                'created_at'         => $now,
                'updated_at'         => $now,
            ];
        }

        if (empty($upsertData)) {
            $this->failure = 'Data pelanggan dari billing tidak lengkap (ID, nomor layanan, atau nama kosong).';
            return null;
        }

        $this->failure = null;
        $stored = $this->storeCustomers($tenant, $upsertData, $portsBefore);

        $this->info("  ✓ Berhasil menyimpan {$stored} pelanggan ke database Central.");
        return $stored;
    }

    private function syncFromDirectDatabase(BillingInstance $tenant, Collection $portsBefore): ?int
    {
        $dbName = $tenant->db_database ?: env('BILLING_CI3_DB_DATABASE', 'bill3-gyh');

        try {
            /** @var \Illuminate\Database\Connection $conn */
            $conn = $tenant->getDatabaseConnection() ?: DB::connection('billing_ci3');
            $conn->getPdo();
            $this->info("  ✓ Fallback: Koneksi database [{$dbName}] berhasil");
        } catch (\Exception $e) {
            $this->error("  ✗ Gagal koneksi ke database [{$dbName}]: " . $e->getMessage());
            return null;
        }

        $this->info("  → Mengambil data pelanggan dari tabel `customer`...");

        $remoteCustomers = $conn
            ->table('customer')
            ->leftJoin('m_odp', 'customer.id_odp', '=', 'm_odp.id_odp')
            ->select([
                'customer.customer_id',
                'customer.name',
                'customer.no_services',
                'customer.email',
                'customer.address',
                'customer.no_wa',
                'customer.c_status',
                'customer.connection',
                'customer.latitude',
                'customer.longitude',
                'customer.user_profile',
                'customer.cust_amount',
                'customer.user_mikrotik as pppoe_user',
                'customer.id_odp',
                'customer.no_port_odp',
                'm_odp.code_odp as odp_code',
            ])
            ->get();

        $this->info("  → Ditemukan: {$remoteCustomers->count()} pelanggan di database CI3");

        if ($remoteCustomers->isEmpty()) {
            $this->warn("  ⚠ Tidak ada data pelanggan ditemukan.");
            return 0;
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($remoteCustomers as $cust) {
            // The customer table has no IP address, so storeCustomers() keeps the last one known.
            $rows[] = [
                'billing_node_id'    => $tenant->id,
                'remote_customer_id' => (int) $cust->customer_id,
                'no_services'        => (string) $cust->no_services,
                'name'               => (string) $cust->name,
                'phone'              => !empty($cust->no_wa) ? (string) $cust->no_wa : null,
                'address'            => !empty($cust->address) ? trim((string) $cust->address) : null,
                'odp_name'           => !empty($cust->odp_code) ? Odp::normalizeCode((string) $cust->odp_code) : null,
                'port_number'        => !empty($cust->no_port_odp) ? (int) $cust->no_port_odp : null,
                'pppoe_user'         => !empty($cust->pppoe_user) ? (string) $cust->pppoe_user : null,
                'latitude'           => $cust->latitude,
                'longitude'          => $cust->longitude,
                'package_name'       => !empty($cust->user_profile) ? (string) $cust->user_profile : null,
                'monthly_fee'        => !empty($cust->cust_amount) ? (float) $cust->cust_amount : null,
                'status'             => (int) $cust->connection === 1 ? 'isolated' : $this->mapStatus($cust->c_status),
                'created_at'         => $now,
                'updated_at'         => $now,
            ];
        }

        $syncedCount = $this->storeCustomers($tenant, $rows, $portsBefore);

        $this->info("  ✓ SUKSES: {$syncedCount} pelanggan tersinkronkan dari [{$tenant->tenant_code}] {$tenant->name}");

        return $syncedCount;
    }

    /** @return Collection<int, Customer> ports as they are now, keyed by the billing customer ID */
    private function portSnapshot(BillingInstance $tenant): Collection
    {
        return Customer::where('billing_node_id', $tenant->id)
            ->get(['id', 'remote_customer_id', 'odp_name', 'port_number', 'port_changed_at'])
            ->keyBy('remote_customer_id');
    }

    private function storeCustomers(BillingInstance $tenant, array $rows, Collection $portsBefore): int
    {
        // Tickets are matched on this number, so a shortened one would point to the wrong customer.
        $tooLong = array_filter($rows, fn (array $row) => mb_strlen($row['no_services']) > 50);
        if ($tooLong) {
            Log::warning("[{$tenant->tenant_code}] " . count($tooLong) . ' pelanggan dilewati karena nomor layanannya lebih dari 50 karakter.');
            $rows = array_values(array_diff_key($rows, $tooLong));
        }

        // Several workers write to this table at once, so MySQL may pick this sync as a deadlock victim.
        DB::transaction(function () use ($tenant, $rows, $portsBefore) {
            $current = Customer::where('billing_node_id', $tenant->id)->lockForUpdate()
                ->get(['id', 'remote_customer_id', 'odp_name', 'port_number', 'ip_address', 'gps_verified_at', 'port_changed_at'])
                ->toBase()
                ->keyBy('remote_customer_id');

            foreach ($rows as &$row) {
                $customer = $current->get($row['remote_customer_id']);
                $before = $portsBefore->get($row['remote_customer_id']);
                // Billing sends no IP while a router is unreachable; the last known one is still useful.
                $row['ip_address'] = ($row['ip_address'] ?? null) ?: $customer?->ip_address;

                // A port that was unsent before the fetch, or moved during it, is newer than what billing returned.
                if ($customer && $before && ($before->port_changed_at
                    || $before->odp_name !== $customer->odp_name
                    || $before->port_number !== $customer->port_number)) {
                    $row['odp_name'] = $customer->odp_name;
                    $row['port_number'] = $customer->port_number;
                }
            }
            unset($row);

            $fresh = $this->option('fresh');
            $kept = $current->only(array_column($rows, 'remote_customer_id'));
            if ($fresh) {
                // Locations and ports set in Central exist nowhere else, so even --fresh keeps these customers.
                $kept = $kept->filter(fn (Customer $customer) => $customer->gps_verified_at || $customer->port_changed_at);
            }
            $obsolete = $current->diffKeys($kept);
            foreach ($obsolete->pluck('id')->chunk(1000) as $ids) {
                Customer::whereKey($ids)->delete();
            }
            if ($obsolete->isNotEmpty()) {
                $this->info("  → Membersihkan {$obsolete->count()} data pelanggan lama" . ($fresh ? '' : ' yang sudah tidak ada di database billing'));
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                Customer::syncFromBilling($chunk);
            }
        }, attempts: 10);

        return count($rows);
    }

    private function enrichPortsFromDirectDatabase(BillingInstance $tenant): void
    {
        try {
            $conn = $tenant->getDatabaseConnection() ?: ($tenant->tenant_code === 'BILL-001' ? DB::connection('billing_ci3') : null);
            if (!$conn) {
                return;
            }

            $portsBefore = $this->portSnapshot($tenant);
            $portRows = $conn->table('customer')
                ->leftJoin('m_odp', 'customer.id_odp', '=', 'm_odp.id_odp')
                ->whereNotNull('customer.no_port_odp')
                ->where('customer.no_port_odp', '!=', '')
                ->where('customer.no_port_odp', '!=', 0)
                ->select([
                    'customer.customer_id',
                    'customer.no_port_odp',
                    'm_odp.code_odp as odp_code',
                ])
                ->get();

            if ($portRows->isNotEmpty()) {
                $updatedCount = 0;
                foreach ($portRows as $row) {
                    if (!$port = Customer::validPort($row->no_port_odp)) {
                        continue;
                    }
                    $updateData = ['port_number' => $port];
                    if (filled($row->odp_code)) {
                        $updateData['odp_name'] = Odp::normalizeCode((string) $row->odp_code);
                    }

                    // Skip customers whose port changed here while billing was being read.
                    $before = $portsBefore->get((int) $row->customer_id);
                    if (!$before || $before->port_changed_at) {
                        continue;
                    }

                    $updated = Customer::whereKey($before->id)
                        ->whereNull('port_changed_at')
                        ->where('odp_name', $before->odp_name)
                        ->where('port_number', $before->port_number)
                        ->update($updateData);

                    if ($updated) {
                        $updatedCount++;
                    }
                }
                $this->info("  ✓ Sinkronisasi Port: {$updatedCount} pelanggan berhasil disematkan nomor port ODP dari database billing.");
            }
        } catch (\Throwable $e) {
            Log::info("Enrichment ports from direct DB skipped: " . $e->getMessage());
        }
    }

    private function recalculateOdpCapacity(BillingInstance $tenant): void
    {
        try {
            Odp::all()->each->refreshPortUsage();
            $this->info("  ✓ Kapasitas dan status ODP berhasil diperbarui secara otomatis.");
        } catch (\Throwable $e) {
            Log::info("Recalculate ODP capacity skipped: " . $e->getMessage());
        }
    }

    private function autoDiscoverMissingOdps(BillingInstance $tenant): void
    {
        $odpNames = Customer::where('billing_node_id', $tenant->id)
            ->whereNotNull('odp_name')
            ->where('odp_name', '!=', '')
            ->pluck('odp_name')
            ->unique();

        if ($odpNames->isEmpty()) {
            return;
        }

        $existingOdps = Odp::all()->keyBy('code_odp');
        $deletedOdps = Odp::onlyTrashed()->get()->keyBy('code_odp');
        $createdCount = 0;

        foreach ($odpNames as $rawName) {
            $clean = strtoupper(trim(preg_replace('/^ODP-/i', '', $rawName)));
            $clean = strtoupper(trim(preg_replace('/-C[0-9]+$/i', '', $clean)));
            $code = 'ODP-' . $clean;

            // Deleted ODPs have no customers, so one that has them again is back in use.
            if ($deleted = $deletedOdps->pull($code)) {
                $deleted->restore();
                $existingOdps->put($code, $deleted);
            }

            if (!$existingOdps->has($code)) {
                $sampleCust = Customer::where('billing_node_id', $tenant->id)
                    ->where(function ($q) use ($code, $clean, $rawName) {
                        $q->where('odp_name', $code)
                          ->orWhere('odp_name', $clean)
                          ->orWhere('odp_name', $rawName);
                    })
                    ->whereNotNull('latitude')
                    ->where('latitude', '!=', '')
                    ->where('latitude', '!=', '0')
                    ->first();

                $maxPort = Customer::where('billing_node_id', $tenant->id)
                    ->where(function ($q) use ($code, $clean, $rawName) {
                        $q->where('odp_name', $code)
                          ->orWhere('odp_name', $clean)
                          ->orWhere('odp_name', $rawName);
                    })
                    ->max('port_number');

                $totalPorts = max(16, (int)$maxPort);

                $defaultUserId = User::where('role', 'admin')->value('id') ?? User::first()?->id ?? null;

                $gps = GpsCoordinates::normalize($sampleCust?->latitude, $sampleCust?->longitude);

                // Another billing with the same ODP may create it at the same moment.
                $newOdp = Odp::createOrFirst(['code_odp' => $code], [
                    'name'            => 'ODP ' . $clean,
                    'latitude'        => $gps['latitude'] ?? null,
                    'longitude'       => $gps['longitude'] ?? null,
                    'total_ports'     => $totalPorts,
                    'used_ports'      => 0,
                    'status'          => 'active',
                    'created_by'      => $defaultUserId,
                ]);

                $existingOdps->put($code, $newOdp);
                $createdCount++;
            }

            // Only old rows still carry another spelling; rewriting all of them locks out the other billings.
            if ($rawName !== $code) {
                DB::transaction(fn () => Customer::where('billing_node_id', $tenant->id)
                    ->where('odp_name', $rawName)
                    ->update(['odp_name' => $code]), attempts: 10);
            }
        }

        if ($createdCount > 0) {
            $this->info("  ✓ Auto-discover: Menemukan dan mendaftarkan {$createdCount} ODP baru dari data pelanggan.");
        }
    }

    private function mapStatus(?string $ci3Status): string
    {
        if (empty($ci3Status)) return 'active';

        $status = strtolower(trim($ci3Status));

        return match(true) {
            str_contains($status, 'isolir') || str_contains($status, 'isolate') => 'isolated',
            str_contains($status, 'non') || str_contains($status, 'inactive')   => 'inactive',
            str_contains($status, 'free') || str_contains($status, 'gratis')     => 'free',
            str_contains($status, 'menunggu') || str_contains($status, 'pending') || str_contains($status, 'wait') => 'pending',
            str_contains($status, 'aktif') || str_contains($status, 'active')    => 'active',
            default                                                              => 'active',
        };
    }
}
