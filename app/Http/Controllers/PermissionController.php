<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PermissionController extends Controller
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    public function index(Request $request)
    {
        $query = Permission::with('roles');

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('display_name', 'like', "%{$search}%");
            });
        }

        // Date range filter
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to);
        }

        $permissions = $query->latest()->paginate(10)->withQueryString();

        return view('permissions.index', compact('permissions'));
    }

    public function create()
    {
        return view('permissions.create');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:permissions',
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $permission = Permission::create([
            'name' => $request->name,
            'display_name' => $request->display_name,
            'description' => $request->description
        ]);

        $new = $this->snapshot($permission);

        $this->audit->log(
            event: 'permission.created',
            category: 'access_control',
            description: "Permission {$permission->name} dibuat",
            subject: $permission,
            old: [],
            new: $new,
            changedFields: array_keys($new),
            source: 'web',
        );

        return redirect()->route('permissions.index')->with('success', 'Permission berhasil dibuat!');
    }

    public function edit(Permission $permission)
    {
        return view('permissions.edit', compact('permission'));
    }

    public function update(Request $request, Permission $permission)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:permissions,name,' . $permission->id,
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $old = $this->snapshot($permission);

        $permission->update([
            'name' => $request->name,
            'display_name' => $request->display_name,
            'description' => $request->description
        ]);

        $new = $this->snapshot($permission);

        $this->audit->log(
            event: 'permission.updated',
            category: 'access_control',
            description: "Permission {$permission->name} diperbarui",
            subject: $permission,
            old: $old,
            new: $new,
            source: 'web',
        );

        return redirect()->route('permissions.index')->with('success', 'Permission berhasil diperbarui!');
    }

    public function destroy(Permission $permission)
    {
        $old = $this->snapshot($permission);

        $permission->delete();

        $this->audit->log(
            event: 'permission.deleted',
            category: 'access_control',
            description: "Permission {$permission->name} dihapus",
            subject: $permission,
            old: $old,
            new: [],
            changedFields: array_keys($old),
            source: 'web',
        );

        return redirect()->route('permissions.index')->with('success', 'Permission berhasil dihapus!');
    }

    protected function snapshot(Permission $permission): array
    {
        return [
            'name' => $permission->name,
            'display_name' => $permission->display_name,
            'description' => $permission->description,
        ];
    }
}
