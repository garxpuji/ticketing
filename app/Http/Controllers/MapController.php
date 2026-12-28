<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\BillingInstance;
use App\Models\Customer;
use App\Support\GpsCoordinates;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MapController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $status = $request->query('status');
        $billingNodeId = $request->query('billing_node_id');
        $search = $request->query('search');

        $mapQuery = Customer::hasGpsCoordinates();

        if ($status && $status !== 'all') {
            $mapQuery->where('status', $status);
        }

        if ($billingNodeId) {
            $mapQuery->where('billing_node_id', $billingNodeId);
        }

        if ($search) {
            $mapQuery->search($search);
        }

        $markedCustomers = $mapQuery->select([
            'id',
            'no_services',
            'name',
            'phone',
            'address',
            'odp_name',
            'package_name',
            'status',
            'latitude',
            'longitude',
            'billing_node_id',
        ])->get()->each(function (Customer $customer) {
            if ($gps = GpsCoordinates::normalize($customer->latitude, $customer->longitude)) {
                $customer->fill($gps);
            }
            $customer->setAttribute('whatsapp', PhoneNumber::whatsapp($customer->phone));
        });

        $totalCustomers = Customer::when($billingNodeId, fn($q) => $q->where('billing_node_id', $billingNodeId))->count();
        $markedCount = Customer::hasGpsCoordinates()
            ->when($billingNodeId, fn($q) => $q->where('billing_node_id', $billingNodeId))
            ->count();
        $unmarkedCount = max(0, $totalCustomers - $markedCount);

        $statusCountsGroup = Customer::when($billingNodeId, fn($q) => $q->where('billing_node_id', $billingNodeId))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $statusCounts = [
            'all'      => $totalCustomers,
            'active'   => $statusCountsGroup['active'] ?? 0,
            'isolated' => $statusCountsGroup['isolated'] ?? 0,
            'inactive' => $statusCountsGroup['inactive'] ?? 0,
            'free'     => $statusCountsGroup['free'] ?? 0,
        ];

        $unmarkedCustomers = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15);
        $unmarkedStatusCounts = [
            'all'      => 0,
            'active'   => 0,
            'isolated' => 0,
            'inactive' => 0,
            'free'     => 0,
        ];

        if (in_array($user->role, [UserRole::Admin->value, UserRole::Operator->value])) {
            $unmarkedStatus = $request->query('unmarked_status');
            $unmarkedSearch = $request->query('unmarked_search');

            $baseUnmarkedQuery = Customer::withoutGpsCoordinates()
                ->when($billingNodeId, fn($q) => $q->where('billing_node_id', $billingNodeId));

            $unmarkedCountsGroup = (clone $baseUnmarkedQuery)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->toArray();

            $unmarkedTotal = array_sum($unmarkedCountsGroup);

            $unmarkedStatusCounts = [
                'all'      => $unmarkedTotal,
                'active'   => $unmarkedCountsGroup['active'] ?? 0,
                'isolated' => $unmarkedCountsGroup['isolated'] ?? 0,
                'inactive' => $unmarkedCountsGroup['inactive'] ?? 0,
                'free'     => $unmarkedCountsGroup['free'] ?? 0,
            ];

            $unmarkedQuery = clone $baseUnmarkedQuery;

            if ($unmarkedStatus && $unmarkedStatus !== 'all') {
                $unmarkedQuery->where('status', $unmarkedStatus);
            }

            if ($unmarkedSearch) {
                $unmarkedQuery->search($unmarkedSearch);
            }

            $unmarkedCustomers = $unmarkedQuery->latest('updated_at')->orderBy('id')
                ->paginate(15, ['*'], 'unmarked_page')
                ->withQueryString();
        }

        // Omit api_key and db_password because billingMap is serialized into page JSON.
        $billingInstances = BillingInstance::where('is_active', true)
            ->select(['id', 'name', 'tenant_code'])
            ->get();
        $billingMap = $billingInstances->keyBy('id');

        return view('maps.index', compact(
            'user',
            'markedCustomers',
            'totalCustomers',
            'markedCount',
            'unmarkedCount',
            'statusCounts',
            'unmarkedStatusCounts',
            'unmarkedCustomers',
            'billingInstances',
            'billingMap'
        ));
    }

    public function updateCoordinates(Request $request, string|int $id)
    {
        $user = Auth::user();
        if ($user->role === UserRole::Technician->value) {
            abort(403, 'Akses ditolak. Teknisi tidak memiliki izin untuk menandai atau mengubah titik koordinat GPS pelanggan.');
        }
        $request->validate([
            'latitude'  => ['required', 'numeric', 'decimal:0,20', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'decimal:0,20', 'between:-180,180'],
        ]);

        // 0,0 means "no location"; saving it would lock out the real one from billing.
        if (!GpsCoordinates::normalize($request->latitude, $request->longitude)) {
            throw ValidationException::withMessages(['latitude' => 'Titik koordinat tidak valid. Pilih lokasi pelanggan di peta.']);
        }

        $customer = Customer::findOrFail($id);
        // gps_verified_at keeps the next billing sync from overwriting this location.
        $customer->forceFill([
            'latitude'        => (string) $request->latitude,
            'longitude'       => (string) $request->longitude,
            'gps_verified_at' => now(),
        ])->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Koordinat pelanggan berhasil diperbarui.',
                'customer' => $customer,
            ]);
        }

        return back()->with('success', 'Koordinat GPS untuk pelanggan ' . $customer->name . ' (' . $customer->no_services . ') berhasil disimpan.');
    }
}
