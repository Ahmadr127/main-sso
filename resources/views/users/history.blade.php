@extends('layouts.app')

@section('title', 'Riwayat User')

@section('content')
@php
    $sourceColors = [
        'web' => 'bg-blue-100 text-blue-700',
        'api' => 'bg-purple-100 text-purple-700',
        'sync' => 'bg-cyan-100 text-cyan-800',
        'import' => 'bg-amber-100 text-amber-800',
        'cli' => 'bg-gray-200 text-gray-700',
        'system' => 'bg-gray-200 text-gray-700',
    ];
@endphp
<div class="max-w-5xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900"><i class="fas fa-history text-green-600 mr-2"></i>Riwayat User</h1>
        <div class="flex gap-2">
            @if($user->trashed())
            <span class="inline-flex items-center px-3 py-2 rounded-lg bg-red-100 text-red-700 text-sm font-semibold">
                <i class="fas fa-user-slash mr-2"></i> Terhapus
            </span>
            @else
            <span class="inline-flex items-center px-3 py-2 rounded-lg bg-green-100 text-green-700 text-sm font-semibold">
                <i class="fas fa-user-check mr-2"></i> Aktif
            </span>
            @endif
            <a href="{{ route('users.index') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">
                <i class="fas fa-arrow-left mr-2"></i> Kembali ke Daftar
            </a>
        </div>
    </div>

    {{-- Identitas user --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <div class="flex items-start gap-4">
            <div class="w-14 h-14 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                <span class="text-lg font-bold text-green-700">{{ strtoupper(substr($user->name, 0, 2)) }}</span>
            </div>
            <div class="flex-1 min-w-0">
                <h2 class="text-xl font-bold text-gray-900">{{ $user->name }}</h2>
                <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 text-sm">
                    <div>
                        <dt class="text-xs uppercase text-gray-500 font-semibold">NIK</dt>
                        <dd class="text-gray-800">{{ $user->nik ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase text-gray-500 font-semibold">Username</dt>
                        <dd class="text-gray-800">{{ $user->username ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase text-gray-500 font-semibold">Email</dt>
                        <dd class="text-gray-800 break-all">{{ $user->email }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase text-gray-500 font-semibold">Role</dt>
                        <dd class="text-gray-800">{{ $user->role?->display_name ?? $user->role?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase text-gray-500 font-semibold">Unit Organisasi</dt>
                        <dd class="text-gray-800">{{ $user->organizationUnit ? $user->organizationUnit->code.' — '.$user->organizationUnit->name : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase text-gray-500 font-semibold">Sync Version</dt>
                        <dd class="text-gray-800">{{ $user->sync_version }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('users.history', $user->id) }}" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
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
                <label class="block text-xs font-semibold text-gray-600 mb-1">Dari Tanggal</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            </div>
        </div>
        <div class="mt-3 flex gap-2">
            <button type="submit" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
                <i class="fas fa-filter mr-2"></i> Filter
            </button>
            <a href="{{ route('users.history', $user->id) }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">
                Reset
            </a>
        </div>
    </form>

    {{-- Timeline --}}
    @if($logs->isEmpty())
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-10 text-center text-gray-400">
            <i class="fas fa-clock-rotate-left text-4xl mb-3"></i>
            <p>Belum ada riwayat perubahan untuk user ini.</p>
        </div>
    @else
    <div class="space-y-4">
        @foreach($logs as $log)
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-mono text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-700">{{ $log->event }}</span>
                        <span class="text-xs px-2 py-0.5 rounded font-semibold {{ $sourceColors[$log->source] ?? 'bg-gray-100 text-gray-700' }}">{{ $log->source }}</span>
                        @if(!empty($log->metadata['password_changed']))
                            <span class="text-xs px-2 py-0.5 rounded bg-red-100 text-red-700 font-semibold">password diubah</span>
                        @endif
                    </div>
                    <p class="mt-2 font-semibold text-gray-900">{{ $log->description }}</p>
                    <p class="text-xs text-gray-500 mt-1">
                        Oleh <strong>{{ $log->actor_label ?? 'system' }}</strong>
                        ({{ $log->actor_type }}@if($log->actor_id) #{{ $log->actor_id }}@endif)
                        @if($log->client_id) · client <span class="font-mono">{{ $log->client_id }}</span> @endif
                        @if($log->ip_address) · IP {{ $log->ip_address }} @endif
                    </p>
                </div>
                <div class="text-xs text-gray-500 whitespace-nowrap sm:text-right">
                    <div class="font-semibold text-gray-700">{{ $log->created_at?->format('d M Y') }}</div>
                    <div>{{ $log->created_at?->format('H:i:s') }}</div>
                    @if(auth()->user()->hasPermission('view_audit_logs'))
                        <a href="{{ route('audit-logs.show', $log) }}" class="text-green-700 hover:underline">Detail audit</a>
                    @endif
                </div>
            </div>

            <div class="mt-4">
                <x-audit-diff :old="$log->old_values ?? []" :new="$log->new_values ?? []" :changed-fields="$log->changed_fields ?? []" />
            </div>

            @php
                $notes = collect($log->metadata ?? [])->only(['reason', 'note', 'resolution', 'conflict_id', 'client_id', 'operation', 'new_server_version'])->filter(fn ($v) => $v !== null && $v !== '');
            @endphp
            @if($notes->isNotEmpty())
            <div class="mt-3 text-xs text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                @foreach($notes as $key => $value)
                    <span class="mr-3"><strong>{{ $key }}:</strong> {{ is_scalar($value) ? $value : json_encode($value) }}</span>
                @endforeach
            </div>
            @endif
        </div>
        @endforeach
    </div>
    @if($logs->hasPages())
    <div>{{ $logs->links() }}</div>
    @endif
    @endif
</div>
@endsection
