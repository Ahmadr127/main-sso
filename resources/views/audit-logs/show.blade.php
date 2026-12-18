@extends('layouts.app')

@section('title', 'Detail Audit Log')

@section('content')
<div class="max-w-5xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Detail Audit Log #{{ $auditLog->id }}</h1>
        <a href="{{ route('audit-logs.index', request()->only(['q', 'category', 'event', 'source', 'actor', 'actor_type', 'subject', 'date_from', 'date_to'])) }}"
           class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i> Kembali
        </a>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Waktu</div>
                <div class="text-gray-800 mt-0.5">{{ $auditLog->created_at?->format('d M Y H:i:s') }}</div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Event</div>
                <div class="font-mono text-gray-800 mt-0.5">{{ $auditLog->event }}</div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Kategori</div>
                <div class="text-gray-800 mt-0.5">{{ $auditLog->category }}</div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Sumber</div>
                <div class="text-gray-800 mt-0.5">{{ $auditLog->source }}</div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Pelaku</div>
                <div class="text-gray-800 mt-0.5">
                    {{ $auditLog->actor_label ?? 'system' }}
                    <span class="text-xs text-gray-500">({{ $auditLog->actor_type }}@if($auditLog->actor_id) #{{ $auditLog->actor_id }}@endif)</span>
                </div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Client</div>
                <div class="text-gray-800 mt-0.5 font-mono text-xs">{{ $auditLog->client_id ?? '—' }}</div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">Subjek</div>
                <div class="text-gray-800 mt-0.5">
                    @if($auditLog->subject_type)
                        {{ $subjectLabel }}
                        @if($subjectUser)
                            <span class="text-gray-500">— {{ $subjectUser->name }}</span>
                        @endif
                    @else
                        —
                    @endif
                </div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase text-gray-500">IP / User Agent</div>
                <div class="text-gray-800 mt-0.5 break-words">{{ $auditLog->ip_address ?? '—' }}</div>
                <div class="text-xs text-gray-500 break-words">{{ $auditLog->user_agent ?? '' }}</div>
            </div>
            <div class="md:col-span-2">
                <div class="text-xs font-semibold uppercase text-gray-500">Deskripsi</div>
                <div class="text-gray-800 mt-0.5">{{ $auditLog->description }}</div>
            </div>
        </div>

        @if($auditLog->isUserSubject() && $subjectUser && auth()->user()->hasPermission('view_user_history'))
        <div class="mt-4 pt-4 border-t border-gray-100">
            <a href="{{ route('users.history', $subjectUser->id) }}" class="inline-flex items-center text-sm font-semibold text-green-700 hover:text-green-900">
                <i class="fas fa-history mr-2"></i> Lihat riwayat lengkap user {{ $subjectUser->name }}
            </a>
        </div>
        @endif
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h2 class="font-semibold text-gray-900 mb-3"><i class="fas fa-code-compare text-gray-500 mr-2"></i>Perubahan Data</h2>
        <x-audit-diff :old="$auditLog->old_values ?? []" :new="$auditLog->new_values ?? []" :changed-fields="$auditLog->changed_fields ?? []" />
    </div>

    @if(!empty($auditLog->metadata))
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h2 class="font-semibold text-gray-900 mb-3"><i class="fas fa-circle-info text-gray-500 mr-2"></i>Metadata</h2>
        <pre class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-xs text-gray-700 overflow-x-auto">{{ json_encode($auditLog->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
    </div>
    @endif
</div>
@endsection
