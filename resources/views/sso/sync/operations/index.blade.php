@extends('layouts.app')

@section('title', 'Operasi Sinkronisasi')

@section('content')
<div class="max-w-7xl mx-auto space-y-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-gradient-to-r from-green-600 to-green-700 px-6 py-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-white"><i class="fas fa-list-check mr-2"></i>Operasi Sinkronisasi</h1>
                <p class="text-green-100 text-sm mt-1">Riwayat operasi push (create/update/delete) dari client termasuk hasil idempotency</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('sso.sync.clients.index') }}" class="inline-flex items-center px-4 py-2 bg-white text-green-700 text-sm font-semibold rounded-lg hover:bg-green-50">
                    <i class="fas fa-plug mr-2"></i> Klien Sinkronisasi
                </a>
                <a href="{{ route('sso.sync.conflicts.index') }}" class="inline-flex items-center px-4 py-2 bg-green-500/40 text-white text-sm font-semibold rounded-lg hover:bg-green-500/60 border border-green-400">
                    <i class="fas fa-triangle-exclamation mr-2"></i> Konflik
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('sso.sync.operations.index') }}" class="p-4 border-b border-gray-200 bg-gray-50 flex flex-wrap items-end gap-3">
            <div class="w-56">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Client</label>
                <select name="client_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Client</option>
                    @foreach($clients as $client)
                        <option value="{{ $client->id }}" @selected(request('client_id') === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-40">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Operasi</label>
                <select name="operation" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua</option>
                    @foreach(['create', 'update', 'delete'] as $op)
                        <option value="{{ $op }}" @selected(request('operation') === $op)>{{ $op }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-40">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua</option>
                    @foreach(['succeeded', 'conflict', 'failed'] as $st)
                        <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
                <i class="fas fa-filter mr-2"></i> Filter
            </button>
            <a href="{{ route('sso.sync.operations.index') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">Reset</a>
        </form>

        @if($operations->isEmpty())
            <div class="p-10 text-center text-gray-400">
                <i class="fas fa-inbox text-4xl mb-3"></i>
                <p>Belum ada operasi sinkronisasi tercatat.</p>
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Client</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Operasi</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">User</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Idempotency Key</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Ringkasan Respons</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($operations as $op)
                    @php
                        $clientName = $clients->firstWhere('id', $op->client_id)?->name ?? $op->client_id;
                        $user = $op->user_id ? ($userIdMap[$op->user_id] ?? null) : null;
                    @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            <div>{{ $op->created_at?->format('d/m/Y') }}</div>
                            <div class="text-xs text-gray-400">{{ $op->created_at?->format('H:i:s') }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-800">{{ $clientName }}</td>
                        <td class="px-4 py-3">
                            <span class="font-mono text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-700">{{ $op->operation }}</span>
                        </td>
                        <td class="px-4 py-3 text-gray-700 text-xs">
                            @if($op->user_id)
                                #{{ $op->user_id }} {{ $user?->name ? '— '.$user->name : '' }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold
                                @if($op->status === 'succeeded') bg-green-100 text-green-700
                                @elseif($op->status === 'conflict') bg-yellow-100 text-yellow-800
                                @else bg-red-100 text-red-700 @endif">
                                {{ $op->status }} ({{ $op->http_status }})
                            </span>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-gray-600 break-all">{{ $op->idempotency_key }}</td>
                        <td class="px-4 py-3 text-xs text-gray-600 max-w-xs">
                            @if(!empty($op->response_body['code']))
                                <span class="font-mono">{{ $op->response_body['code'] }}</span>:
                            @endif
                            {{ \Illuminate\Support\Str::limit($op->response_body['message'] ?? json_encode($op->response_body), 100) }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($operations->hasPages())
        <div class="px-6 py-3 border-t border-gray-200">{{ $operations->links() }}</div>
        @endif
        @endif
    </div>
</div>
@endsection
