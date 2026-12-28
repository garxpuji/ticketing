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
    public function syncAll(bool $fresh = false, ?callable $onProgress = null): array
    {
        $tenants = BillingInstance::where('is_active', true)->get();
        $results = [];
        $totalSynced = 0;

        foreach ($tenants as $tenant) {
            if ($onProgress) {
                $onProgress("Memproses node [{$tenant->tenant_code}] {$tenant->name}...", null, null);
            }

            $count = $this->syncTenant($tenant, $fresh, $onProgress);
            $results[$tenant->tenant_code] = $count;
            $totalSynced += $count;
        }

        $this->propagatePhysicalBoxAttributes();

        return [
            'success'              => true,
            'total_synced'         => $totalSynced,
            'tenants'              => $results,
            'total_physical_boxes' => Odp::distinct('code_odp')->count('code_odp'),
        ];
    }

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

        // Preload global surveyed coordinates to inherit if remote ODP has no GPS
        $surveyedCoords = Odp::whereNotNull('latitude')
            ->where('latitude', '!=', '')
            ->where('latitude', '!=', '0')
            ->pluck('longitude', 'code_odp')
            ->toArray();

        $surveyedLats = Odp::whereNotNull('latitude')
            ->where('latitude', '!=', '')
            ->where('latitude', '!=', '0')
            ->pluck('latitude', 'code_odp')
            ->toArray();

        $surveyedPhotos = Odp::whereNotNull('photo_path')
            ->where('photo_path', '!=', '')
            ->pluck('photo_path', 'code_odp')
            ->toArray();

        // Deduplicate remote rows by normalized code (handling duplicates in remote m_odp)
        $grouped = [];
        foreach ($remoteRows as $row) {
            $rawCode = trim((string)($row->code_odp ?? ''));
            if (empty($rawCode)) continue;

            $clean = strtoupper(trim((string)preg_replace('/^ODP-/i', '', $rawCode)));
            $clean = strtoupper(trim((string)preg_replace('/-C[0-9]+$/i', '', $clean)));
            $normalizedCode = 'ODP-' . $clean;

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

            // Coordinates: Remote > Existing record > Global surveyed > Customer sample
            ['latitude' => $lat, 'longitude' => $lng] = GpsCoordinates::normalize($row->latitude ?? null, $row->longitude ?? null)
                ?? ['latitude' => null, 'longitude' => null];

            if ((empty($lat) || empty($lng)) && $existing && !empty($existing->latitude) && $existing->latitude !== '0') {
                $lat = $existing->latitude;
                $lng = $existing->longitude;
            }

            if (empty($lat) || empty($lng)) {
                $lat = $surveyedLats[$normalizedCode] ?? null;
                $lng = $surveyedCoords[$normalizedCode] ?? null;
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

            // Photo: Remote > Existing record > Global surveyed
            $photoPath = !empty($row->document) && $row->document !== '-' ? trim($row->document) : null;
            if (empty($photoPath) && $existing && !empty($existing->photo_path)) {
                $photoPath = $existing->photo_path;
            }
            if (empty($photoPath) && isset($surveyedPhotos[$normalizedCode])) {
                $photoPath = $surveyedPhotos[$normalizedCode];
            }

            $totalPorts = !empty($row->total_port) ? (int)$row->total_port : ($existing?->total_ports ?? 16);
            if ($totalPorts < 1) $totalPorts = 16;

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
            $notes = !empty($notesParts) ? implode(' | ', $notesParts) : ($existing?->notes ?? null);

            $defaultUserId = User::where('role', 'admin')->value('id') ?? User::first()?->id ?? null;

            $odp = Odp::updateOrCreate(
                [
                    'code_odp' => $normalizedCode,
                ],
                [
                    'name'        => $row->name ?? ('ODP ' . $clean),
                    'latitude'    => $lat,
                    'longitude'   => $lng,
                    'total_ports' => $totalPorts,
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

                        if ($deletedCodes->has($normalizedCode)) continue;

                        $totalPorts = !empty($odpItem['total_ports'])
                            ? (int)$odpItem['total_ports']
                            : (!empty($odpItem['total_port']) ? (int)$odpItem['total_port'] : 16);

                        $existingOdp = Odp::where('code_odp', $normalizedCode)->first();

                        // Central is the ODP master: billing only fills in coordinates that are still missing.
                        $remoteGps = GpsCoordinates::normalize($odpItem['latitude'] ?? null, $odpItem['longitude'] ?? null);
                        $useRemoteGps = $remoteGps && (float) $existingOdp?->latitude == 0;
                        $finalLat = $useRemoteGps ? $remoteGps['latitude'] : $existingOdp?->latitude;
                        $finalLng = $useRemoteGps ? $remoteGps['longitude'] : $existingOdp?->longitude;

                        // Photo: Keep existing survey photo if remote has none
                        $photo = !empty($odpItem['photo']) && $odpItem['photo'] !== '-' ? trim($odpItem['photo']) : null;
                        if (empty($photo) && !empty($odpItem['photo_path']) && $odpItem['photo_path'] !== '-') {
                            $photo = trim($odpItem['photo_path']);
                        }
                        $finalPhoto = !empty($photo) ? $photo : ($existingOdp?->photo_path ?? null);

                        $notes = $odpItem['notes'] ?? $odpItem['remark'] ?? null;
                        $finalNotes = !empty($notes) ? $notes : ($existingOdp?->notes ?? null);

                        $defaultUserId = User::where('role', 'admin')->value('id') ?? User::first()?->id ?? null;

                        Odp::updateOrCreate(
                            [
                                'code_odp' => $normalizedCode,
                            ],
                            [
                                'name'        => $odpItem['name'] ?? ($existingOdp?->name ?? ('ODP ' . $clean)),
                                'latitude'    => $finalLat,
                                'longitude'   => $finalLng,
                                // Billing often sends a too small default, so it can raise but never lower a known capacity.
                                'total_ports' => $totalPorts > 16 ? $totalPorts : ($existingOdp?->total_ports ?? 16),
                                'photo_path'  => $finalPhoto,
                                'address'     => $odpItem['address'] ?? ($existingOdp?->address ?? null),
                                'notes'       => $finalNotes,
                                'created_by'  => $existingOdp?->created_by ?? $defaultUserId,
                            ]
                        );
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

    /**
     * Cross-propagate surveyed coordinates and photos across physical ODP boxes.
     * If ODP-A1 on node 1 has surveyed coordinates or photo, share them to ODP-A1 on node 2 and node 3.
     */
    protected function propagatePhysicalBoxAttributes(): void
    {
        $coords = Odp::whereNotNull('latitude')
            ->where('latitude', '!=', '')
            ->where('latitude', '!=', '0')
            ->select('code_odp', 'latitude', 'longitude')
            ->get()
            ->unique('code_odp');

        foreach ($coords as $box) {
            Odp::where('code_odp', $box->code_odp)
                ->where(function ($q) {
                    $q->whereNull('latitude')
                      ->orWhere('latitude', '')
                      ->orWhere('latitude', '0');
                })
                ->update([
                    'latitude'  => $box->latitude,
                    'longitude' => $box->longitude,
                ]);
        }

        $photos = Odp::whereNotNull('photo_path')
            ->where('photo_path', '!=', '')
            ->where('photo_path', '!=', '-')
            ->select('code_odp', 'photo_path')
            ->get()
            ->unique('code_odp');

        foreach ($photos as $box) {
            Odp::where('code_odp', $box->code_odp)
                ->where(function ($q) {
                    $q->whereNull('photo_path')
                      ->orWhere('photo_path', '')
                      ->orWhere('photo_path', '-');
                })
                ->update([
                    'photo_path' => $box->photo_path,
                ]);
        }
    }
}
