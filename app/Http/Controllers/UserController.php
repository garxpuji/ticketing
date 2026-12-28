<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TechnicianGroup;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class UserController extends Controller implements HasMiddleware
{
    /**
     * Get the middleware that should be assigned to the controller (Laravel 11).
     */
    public static function middleware(): array
    {
        return [
            'admin',
        ];
    }

    public function index(Request $request)
    {
        $query = User::with('technicianGroup');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        if ($request->filled('technician_group_id')) {
            $query->where('technician_group_id', $request->technician_group_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $query->latest()->latest('id')->paginate(10)->withQueryString();

        $totalUsers = User::count();
        $adminCount = User::where('role', 'admin')->count();
        $operatorCount = User::where('role', 'operator')->count();
        $technicianCount = User::where('role', 'technician')->count();

        $technicianGroups = TechnicianGroup::where('is_active', true)->orderBy('name')->get();

        return view('users.index', compact(
            'users',
            'totalUsers',
            'adminCount',
            'operatorCount',
            'technicianCount',
            'technicianGroups'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'                => 'required|string|max:255',
            'email'               => 'required|email|unique:users,email',
            'phone'               => 'nullable|string|max:20|unique:users,phone',
            'role'                => 'required|in:admin,operator,technician',
            'technician_group_id' => 'nullable|exists:technician_groups,id',
            'password'            => 'required|string|min:8',
        ], ['phone.unique' => 'Nomor telepon sudah dipakai user lain.']);

        User::create([
            'name'                => $validated['name'],
            'email'               => $validated['email'],
            'phone'               => $validated['phone'] ?? null,
            'role'                => $validated['role'],
            'technician_group_id' => $validated['role'] === 'technician' ? ($validated['technician_group_id'] ?? null) : null,
            'password'            => Hash::make($validated['password']),
            'is_active'           => true,
        ]);

        return back()->with('success', 'User baru berhasil ditambahkan.');
    }

    public function update(Request $request, int|string $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name'                => 'required|string|max:255',
            'email'               => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'phone'               => ['nullable', 'string', 'max:20', Rule::unique('users')->ignore($user->id)],
            'role'                => 'required|in:admin,operator,technician',
            'technician_group_id' => 'nullable|exists:technician_groups,id',
            'is_active'           => 'required|boolean',
            'password'            => 'nullable|string|min:8',
        ], ['phone.unique' => 'Nomor telepon sudah dipakai user lain.']);

        // Prevent logged-in administrator from locking themselves out
        if ($user->id === Auth::id()) {
            if (!$validated['is_active']) {
                return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            }
            if ($validated['role'] !== 'admin') {
                return back()->with('error', 'Anda tidak dapat mengubah role Administrator pada akun Anda sendiri.');
            }
        }

        $updateData = [
            'name'                => $validated['name'],
            'email'               => $validated['email'],
            'phone'               => $validated['phone'] ?? null,
            'role'                => $validated['role'],
            'technician_group_id' => $validated['role'] === 'technician' ? ($validated['technician_group_id'] ?? null) : null,
            'is_active'           => $validated['is_active'],
        ];

        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        // Keep this session alive when admins change their own password; other sessions end.
        if ($user->id === Auth::id()) {
            Auth::setUser($user);
        }

        return back()->with('success', 'Data user berhasil diperbarui.');
    }

    public function destroy(int|string $id)
    {
        $user = User::findOrFail($id);
        
        // Prevent deleting self
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if (Ticket::where('assigned_technician_id', $user->id)->exists() || TicketTimeline::where('user_id', $user->id)->exists()) {
            return back()->with('error', "{$user->name} punya riwayat tiket, jadi akunnya tidak bisa dihapus. Ubah status akunnya menjadi Nonaktif supaya tidak bisa masuk lagi.");
        }

        $user->delete();

        return back()->with('success', 'User berhasil dihapus dari sistem.');
    }
}
