<?php

namespace App\Services;

use App\Models\BillingInstance;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\User;
use App\Support\GpsCoordinates;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OdpSyncService
{
    /**
     * @param callable|null $onProgress function(string $message, ?int $current, ?int $max)
     */
    public function syncTenant(BillingInstance $tenant, bool $fresh = false, ?callable $onProgress = null): int
    {
        if (!empty($tenant->db_database)) {
            try {
                $conn = $tenant->getDatabaseConnection();
                if ($conn) {
                    $conn->getPdo();
                    $synced = $this->syncFromDirectDatabase($tenant, $conn, $fresh, $onProgress);
                    if ($synced > 0) {
                        return $synced;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Direct DB ODP sync failed for [{$tenant->tenant_code}]: " . $e->getMessage());
                if ($onProgress) {
                    $onProgress("Direct DB [{$tenant->tenant_code}] gagal ({$e->getMessage()}), mencoba fallback REST API...", null, null);
                }
            }
        }

        return $this->syncFromRestApi($tenant, $fresh, $onProgress);
    }

    // ODPs shared with another billing stay, because that billing still depends on them.
    private function clearOdpsOf(BillingInstance $tenant): void
    {
        $codesOf = fn (string $operator) => Customer::where('billing_node_id', $operator, $tenant->id)
            ->whereNotNull('odp_name')->distinct()->pluck('odp_name')
            ->map(fn (string $code) => Odp::normalizeCode($code));

        $codesOf('=')->diff($codesOf('!='))->unique()->chunk(500)
            ->each(fn ($codes) => Odp::whereIn('code_odp', $codes)->forceDelete());
    }

    // Billing only replaces the generated default name, never one that was typed in Central.
    private function odpName(?Odp $existing, string $code, ?string $fromBilling): ?string
    {
        $default = 'ODP ' . $code;

        return $existing && ($existing->edited_at || !in_array($existing->name, [null, '', $default], true))
            ? $existing->name
            : (mb_substr(trim((string) $fromBilling), 0, 255) ?: $default);
    }

    // Billing only raises the default capacity of an ODP that nobody has edited in Central.
    private function totalPorts(?Odp $existing, int $fromBilling): int
    {
        $fromBilling = $fromBilling >= 1 && $fromBilling <= Odp::MAX_PORTS ? $fromBilling : 16;

        return $existing && ($existing->edited_at || $existing->total_ports !== 16 || $fromBilling < 16)
            ? $existing->total_ports
            : $fromBilling;
    }

    protected function syncFromDirectDatabase(BillingInstance $tenant, Connection $conn, bool $fresh, ?callable $onProgress): int
    {
        $hasTable = false;
        try {
            $tables = array_map(fn($t) => array_values((array)$t)[0], $conn->select("SHOW TABLES"));
            $hasTable = in_array('m_odp', $tables);
        } catch (\Throwable $e) {
            $hasTable = false;
        }

        if (!$hasTable) {
            Log::info("Table m_odp does not exist in DB [{$tenant->db_database}] for tenant [{$tenant->tenant_code}]");
            return 0;
        }

        $remoteRows = $conn->table('m_odp')->get();
        if ($remoteRows->isEmpty()) {
            return 0;
        }

        if ($fresh) {
            $this->clearOdpsOf($tenant);
        }

        // Deduplicate remote rows by normalized code (handling duplicates in remote m_odp)
        $grouped = [];
        foreach ($remoteRows as $row) {
            $rawCode = trim((string)($row->code_odp ?? ''));
            if (empty($rawCode)) continue;

            $clean = strtoupper(trim((string)preg_replace('/^ODP-/i', '', $rawCode)));
            $clean = strtoupper(trim((string)preg_replace('/-C[0-9]+$/i', '', $clean)));
            $normalizedCode = 'ODP-' . $clean;
            if (mb_strlen($normalizedCode) > 100) continue;

            if (!isset($grouped[$normalizedCode])) {
                $grouped[$normalizedCode] = $row;
            } else {
                // Keep the record with the most information
                $existing = $grouped[$normalizedCode];
                $existingScore = (!empty($existing->document) && $existing->document !== '-' ? 3 : 0)
                               + (!empty($existing->latitude) && $existing->latitude !== '0' ? 3 : 0)
                               + (!empty($existing->remark) && $existing->remark !== '-' ? 1 : 0);
                $newScore = (!empty($row->document) && $row->document !== '-' ? 3 : 0)
                          + (!empty($row->latitude) && $row->latitude !== '0' ? 3 : 0)
                          + (!empty($row->remark) && $row->remark !== '-' ? 1 : 0);

                if ($newScore > $existingScore) {
                    $grouped[$normalizedCode] = $row;
                }
            }
        }

        $grouped = array_diff_key($grouped, Odp::onlyTrashed()->pluck('id', 'code_odp')->all());
        $existingOdps = Odp::all()->keyBy('code_odp');
        $totalItems = count($grouped);
        $processed = 0;

        foreach ($grouped as $normalizedCode => $row) {
            $clean = strtoupper(trim((string)preg_replace('/^ODP-/i', '', $normalizedCode)));
            $rawCode = trim((string)($row->code_odp ?? ''));

            $existing = $existingOdps->get($normalizedCode);

            // Coordinates: Central > billing > customer sample
            if ((float) $existing?->latitude != 0) {
                [$lat, $lng] = [$existing->latitude, $existing->longitude];
            } else {
                ['latitude' => $lat, 'longitude' => $lng] = GpsCoordinates::normalize($row->latitude ?? null, $row->longitude ?? null)
                    ?? ['latitude' => null, 'longitude' => null];
            }

            if (empty($lat) || empty($lng)) {
                $sampleCust = Customer::where(function ($q) use ($normalizedCode, $clean, $rawCode) {
                        $q->where('odp_name', $normalizedCode)
                          ->orWhere('odp_name', $clean)
                          ->orWhere('odp_name', $rawCode);
                    })
                    ->whereNotNull('latitude')
                    ->where('latitude', '!=', '')
                    ->where('latitude', '!=', '0')
                    ->first();

                if ($sampleGps = GpsCoordinates::normalize($sampleCust?->latitude, $sampleCust?->longitude)) {
                    ['latitude' => $lat, 'longitude' => $lng] = $sampleGps;
                }
            }

            // The billing file does not exist in Central, so it must never replace a photo uploaded here.
            $photoPath = $existing?->photo_path
                ?: (!empty($row->document) && $row->document !== '-' ? trim($row->document) : null);

            $notesParts = [];
            if (!empty($row->remark) && trim($row->remark) !== '-') {
                $notesParts[] = trim($row->remark);
            }
            if (!empty($row->color_tube_fo) && trim($row->color_tube_fo) !== '-') {
                $notesParts[] = 'Tube: ' . trim($row->color_tube_fo);
            }
            if (!empty($row->no_pole) && trim($row->no_pole) !== '-' && trim($row->no_pole) !== '0') {
                $notesParts[] = 'Tiang: ' . trim($row->no_pole);
            }
            // Central is the ODP master: billing only fills in a note that was never set here.
            $notes = $existing?->notes ?? (!empty($notesParts) ? implode(' | ', $notesParts) : null);

            $defaultUserId = User::where('role', 'admin')->value('id') ?? User::first()?->id ?? null;

            $odp = Odp::updateOrCreate(
                [
                    'code_odp' => $normalizedCode,
                ],
                [
                    'name'        => $this->odpName($existing, $clean, $row->name ?? null),
                    'latitude'    => $lat,
                    'longitude'   => $lng,
                    'total_ports' => $this->totalPorts($existing, (int) ($row->total_port ?? 0)),
                    'status'      => $existing?->status ?? 'active',
                    'photo_path'  => $photoPath,
                    'notes'       => $notes,
                    'created_by'  => $existing?->created_by ?? $defaultUserId,
                ]
            );
            $odp->refreshPortUsage();

            $processed++;
            if ($onProgress && $processed % 50 === 0) {
                $onProgress("Menyinkronkan [{$tenant->tenant_code}]...", $processed, $totalItems);
            }
        }

        if ($onProgress) {
            $onProgress("Selesai menyinkronkan {$processed} ODP untuk [{$tenant->tenant_code}].", $processed, $totalItems);
        }

        return $processed;
    }

    protected function syncFromRestApi(BillingInstance $tenant, bool $fresh, ?callable $onProgress): int
    {
        if (empty($tenant->domain_url)) {
            return 0;
        }

        $domainUrl = rtrim($tenant->domain_url, '/');
        try {
            $response = $tenant->httpClient(12)->get("{$domainUrl}/central/odps");

            if ($response->successful()) {
                $data = $response->json();
                $items = $data['data'] ?? (is_array($data) && array_is_list($data) ? $data : null);

                if (!empty($items) && is_array($items)) {
                    if ($fresh) {
                        $this->clearOdpsOf($tenant);
                    }

                    $deletedCodes = Odp::onlyTrashed()->pluck('id', 'code_odp');
                    $count = 0;
                    foreach ($items as $odpItem) {
                        $rawCode = trim((string)($odpItem['code_odp'] ?? $odpItem['code'] ?? $odpItem['name'] ?? ''));
                        if (empty($rawCode)) continue;

                        $clean = strtoupper(trim((string)preg_replace('/^ODP-/i', '', $rawCode)));
                        $clean = strtoupper(trim((string)preg_replace('/-C[0-9]+$/i', '', $clean)));
                        $normalizedCode = 'ODP-' . $clean;

                        if ($deletedCodes->has($normalizedCode) || mb_strlen($normalizedCode) > 100) continue;

                        $totalPorts = !empty($odpItem['total_ports'])
                            ? (int)$odpItem['total_ports']
                            : (!empty($odpItem['total_port']) ? (int)$odpItem['total_port'] : 16);

                        $existingOdp = Odp::where('code_odp', $normalizedCode)->first();

                        // Central is the ODP master: billing only fills in coordinates that are still missing.
                        $remoteGps = GpsCoordinates::normalize($odpItem['latitude'] ?? null, $odpItem['longitude'] ?? null);
                        $useRemoteGps = $remoteGps && (float) $existingOdp?->latitude == 0;
                        $finalLat = $useRemoteGps ? $remoteGps['latitude'] : $existingOdp?->latitude;
                        $finalLng = $useRemoteGps ? $remoteGps['longitude'] : $existingOdp?->longitude;

                        // A photo uploaded in Central wins over the file name from billing.
                        $photo = !empty($odpItem['photo']) && $odpItem['photo'] !== '-' ? trim($odpItem['photo']) : null;
                        if (empty($photo) && !empty($odpItem['photo_path']) && $odpItem['photo_path'] !== '-') {
                            $photo = trim($odpItem['photo_path']);
                        }
                        $finalPhoto = $existingOdp?->photo_path ?: $photo;

                        $notes = trim((string) ($odpItem['notes'] ?? $odpItem['remark'] ?? ''));
                        $finalNotes = $existingOdp?->notes ?? (in_array($notes, ['', '-'], true) ? null : $notes);

                        $defaultUserId = User::where('role', 'admin')->value('id') ?? User::first()?->id ?? null;

                        $odp = Odp::updateOrCreate(
                            [
                                'code_odp' => $normalizedCode,
                            ],
                            [
                                'name'        => $this->odpName($existingOdp, $clean, $odpItem['name'] ?? null),
                                'latitude'    => $finalLat,
                                'longitude'   => $finalLng,
                                // Billing often sends a too small default, so a new ODP starts with at least 16.
                                'total_ports' => $this->totalPorts($existingOdp, max(16, $totalPorts)),
                                'status'      => $existingOdp?->status ?? 'active',
                                'photo_path'  => $finalPhoto,
                                'address'     => $existingOdp?->edited_at ? $existingOdp->address : ($existingOdp?->address ?? $odpItem['address'] ?? null),
                                'notes'       => $finalNotes,
                                'created_by'  => $existingOdp?->created_by ?? $defaultUserId,
                            ]
                        );
                        $odp->refreshPortUsage();
                        $count++;
                    }

                    if ($onProgress) {
                        $onProgress("Berhasil menyinkronkan {$count} ODP via REST API untuk [{$tenant->tenant_code}].", $count, $count);
                    }

                    return $count;
                }
            }
        } catch (\Throwable $e) {
            Log::info("REST API /central/odps skipped for [{$tenant->tenant_code}]: " . $e->getMessage());
        }

        return 0;
    }
}
