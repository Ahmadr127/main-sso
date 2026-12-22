<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\TokenRevoker;
use App\Services\Sync\UserSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with('role');

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($search).'%'])
                    ->orWhereRaw('LOWER(username) LIKE ?', ['%'.strtolower($search).'%'])
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%'.strtolower($search).'%'])
                    ->orWhereRaw('LOWER(nik) LIKE ?', ['%'.strtolower($search).'%']);
            });
        }

        // Date range filter
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to);
        }

        if ($request->filled('role_id')) {
            $query->where('role_id', $request->role_id);
        }

        $users = $query->latest()->paginate(10)->withQueryString();
        $roles = Role::all();

        return view('users.index', compact('users', 'roles'));
    }

    public function create()
    {
        $roles = Role::all();

        return view('users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        // User yang pernah dihapus (soft delete) tidak boleh gagal validasi
        // "username/email/nik has already been taken" saat dibuat ulang:
        // akun lama tersebut dipulihkan (restore) dan datanya diperbarui dari form.
        $trashedUser = null;
        if ($request->filled('username')) {
            $trashedUser = User::onlyTrashed()->where('username', $request->username)->first();
        }
        if (! $trashedUser && $request->filled('email')) {
            $trashedUser = User::onlyTrashed()->where('email', $request->email)->first();
        }
        if (! $trashedUser && $request->filled('nik')) {
            $trashedUser = User::onlyTrashed()->where('nik', $request->nik)->first();
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'nik' => ['nullable', 'string', 'max:50', Rule::unique('users', 'nik')->ignore($trashedUser?->id)],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')->ignore($trashedUser?->id)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($trashedUser?->id)],
            'password' => 'required|string|min:6|confirmed',
            'role_id' => 'required|exists:roles,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $data = [
            'name' => $request->name,
            'nik' => $request->nik,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $request->role_id,
        ];

        if ($trashedUser) {
            $trashedUser->restore();
            $trashedUser->update($data);

            return redirect()->route('users.index')->with('success', 'User yang sebelumnya dihapus telah dipulihkan dan diperbarui!');
        }

        User::create($data);

        return redirect()->route('users.index')->with('success', 'User berhasil dibuat!');
    }

    public function edit(User $user)
    {
        $roles = Role::all();

        return view('users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'nik' => 'nullable|string|max:50|unique:users,nik,'.$user->id,
            'username' => 'required|string|max:255|unique:users,username,'.$user->id,
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:6|confirmed',
            'role_id' => 'required|exists:roles,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $data = [
            'name' => $request->name,
            'nik' => $request->nik,
            'username' => $request->username,
            'email' => $request->email,
            'role_id' => $request->role_id,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        return redirect()->route('users.index')->with('success', 'User berhasil diperbarui!');
    }

    public function destroy(User $user)
    {
        // Mencegah user menghapus dirinya sendiri
        if ($user->id === auth()->id()) {
            return redirect()->route('users.index')->with('error', 'Tidak dapat menghapus akun sendiri!');
        }

        DB::transaction(function () use ($user) {
            $user->delete();
            app(TokenRevoker::class)->revokeForUser($user->id);
        });

        return redirect()->route('users.index')->with('success', 'User berhasil dihapus!');
    }

    /**
     * Riwayat perubahan user (tampilan terfilter dari audit_logs).
     */
    public function history(Request $request, int $user)
    {
        $user = User::withTrashed()->with(['role', 'organizationUnit'])->findOrFail($user);

        $query = AuditLog::query()
            ->where('subject_type', 'user')
            ->where('subject_id', (string) $user->id)
            ->whereIn('event', UserSyncService::HISTORY_EVENTS);

        if ($request->filled('event')) {
            $query->where('event', $request->event);
        }

        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from.' 00:00:00');
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to.' 23:59:59');
        }

        $logs = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();

        $events = UserSyncService::HISTORY_EVENTS;
        $sources = ['web', 'api', 'sync', 'import', 'cli', 'system'];

        return view('users.history', compact('user', 'logs', 'events', 'sources'));
    }
}
