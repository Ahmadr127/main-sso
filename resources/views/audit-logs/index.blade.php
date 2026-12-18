@extends('layouts.app')

@section('title', 'Audit Log')

@section('content')
@php
    $categoryColors = [
        'auth' => 'bg-blue-100 text-blue-700',
        'user' => 'bg-green-100 text-green-700',
        'access_control' => 'bg-purple-100 text-purple-700',
        'organization' => 'bg-indigo-100 text-indigo-700',
        'sso_client' => 'bg-teal-100 text-teal-700',
        'signing_key' => 'bg-amber-100 text-amber-800',
        'sync' => 'bg-cyan-100 text-cyan-800',
    ];
@endphp
<div class="max-w-7xl mx-auto space-y-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-gradient-to-r from-green-600 to-green-700 px-6 py-4">
            <h1 class="text-xl font-bold text-white"><i class="fas fa-clipboard-list mr-2"></i>Audit Log</h1>
            <p class="text-green-100 text-sm mt-1">Jejak seluruh aktivitas keamanan dan perubahan data sistem</p>
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ route('audit-logs.index') }}" class="p-4 border-b border-gray-200 bg-gray-50">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Pencarian</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Deskripsi, pelaku, subjek, event..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-1 focus:ring-green-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori</label>
                    <select name="category" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $category)
                            <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Event</label>
                    <select name="event" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">Semua Event</option>
                        @foreach($events as $event)
                            <option value="{{ $event }}" @selected(request('event') === $event)>{{ $event }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Sumber</label>
                    <select name="source" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">Semua Sumber</option>
                        @foreach($sources as $source)
                            <option value="{{ $source }}" @selected(request('source') === $source)>{{ $source }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Tipe Aktor</label>
                    <select name="actor_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">Semua Aktor</option>
                        @foreach(['user', 'client', 'guest', 'system'] as $actorType)
                            <option value="{{ $actorType }}" @selected(request('actor_type') === $actorType)>{{ $actorType }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Aktor (id/label)</label>
                    <input type="text" name="actor" value="{{ request('actor') }}" placeholder="mis. 1 atau nama"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Subjek (tipe:id / id)</label>
                    <input type="text" name="subject" value="{{ request('subject') }}" placeholder="mis. user:12"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Dari Tanggal</label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Sampai Tanggal</label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
            </div>
            <div class="mt-3 flex items-center gap-2">
                <button type="submit" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
                    <i class="fas fa-filter mr-2"></i> Terapkan Filter
                </button>
                <a href="{{ route('audit-logs.index') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">
                    <i class="fas fa-times mr-2"></i> Reset
                </a>
            </div>
        </form>

        {{-- Tabel --}}
        @if($logs->isEmpty())
            <div class="p-10 text-center text-gray-400">
                <i class="fas fa-inbox text-4xl mb-3"></i>
                <p>Tidak ada catatan audit yang cocok.</p>
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pelaku</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Aktivitas</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Subjek</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Sumber</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">IP</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($logs as $log)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                            <div>{{ $log->created_at?->format('d/m/Y') }}</div>
                            <div class="text-xs text-gray-400">{{ $log->created_at?->format('H:i:s') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-gray-800">{{ $log->actor_label ?? 'system' }}</div>
                            <div class="text-xs text-gray-400">{{ $log->actor_type }}@if($log->actor_id) #{{ $log->actor_id }}@endif</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $categoryColors[$log->category] ?? 'bg-gray-100 text-gray-700' }}">
                                {{ $log->category }}
                            </span>
                            <div class="font-mono text-xs text-gray-700 mt-1">{{ $log->event }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            @if($log->subject_type)
                                {{ $log->subject_type }} #{{ $log->subject_id }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-700 max-w-xs">{{ \Illuminate\Support\Str::limit($log->description, 90) }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-600">{{ $log->source }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $log->ip_address ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('audit-logs.show', $log) }}" class="text-green-700 hover:text-green-900 font-medium text-xs">
                                Detail
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
        <div class="px-6 py-3 border-t border-gray-200">{{ $logs->links() }}</div>
        @endif
        @endif
    </div>
</div>
@endsection
