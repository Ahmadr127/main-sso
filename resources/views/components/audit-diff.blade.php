@props([
    'old' => [],
    'new' => [],
    'changedFields' => null,
    'labels' => [],
])

@php
    $oldValues = is_array($old) ? $old : [];
    $newValues = is_array($new) ? $new : [];
    $explicitChanged = is_array($changedFields) ? $changedFields : [];

    $labelMap = array_merge([
        'name' => 'Nama',
        'nik' => 'NIK',
        'username' => 'Username',
        'email' => 'Email',
        'role' => 'Role',
        'role_id' => 'Role',
        'organization_unit' => 'Unit Organisasi',
        'organization_unit_id' => 'Unit Organisasi',
        'password' => 'Password',
        'status' => 'Status',
        'deleted_at' => 'Dihapus Pada',
        'permissions' => 'Permissions',
        'display_name' => 'Nama Tampilan',
        'description' => 'Deskripsi',
        'level' => 'Level',
        'code' => 'Kode',
        'type' => 'Tipe',
        'type_id' => 'Tipe',
        'parent' => 'Induk',
        'parent_id' => 'Induk',
        'head' => 'Kepala Unit',
        'head_id' => 'Kepala Unit',
        'head_name' => 'Kepala Unit',
        'user_id' => 'User',
        'user_name' => 'User',
        'is_active' => 'Aktif',
        'redirect_uris' => 'Redirect URI',
        'grant_types' => 'Grant Types',
        'confidential' => 'Confidential',
        'imported' => 'Berhasil',
        'failed' => 'Gagal',
        'kid' => 'KID',
        'fingerprint' => 'Fingerprint',
        'old_kid' => 'KID Lama',
        'new_kid' => 'KID Baru',
        'key_length' => 'Panjang Key',
        'algorithm' => 'Algoritma',
        'reason' => 'Alasan',
        'sync_version' => 'Sync Version',
        'updated_at' => 'Diperbarui Pada',
        'resolution' => 'Resolusi',
        'operation' => 'Operasi',
        'conflicting_fields' => 'Field Bentrok',
        'base_version' => 'Versi Dasar',
        'server_version' => 'Versi Server',
        'actor_type' => 'Tipe Pelaku',
        'actor_label' => 'Pelaku',
        'revoke_reason' => 'Alasan Pencabutan',
        'revoked_at' => 'Dicabut Pada',
        'revoked_by' => 'Dicabut Oleh',
        'created_by' => 'Dibuat Oleh',
        'activated_at' => 'Diaktifkan Pada',
        'retired_at' => 'Dipensiunkan Pada',
        'source' => 'Sumber',
    ], $labels);

    $fields = array_values(array_unique(array_merge(
        array_keys($oldValues),
        array_keys($newValues),
        $explicitChanged
    )));

    $isSensitive = function (string $field): bool {
        $lower = strtolower($field);
        return str_contains($lower, 'password')
            || str_contains($lower, 'secret')
            || str_contains($lower, 'token')
            || str_contains($lower, 'private_key');
    };

    $formatValue = function ($value) {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if (is_array($value)) {
            if (array_is_list($value) && collect($value)->every(fn ($v) => is_scalar($v) || $v === null)) {
                return $value ? implode(', ', array_map(fn ($v) => $v === null ? '—' : (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (string) $v), $value)) : '—';
            }
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return (string) $value;
    };

    $rows = [];
    foreach ($fields as $field) {
        $before = array_key_exists($field, $oldValues) ? $oldValues[$field] : null;
        $after = array_key_exists($field, $newValues) ? $newValues[$field] : null;
        $sensitive = $isSensitive((string) $field);

        $differ = $sensitive
            ? ($before !== $after)
            : json_encode($before) !== json_encode($after);

        if (! $differ && ! in_array($field, $explicitChanged, true)) {
            continue;
        }
        if (! $differ && ! $sensitive && array_key_exists($field, $oldValues) && array_key_exists($field, $newValues)) {
            continue;
        }

        if ($sensitive) {
            $beforeDisplay = ($before === null && $after === null) ? '•••• (diubah)' : ($before !== null ? '•••• (disamarkan)' : '—');
            $afterDisplay = ($before === null && $after === null) ? '•••• (diubah)' : ($after !== null ? '•••• (disamarkan)' : '—');
        } else {
            $beforeDisplay = $formatValue($before);
            $afterDisplay = $formatValue($after);
        }

        $rows[] = [
            'field' => $field,
            'label' => $labelMap[$field] ?? ucfirst(str_replace('_', ' ', (string) $field)),
            'before' => $beforeDisplay,
            'after' => $afterDisplay,
        ];
    }
@endphp

@if(empty($rows))
    <p class="text-sm text-gray-500 italic">Tidak ada detail perubahan field.</p>
@else
<div class="overflow-x-auto border border-gray-200 rounded-lg">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-1/4">Field</th>
                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-3/8">Sebelum</th>
                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-3/8">Sesudah</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
            @foreach($rows as $row)
            <tr>
                <td class="px-4 py-2 font-medium text-gray-700 align-top">{{ $row['label'] }}</td>
                <td class="px-4 py-2 align-top text-red-700 bg-red-50/50 break-words">{{ $row['before'] }}</td>
                <td class="px-4 py-2 align-top text-green-700 bg-green-50/50 break-words">{{ $row['after'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
