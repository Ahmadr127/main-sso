<?php

namespace App\Observers;

use App\Models\OrganizationUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;

class UserObserver
{
    public function __construct(protected AuditLogger $audit)
    {
    }

    /**
     * Naikkan sync_version setiap field tersinkron berubah (semua jalur:
     * form web, import, API, sync, restore, soft delete).
     */
    public function updating(User $user): void
    {
        $dirtySynced = false;

        foreach ([...User::SYNCED_FIELDS, 'deleted_at'] as $field) {
            if ($user->isDirty($field)) {
                $dirtySynced = true;
                break;
            }
        }

        if ($dirtySynced && ! $user->isDirty('sync_version')) {
            $user->sync_version = ((int) ($user->sync_version ?? 1)) + 1;
        }
    }

    public function created(User $user): void
    {
        $new = $this->normalizedValues($user);

        $this->audit->log(
            event: 'user.created',
            category: 'user',
            description: "User {$user->name} dibuat",
            subject: $user,
            old: [],
            new: $new,
            changedFields: array_keys($new),
            metadata: ['password_changed' => true],
        );
    }

    public function updated(User $user): void
    {
        $changes = $user->getChanges();
        unset($changes['updated_at'], $changes['sync_version'], $changes['deleted_at']);

        $oldSnapshot = $this->normalizedValues($user, $user->getOriginal());
        $newSnapshot = $this->normalizedValues($user);

        $changedFields = [];
        $metadata = [];

        // `role_id` tetap diaudit walau TIDAK tersinkron (tidak menaikkan sync_version):
        // perubahan role adalah peristiwa keamanan yang wajib tercatat.
        $audited = [...User::SYNCED_FIELDS, 'role_id'];

        foreach (array_keys($changes) as $field) {
            if ($field === 'password') {
                $changedFields[] = 'password';
                $metadata['password_changed'] = true;
            } elseif (in_array($field, $audited, true)) {
                $changedFields[] = $field;

                if ($field === 'role_id') {
                    $changedFields[] = 'role';
                } elseif ($field === 'organization_unit_id') {
                    $changedFields[] = 'organization_unit';
                }
            }
        }

        $changedFields = array_values(array_unique($changedFields));

        if (empty($changedFields)) {
            return;
        }

        $this->audit->log(
            event: 'user.updated',
            category: 'user',
            description: "User {$user->name} diperbarui",
            subject: $user,
            old: $oldSnapshot,
            new: $newSnapshot,
            changedFields: $changedFields,
            metadata: $metadata,
        );
    }

    public function deleted(User $user): void
    {
        $this->audit->log(
            event: 'user.deleted',
            category: 'user',
            description: "User {$user->name} dihapus (soft delete)",
            subject: $user,
            old: ['status' => 'active'],
            new: [
                'status' => 'deleted',
                'deleted_at' => $user->deleted_at?->toIso8601String(),
            ],
            changedFields: ['status', 'deleted_at'],
        );
    }

    public function restored(User $user): void
    {
        $this->audit->log(
            event: 'user.restored',
            category: 'user',
            description: "User {$user->name} dipulihkan",
            subject: $user,
            old: ['status' => 'deleted'],
            new: ['status' => 'active'],
            changedFields: ['status'],
        );
    }

    /**
     * Snapshot nilai field user yang dinormalisasi (role & unit ditampilkan
     * sebagai nama/kode, bukan sekadar id).
     *
     * @param  array<string, mixed>|null  $source
     * @return array<string, mixed>
     */
    public function normalizedValues(User $user, ?array $source = null): array
    {
        $attributes = $source ?? $user->getAttributes();

        $roleId = $attributes['role_id'] ?? null;
        $unitId = $attributes['organization_unit_id'] ?? null;

        $roleName = $roleId ? Role::find($roleId)?->name : null;
        $unitCode = $unitId ? OrganizationUnit::find($unitId)?->code : null;

        return [
            'name' => $attributes['name'] ?? null,
            'nik' => $attributes['nik'] ?? null,
            'username' => $attributes['username'] ?? null,
            'email' => $attributes['email'] ?? null,
            'role_id' => $roleId,
            'role' => $roleName,
            'organization_unit_id' => $unitId,
            'organization_unit' => $unitCode,
        ];
    }
}
