@extends('layouts.app')

@section('title', 'Konflik Sinkronisasi')

@section('content')
@php
    $statusLabels = [
        'open' => ['Bentrok / Terbuka', 'bg-red-100 text-red-700'],
        'resolved_server' => ['Selesai — Data SSO', 'bg-green-100 text-green-700'],
        'resolved_client' => ['Selesai — Data Client', 'bg-blue-100 text-blue-700'],
        'ignored' => ['Diabaikan', 'bg-gray-200 text-gray-700'],
    ];
@endphp
<div class="max-w-7xl mx-auto space-y-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-gradient-to-r from-green-600 to-green-700 px-6 py-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-white"><i class="fas fa-triangle-exclamation mr-2"></i>Konflik Sinkronisasi</h1>
                <p class="text-green-100 text-sm mt-1">{{ $openCount }} konflik terbuka menunggu penyelesaian admin</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('sso.sync.clients.index') }}" class="inline-flex items-center px-4 py-2 bg-white text-green-700 text-sm font-semibold rounded-lg hover:bg-green-50">
                    <i class="fas fa-plug mr-2"></i> Klien Sinkronisasi
                </a>
                <a href="{{ route('sso.sync.operations.index') }}" class="inline-flex items-center px-4 py-2 bg-green-500/40 text-white text-sm font-semibold rounded-lg hover:bg-green-500/60 border border-green-400">
                    <i class="fas fa-list-check mr-2"></i> Operasi
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('sso.sync.conflicts.index') }}" class="p-4 border-b border-gray-200 bg-gray-50 flex flex-wrap items-end gap-3">
            <div class="w-48">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="open" @selected($selectedStatus === 'open')>Terbuka</option>
                    <option value="resolved_server" @selected($selectedStatus === 'resolved_server')>Selesai — Data SSO</option>
                    <option value="resolved_client" @selected($selectedStatus === 'resolved_client')>Selesai — Data Client</option>
                    <option value="ignored" @selected($selectedStatus === 'ignored')>Diabaikan</option>
                    <option value="all" @selected($selectedStatus === 'all')>Semua Status</option>
                </select>
            </div>
            <div class="w-64">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Client</label>
                <select name="client_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Client</option>
                    @foreach($clients as $client)
                        <option value="{{ $client->id }}" @selected(request('client_id') === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
                <i class="fas fa-filter mr-2"></i> Filter
            </button>
            <a href="{{ route('sso.sync.conflicts.index') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">Reset</a>
        </form>

        @if($conflicts->isEmpty())
            <div class="p-10 text-center text-gray-400">
                <i class="fas fa-circle-check text-4xl mb-3"></i>
                <p>Tidak ada konflik sinkronisasi untuk filter ini.</p>
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Client</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">User</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Operasi</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Field Bentrok</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($conflicts as $conflict)
                    @php [$label, $cls] = $statusLabels[$conflict->status] ?? [$conflict->status, 'bg-gray-100 text-gray-700']; @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            <div>{{ $conflict->created_at?->format('d/m/Y') }}</div>
                            <div class="text-xs text-gray-400">{{ $conflict->created_at?->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-800">{{ $conflict->client?->name ?? '(client dihapus)' }}</td>
                        <td class="px-4 py-3">
                            @if($conflict->user)
                                <div class="text-gray-800">{{ $conflict->user->name }}</div>
                                <div class="text-xs text-gray-500">#{{ $conflict->user_id }} · {{ $conflict->user->email }}</div>
                                @if(auth()->user()->hasPermission('view_user_history'))
                                    <a href="{{ route('users.history', $conflict->user_id) }}" class="text-xs text-green-700 hover:underline">Riwayat user</a>
                                @endif
                            @else
                                <span class="text-gray-400">User #{{ $conflict->user_id ?? '—' }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-mono text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-700">{{ $conflict->operation }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-700">
                            {{ implode(', ', $conflict->conflicting_fields ?? []) ?: '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $cls }}">{{ $label }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('sso.sync.conflicts.show', $conflict) }}" class="text-green-700 hover:text-green-900 font-semibold text-xs">
                                {{ $conflict->isOpen() ? 'Tinjau' : 'Lihat' }}
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($conflicts->hasPages())
        <div class="px-6 py-3 border-t border-gray-200">{{ $conflicts->links() }}</div>
        @endif
        @endif
    </div>
</div>
@endsection
