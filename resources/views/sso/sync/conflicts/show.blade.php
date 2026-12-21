@extends('layouts.app')

@section('title', 'Detail Konflik Sinkronisasi')

@section('content')
@php
    $fieldLabels = [
        'name' => 'Nama',
        'nik' => 'NIK',
        'username' => 'Username',
        'email' => 'Email',
        'password' => 'Password (hash)',
        'organization_unit' => 'Unit Organisasi',
    ];
    $statusLabels = [
        'open' => ['Terbuka', 'bg-red-100 text-red-700'],
        'resolved_server' => ['Selesai — Data SSO', 'bg-teal-100 text-teal-700'],
        'resolved_client' => ['Selesai — Data Client', 'bg-blue-100 text-blue-700'],
        'ignored' => ['Diabaikan', 'bg-gray-200 text-gray-700'],
    ];
    [$statusLabel, $statusClass] = $statusLabels[$conflict->status] ?? [$conflict->status, 'bg-gray-100 text-gray-700'];
    $fmt = function ($value, $field = null) {
        if ($value === null || $value === '') return '—';
        if ($field === 'password' && is_string($value)) {
            // Hash kredensial tidak ditampilkan; cukup tandai ada/tidak.
            return '•••••••• (hash bcrypt, '.strlen($value).' karakter)';
        }
        if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return (string) $value;
    };
    $opLabels = [
        'update' => 'Update (client mengubah data)',
        'delete' => 'Delete (client menghapus data)',
        'create' => 'Create',
    ];
@endphp
<div class="max-w-5xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Konflik #{{ $conflict->id }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('sso.sync.conflicts.index', ['status' => 'all']) }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">
                <i class="fas fa-arrow-left mr-2"></i> Daftar Konflik
            </a>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <div class="flex items-center gap-2 flex-wrap mb-4">
            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
            <span class="font-mono text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-700">{{ $conflict->operation }}</span>
        </div>
        <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Client</dt>
                <dd class="text-gray-800 mt-0.5">
                    {{ $conflict->client?->name ?? '(client dihapus)' }}
                    <div class="font-mono text-xs text-gray-500">{{ $conflict->client_id }}</div>
                </dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">User</dt>
                <dd class="text-gray-800 mt-0.5">
                    @if($conflict->user)
                        {{ $conflict->user->name }} (#{{ $conflict->user->id }})
                        <div class="text-xs text-gray-500">{{ $conflict->user->email }} · {{ $conflict->user->role?->name ?? 'tanpa role' }}</div>
                        @if(auth()->user()->hasPermission('view_user_history'))
                            <a href="{{ route('users.history', $conflict->user_id) }}" class="text-xs text-teal-700 hover:underline">Lihat riwayat user</a>
                        @endif
                        @if($conflict->user->trashed())
                            <span class="ml-1 inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Terhapus</span>
                        @endif
                    @else
                        User #{{ $conflict->user_id ?? '—' }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Operasi</dt>
                <dd class="text-gray-800 mt-0.5">{{ $opLabels[$conflict->operation] ?? $conflict->operation }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Versi Dasar (Client) / Versi Server</dt>
                <dd class="text-gray-800 mt-0.5">{{ $conflict->base_version ?? '—' }} → {{ $conflict->server_version }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Dibuat</dt>
                <dd class="text-gray-800 mt-0.5">{{ $conflict->created_at?->format('d M Y H:i:s') }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Idempotency Key</dt>
                <dd class="font-mono text-xs text-gray-600 mt-0.5">{{ $conflict->idempotency_key ?? '—' }}</dd>
            </div>
        </dl>
    </div>

    {{-- Perbandingan field --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="font-semibold text-gray-900"><i class="fas fa-code-compare text-gray-500 mr-2"></i>Perbandingan Field</h2>
            <p class="text-xs text-gray-500 mt-1">Nilai server ditampilkan berdasarkan kondisi user saat ini di SSO.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Field</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nilai Dasar (Client)</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nilai Server Saat Ini</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Usulan Client</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($rows as $row)
                    <tr class="align-top">
                        <td class="px-4 py-3 font-medium text-gray-700">{{ $fieldLabels[$row['field']] ?? ucfirst(str_replace('_', ' ', $row['field'])) }}</td>
                        <td class="px-4 py-3 text-gray-600 break-words">{{ $fmt($row['base'], $row['field']) }}</td>
                        <td class="px-4 py-3 text-gray-900 font-semibold break-words">{{ $fmt($row['server'], $row['field']) }}</td>
                        <td class="px-4 py-3 text-blue-800 break-words">{{ $fmt($row['client'], $row['field']) }}</td>
                        <td class="px-4 py-3">
                            @if($row['conflicting'])
                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Bentrok</span>
                            @else
                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-teal-100 text-teal-700">Sama</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($conflict->isOpen())
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6" x-data="{ note: '' }">
        <h2 class="font-semibold text-gray-900 mb-2"><i class="fas fa-scale-balanced text-gray-500 mr-2"></i>Penyelesaian Konflik</h2>
        <div class="text-sm text-gray-600 space-y-1 mb-4">
            <p><strong>Gunakan Data SSO</strong> — pertahankan data server; client akan menarik ulang snapshot dengan <code class="bg-gray-100 px-1 rounded">sync_version</code> baru.</p>
            <p><strong>Gunakan Data Client</strong> — terapkan usulan client ke data SSO (validasi role/unit/identitas tetap dijalankan); client menarik snapshot hasilnya.</p>
        </div>
        <form action="{{ route('sso.sync.conflicts.resolve', $conflict) }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="note" class="block text-sm font-medium text-gray-700 mb-1">Catatan resolusi (opsional)</label>
                <textarea id="note" name="note" rows="2" maxlength="500" x-model="note"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"
                          placeholder="mis. data client sudah diverifikasi dengan HR"></textarea>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" name="resolution" value="use_server"
                        onclick="return confirm('Gunakan Data SSO? Perubahan client pada field bentrok akan diabaikan.')"
                        class="inline-flex items-center px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-lg">
                    <i class="fas fa-server mr-2"></i> Gunakan Data SSO
                </button>
                <button type="submit" name="resolution" value="use_client"
                        onclick="return confirm('Gunakan Data Client? Perubahan client akan diterapkan ke data SSO.')"
                        class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg">
                    <i class="fas fa-laptop mr-2"></i> Gunakan Data Client
                </button>
            </div>
        </form>
    </div>
    @else
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 text-sm">
        <h2 class="font-semibold text-gray-900 mb-3"><i class="fas fa-check-circle text-teal-600 mr-2"></i>Resolusi</h2>
        <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-2">
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Status</dt>
                <dd class="text-gray-800">{{ $statusLabel }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold uppercase text-gray-500">Diselesaikan Oleh</dt>
                <dd class="text-gray-800">{{ $conflict->resolver?->name ?? 'system' }} · {{ $conflict->resolved_at?->format('d M Y H:i') }}</dd>
            </div>
            <div class="md:col-span-2">
                <dt class="text-xs font-semibold uppercase text-gray-500">Catatan</dt>
                <dd class="text-gray-800">{{ $conflict->resolution_note ?: '—' }}</dd>
            </div>
        </dl>
    </div>
    @endif
</div>
@endsection
