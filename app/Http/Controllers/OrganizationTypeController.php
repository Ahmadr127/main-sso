<?php

namespace App\Http\Controllers;

use App\Models\OrganizationType;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrganizationTypeController extends Controller
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    public function index(Request $request)
    {
        $query = OrganizationType::query();

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('display_name', 'like', "%{$search}%");
            });
        }

        $types = $query->orderBy('level')->paginate(10)->withQueryString();

        return view('organization-types.index', compact('types'));
    }

    public function create()
    {
        return view('organization-types.create');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:organization_types',
            'display_name' => 'required|string|max:255',
            'level' => 'required|integer|min:1',
            'description' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $type = OrganizationType::create([
            'name' => $request->name,
            'display_name' => $request->display_name,
            'level' => $request->level,
            'description' => $request->description
        ]);

        $new = $this->snapshot($type);

        $this->audit->log(
            event: 'organization_type.created',
            category: 'organization',
            description: "Tipe organisasi {$type->name} dibuat",
            subject: $type,
            old: [],
            new: $new,
            changedFields: array_keys($new),
            source: 'web',
        );

        return redirect()->route('organization-types.index')->with('success', 'Tipe Organisasi berhasil dibuat!');
    }

    public function edit(OrganizationType $organizationType)
    {
        return view('organization-types.edit', compact('organizationType'));
    }

    public function update(Request $request, OrganizationType $organizationType)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:organization_types,name,' . $organizationType->id,
            'display_name' => 'required|string|max:255',
            'level' => 'required|integer|min:1',
            'description' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $old = $this->snapshot($organizationType);

        $organizationType->update([
            'name' => $request->name,
            'display_name' => $request->display_name,
            'level' => $request->level,
            'description' => $request->description
        ]);

        $new = $this->snapshot($organizationType);

        $this->audit->log(
            event: 'organization_type.updated',
            category: 'organization',
            description: "Tipe organisasi {$organizationType->name} diperbarui",
            subject: $organizationType,
            old: $old,
            new: $new,
            source: 'web',
        );

        return redirect()->route('organization-types.index')->with('success', 'Tipe Organisasi berhasil diperbarui!');
    }

    public function destroy(OrganizationType $organizationType)
    {
        // Check if type is used by any organization unit
        if ($organizationType->organizationUnits()->count() > 0) {
            return redirect()->route('organization-types.index')->with('error', 'Tipe organisasi tidak dapat dihapus karena masih digunakan!');
        }

        $old = $this->snapshot($organizationType);

        $organizationType->delete();

        $this->audit->log(
            event: 'organization_type.deleted',
            category: 'organization',
            description: "Tipe organisasi {$organizationType->name} dihapus",
            subject: $organizationType,
            old: $old,
            new: [],
            changedFields: array_keys($old),
            source: 'web',
        );

        return redirect()->route('organization-types.index')->with('success', 'Tipe Organisasi berhasil dihapus!');
    }

    protected function snapshot(OrganizationType $type): array
    {
        return [
            'name' => $type->name,
            'display_name' => $type->display_name,
            'level' => $type->level,
            'description' => $type->description,
        ];
    }
}
