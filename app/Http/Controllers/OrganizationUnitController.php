<?php

namespace App\Http\Controllers;

use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrganizationUnitController extends Controller
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    public function index(Request $request)
    {
        $query = OrganizationUnit::with(['type', 'parent', 'head']);

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                  ->orWhere('code', 'ilike', "%{$search}%");
            });
        }

        // Type filter
        if ($request->filled('type_id')) {
            $query->where('type_id', $request->type_id);
        }

        // Parent filter
        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        // Status filter
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        $units = $query->orderBy('type_id')->orderBy('name')->paginate(10)->withQueryString();
        $types = OrganizationType::orderBy('level')->get();
        $parentUnits = OrganizationUnit::orderBy('name')->get();
        
        return view('organization-units.index', compact('units', 'types', 'parentUnits'));
    }

    public function create()
    {
        $types = OrganizationType::orderBy('level')->get();
        $parentUnits = OrganizationUnit::with('type')->active()->orderBy('name')->get();
        $users = User::orderBy('name')->get();
        
        return view('organization-units.create', compact('types', 'parentUnits', 'users'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:organization_units',
            'type_id' => 'required|exists:organization_types,id',
            'parent_id' => 'nullable|exists:organization_units,id',
            'head_id' => 'nullable|exists:users,id',
            'description' => 'nullable|string',
            'is_active' => 'boolean'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $unit = OrganizationUnit::create([
            'name' => $request->name,
            'code' => strtoupper($request->code),
            'type_id' => $request->type_id,
            'parent_id' => $request->parent_id,
            'head_id' => $request->head_id,
            'description' => $request->description,
            'is_active' => $request->has('is_active')
        ]);

        $unit->load(['type', 'parent', 'head']);
        $new = $this->snapshot($unit);

        $this->audit->log(
            event: 'organization_unit.created',
            category: 'organization',
            description: "Unit organisasi {$unit->code} dibuat",
            subject: $unit,
            old: [],
            new: $new,
            changedFields: array_keys($new),
            source: 'web',
        );

        return redirect()->route('organization-units.index')->with('success', 'Unit Organisasi berhasil dibuat!');
    }

    public function show(OrganizationUnit $organizationUnit)
    {
        $organizationUnit->load(['type', 'parent', 'head', 'members', 'children.type']);
        
        // Get available users (not in this unit)
        $availableUsers = User::whereNull('organization_unit_id')
            ->orWhere('organization_unit_id', '!=', $organizationUnit->id)
            ->orderBy('name')
            ->get();
        
        // Get all users for head selection
        $allUsers = User::orderBy('name')->get();
        
        return view('organization-units.show', compact('organizationUnit', 'availableUsers', 'allUsers'));
    }

    public function edit(OrganizationUnit $organizationUnit)
    {
        $types = OrganizationType::orderBy('level')->get();
        // Exclude self and descendants from parent options
        $excludeIds = $this->getDescendantIds($organizationUnit);
        $excludeIds[] = $organizationUnit->id;
        
        $parentUnits = OrganizationUnit::with('type')
            ->active()
            ->whereNotIn('id', $excludeIds)
            ->orderBy('name')
            ->get();
        $users = User::orderBy('name')->get();
        
        return view('organization-units.edit', compact('organizationUnit', 'types', 'parentUnits', 'users'));
    }

    public function update(Request $request, OrganizationUnit $organizationUnit)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:organization_units,code,' . $organizationUnit->id,
            'type_id' => 'required|exists:organization_types,id',
            'parent_id' => 'nullable|exists:organization_units,id',
            'head_id' => 'nullable|exists:users,id',
            'description' => 'nullable|string',
            'is_active' => 'boolean'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // Prevent setting self as parent
        if ($request->parent_id == $organizationUnit->id) {
            return redirect()->back()->with('error', 'Unit tidak bisa menjadi parent dari dirinya sendiri!')->withInput();
        }

        $organizationUnit->load(['type', 'parent', 'head']);
        $old = $this->snapshot($organizationUnit);

        $organizationUnit->update([
            'name' => $request->name,
            'code' => strtoupper($request->code),
            'type_id' => $request->type_id,
            'parent_id' => $request->parent_id,
            'head_id' => $request->head_id,
            'description' => $request->description,
            'is_active' => $request->has('is_active')
        ]);

        $organizationUnit->load(['type', 'parent', 'head']);
        $new = $this->snapshot($organizationUnit);

        $this->audit->log(
            event: 'organization_unit.updated',
            category: 'organization',
            description: "Unit organisasi {$organizationUnit->code} diperbarui",
            subject: $organizationUnit,
            old: $old,
            new: $new,
            source: 'web',
        );

        return redirect()->route('organization-units.index')->with('success', 'Unit Organisasi berhasil diperbarui!');
    }

    public function destroy(OrganizationUnit $organizationUnit)
    {
        // Check if unit has children
        if ($organizationUnit->children()->count() > 0) {
            return redirect()->route('organization-units.index')->with('error', 'Unit tidak dapat dihapus karena masih memiliki sub-unit!');
        }

        // Check if unit has members
        if ($organizationUnit->members()->count() > 0) {
            return redirect()->route('organization-units.index')->with('error', 'Unit tidak dapat dihapus karena masih memiliki anggota!');
        }

        $organizationUnit->load(['type', 'parent', 'head']);
        $old = $this->snapshot($organizationUnit);

        $organizationUnit->delete();

        $this->audit->log(
            event: 'organization_unit.deleted',
            category: 'organization',
            description: "Unit organisasi {$organizationUnit->code} dihapus",
            subject: $organizationUnit,
            old: $old,
            new: [],
            changedFields: array_keys($old),
            source: 'web',
        );

        return redirect()->route('organization-units.index')->with('success', 'Unit Organisasi berhasil dihapus!');
    }

    /**
     * Add a member to the organization unit
     */
    public function addMember(Request $request, OrganizationUnit $organizationUnit)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'User tidak valid!');
        }

        $user = User::find($request->user_id);
        $oldUnitId = $user->organization_unit_id;
        $user->update(['organization_unit_id' => $organizationUnit->id]);

        $this->audit->log(
            event: 'organization_unit.member_added',
            category: 'organization',
            description: "User {$user->name} ditambahkan ke unit {$organizationUnit->code}",
            subject: $organizationUnit,
            old: ['organization_unit_id' => $oldUnitId],
            new: ['organization_unit_id' => $organizationUnit->id, 'user_id' => $user->id, 'user_name' => $user->name],
            changedFields: ['organization_unit_id', 'user_id'],
            metadata: ['user_id' => $user->id, 'unit_id' => $organizationUnit->id, 'unit_code' => $organizationUnit->code],
            source: 'web',
        );

        return redirect()->route('organization-units.show', $organizationUnit)
            ->with('success', "User {$user->name} berhasil ditambahkan ke unit!");
    }

    /**
     * Remove a member from the organization unit
     */
    public function removeMember(OrganizationUnit $organizationUnit, User $user)
    {
        // Don't allow removing the head
        if ($organizationUnit->head_id == $user->id) {
            return redirect()->route('organization-units.show', $organizationUnit)
                ->with('error', 'Tidak dapat menghapus kepala unit. Ganti kepala unit terlebih dahulu!');
        }

        $user->update(['organization_unit_id' => null]);

        $this->audit->log(
            event: 'organization_unit.member_removed',
            category: 'organization',
            description: "User {$user->name} dihapus dari unit {$organizationUnit->code}",
            subject: $organizationUnit,
            old: ['organization_unit_id' => $organizationUnit->id, 'user_id' => $user->id, 'user_name' => $user->name],
            new: ['organization_unit_id' => null],
            changedFields: ['organization_unit_id', 'user_id'],
            metadata: ['user_id' => $user->id, 'unit_id' => $organizationUnit->id, 'unit_code' => $organizationUnit->code],
            source: 'web',
        );

        return redirect()->route('organization-units.show', $organizationUnit)
            ->with('success', "User {$user->name} berhasil dihapus dari unit!");
    }

    /**
     * Update the head of the organization unit
     */
    public function updateHead(Request $request, OrganizationUnit $organizationUnit)
    {
        $validator = Validator::make($request->all(), [
            'head_id' => 'nullable|exists:users,id'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'User tidak valid!');
        }

        $oldHead = $organizationUnit->head_id ? User::find($organizationUnit->head_id) : null;
        $organizationUnit->update(['head_id' => $request->head_id]);

        $newHead = $request->head_id ? User::find($request->head_id) : null;
        $headName = $newHead ? $newHead->name : 'Tidak ada';

        $this->audit->log(
            event: 'organization_unit.head_changed',
            category: 'organization',
            description: "Kepala unit {$organizationUnit->code} diubah menjadi {$headName}",
            subject: $organizationUnit,
            old: ['head_id' => $oldHead?->id, 'head_name' => $oldHead?->name],
            new: ['head_id' => $newHead?->id, 'head_name' => $newHead?->name],
            changedFields: ['head_id'],
            metadata: ['unit_id' => $organizationUnit->id, 'unit_code' => $organizationUnit->code],
            source: 'web',
        );

        return redirect()->route('organization-units.show', $organizationUnit)
            ->with('success', "Kepala unit berhasil diubah menjadi: {$headName}");
    }

    protected function snapshot(OrganizationUnit $unit): array
    {
        return [
            'name' => $unit->name,
            'code' => $unit->code,
            'type_id' => $unit->type_id,
            'type' => $unit->type?->name,
            'parent_id' => $unit->parent_id,
            'parent' => $unit->parent?->code,
            'head_id' => $unit->head_id,
            'head' => $unit->head?->name,
            'description' => $unit->description,
            'is_active' => (bool) $unit->is_active,
        ];
    }

    /**
     * Get all descendant IDs recursively
     */
    private function getDescendantIds(OrganizationUnit $unit): array
    {
        $ids = [];
        foreach ($unit->children as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $this->getDescendantIds($child));
        }
        return $ids;
    }
}

