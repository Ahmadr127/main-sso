@extends('layouts.app')

@section('title', 'Sinkronisasi User')

@section('content')
<div class="max-w-7xl mx-auto space-y-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-gradient-to-r from-teal-600 to-teal-700 px-6 py-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-white"><i class="fas fa-arrows-rotate mr-2"></i>Klien Sinkronisasi</h1>
                <p class="text-teal-100 text-sm mt-1">Atur client yang boleh membaca dan mengubah data user lewat Sync API</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('sso.sync.conflicts.index') }}" class="inline-flex items-center px-4 py-2 bg-teal-500/40 text-white text-sm font-semibold rounded-lg hover:bg-teal-500/60 border border-teal-400">
                    <i class="fas fa-triangle-exclamation mr-2"></i> Konflik
                    @if(array_sum($openConflicts->all()) > 0)
                        <span class="ml-2 px-1.5 py-0.5 rounded-full bg-red-500 text-white text-xs">{{ array_sum($openConflicts->all()) }}</span>
                    @endif
                </a>
                <a href="{{ route('sso.integration-guide') }}" class="inline-flex items-center px-4 py-2 bg-white text-teal-700 text-sm font-semibold rounded-lg hover:bg-teal-50">
                    <i class="fas fa-book mr-2"></i> Panduan Sinkronisasi
                </a>
            </div>
        </div>

        <div class="p-6">
            @if($clients->isEmpty())
                <div class="text-center py-12 text-gray-400">
                    <i class="fas fa-plug text-4xl mb-3"></i>
                    <p>Belum ada SSO client terdaftar.</p>
                </div>
            @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Client</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status Sync</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Izin</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Terakhir Terlihat</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Konflik Terbuka</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($clients as $client)
                        @php
                            $setting = $settings->get($client->id);
                            $enabled = (bool) ($setting?->sync_enabled ?? false);
                            $conflictsCount = (int) ($openConflicts[$client->id] ?? 0);
                            $canSync = $client->confidential() && ! $client->revoked;
                        @endphp
                        <tr class="hover:bg-gray-50 align-top" x-data="{ open: false }">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-900">{{ $client->name }}</div>
                                <code class="text-xs text-gray-500">{{ $client->id }}</code>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    @if($client->revoked)
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Dicabut</span>
                                    @else
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-teal-100 text-teal-700">Client Aktif</span>
                                    @endif
                                    @if(! $client->confidential())
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">Non-confidential</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if($enabled)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-teal-100 text-teal-700">
                                        <i class="fas fa-check-circle mr-1"></i> Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-700">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php $labels = $setting?->permissionLabels() ?? []; @endphp
                                @if(empty($labels))
                                    <span class="text-gray-400 text-xs">—</span>
                                @else
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($labels as $label)
                                            <span class="inline-flex px-2 py-0.5 rounded text-xs font-semibold bg-blue-100 text-blue-700">{{ $label }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600 text-xs">
                                {{ $setting?->last_seen_at?->format('d M Y H:i') ?? 'Belum pernah' }}
                            </td>
                            <td class="px-4 py-3">
                                @if($conflictsCount > 0)
                                    <a href="{{ route('sso.sync.conflicts.index', ['client_id' => $client->id, 'status' => 'open']) }}"
                                       class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700 hover:bg-red-200">
                                        {{ $conflictsCount }} konflik
                                    </a>
                                @else
                                    <span class="text-gray-400 text-xs">0</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" @click="open = true"
                                        class="inline-flex items-center px-3 py-1.5 text-xs font-semibold bg-teal-50 hover:bg-teal-100 text-teal-700 rounded-lg">
                                    <i class="fas fa-gear mr-1"></i> Atur
                                </button>

                                {{-- Modal Atur --}}
                                <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 text-left">
                                    <div class="bg-white rounded-xl shadow-xl max-w-lg w-full p-6" @click.away="open = false">
                                        <h3 class="text-lg font-bold text-gray-900">Atur Sinkronisasi: {{ $client->name }}</h3>
                                        <p class="text-xs text-gray-500 mt-1 font-mono">{{ $client->id }}</p>

                                        @if(! $canSync)
                                        <div class="mt-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg p-3">
                                            Sinkronisasi membutuhkan client confidential (memiliki client secret) dan tidak dicabut.
                                        </div>
                                        @endif

                                        <form action="{{ route('sso.sync.clients.update', $client->id) }}" method="POST" class="mt-4 space-y-4">
                                            @csrf
                                            @method('PUT')

                                            <input type="hidden" name="sync_enabled" value="0">
                                            <label class="flex items-start gap-3 p-3 border border-gray-200 rounded-lg">
                                                <input type="checkbox" name="sync_enabled" value="1" class="mt-1" @checked($enabled) @disabled(! $canSync)>
                                                <span>
                                                    <span class="block font-semibold text-gray-800 text-sm">Aktifkan Sinkronisasi</span>
                                                    <span class="block text-xs text-gray-500">Menambahkan grant <code class="bg-gray-100 px-1 rounded">client_credentials</code> pada client. Menonaktifkan akan mencabut token client_credentials yang beredar.</span>
                                                </span>
                                            </label>

                                            <div>
                                                <div class="text-sm font-semibold text-gray-800 mb-2">Izin Operasi</div>
                                                <div class="space-y-2">
                                                    <input type="hidden" name="can_create_users" value="0">
                                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                                        <input type="checkbox" name="can_create_users" value="1" @checked($setting?->can_create_users)>
                                                        Buat user baru saat reconcile
                                                    </label>
                                                    <input type="hidden" name="can_update_users" value="0">
                                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                                        <input type="checkbox" name="can_update_users" value="1" @checked($setting?->can_update_users)>
                                                        Ubah user saat reconcile
                                                    </label>
                                                    <input type="hidden" name="can_delete_users" value="0">
                                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                                        <input type="checkbox" name="can_delete_users" value="1" @checked($setting?->can_delete_users)>
                                                        Hapus/nonaktifkan user saat reconcile
                                                    </label>
                                                    <input type="hidden" name="can_reset_passwords" value="0">
                                                    <label class="flex items-start gap-2 text-sm text-gray-700">
                                                        <input type="checkbox" name="can_reset_passwords" value="1" class="mt-1" @checked($setting?->can_reset_passwords)>
                                                        <span>
                                                            Reset password user lain (tanpa password lama)
                                                            <span class="block text-xs text-gray-500">Dipakai admin client saat membuat akun baru. Endpoint: <code class="bg-gray-100 px-1 rounded">POST /api/sync/password/reset</code>.</span>
                                                        </span>
                                                    </label>
                                                </div>
                                                <p class="text-xs text-gray-500 mt-2">Endpoint sinkronisasi: <code class="bg-gray-100 px-1 rounded">POST /api/sync/reconcile</code> (push + pull dalam satu panggilan).</p>
                                            </div>

                                            <div class="flex justify-end gap-2">
                                                <button type="button" @click="open = false" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg text-sm font-semibold">Batal</button>
                                                <button type="submit" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-lg text-sm font-semibold">Simpan</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>

    <div class="bg-blue-50 border border-blue-200 rounded-xl p-5 text-sm text-blue-800">
        <p class="font-semibold mb-1"><i class="fas fa-circle-info mr-2"></i>Catatan Keamanan</p>
        <ul class="list-disc list-inside space-y-1 text-blue-700">
            <li>Client hanya bisa mengakses Sync API memakai Bearer token dari grant <code class="bg-blue-100 px-1 rounded">client_credentials</code>.</li>
            <li>Password user tidak pernah disinkronkan. Perubahan pada field yang sama dari server dan client dicatat sebagai konflik untuk diselesaikan admin.</li>
            <li>Panduan integrasi lengkap tersedia di <code class="bg-blue-100 px-1 rounded">docs/sync-integration-guide.md</code>.</li>
        </ul>
    </div>
</div>
@endsection
