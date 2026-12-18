@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="space-y-6">
    <!-- Welcome Section -->
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6">
            <h2 class="text-2xl font-bold text-gray-900 mb-2">Selamat Datang, {{ $user->name }}!</h2>
            <p class="text-gray-600">Dashboard SSO — Sistem Manajemen Akses Terpusat</p>
        </div>
    </div>

    {{-- Banner Peringatan --}}
    @if(!$hasSigningKey && $user->hasPermission('manage_keys'))
    <div class="bg-red-50 border border-red-300 rounded-xl p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex items-start gap-3">
            <i class="fas fa-exclamation-triangle text-red-600 text-xl mt-0.5"></i>
            <div>
                <div class="font-semibold text-red-800">Signing key OAuth2 belum tersedia</div>
                <p class="text-sm text-red-700">Login SSO dan penerbitan token tidak dapat diproses. Buat signing key dari dashboard.</p>
            </div>
        </div>
        <a href="{{ route('sso.keys.index') }}" class="inline-flex items-center justify-center px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-lg whitespace-nowrap">
            <i class="fas fa-key mr-2"></i> Kelola Signing Keys
        </a>
    </div>
    @endif

    @if($openConflicts > 0 && $user->hasPermission('manage_sync'))
    <div class="bg-yellow-50 border border-yellow-300 rounded-xl p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex items-start gap-3">
            <i class="fas fa-triangle-exclamation text-yellow-600 text-xl mt-0.5"></i>
            <div>
                <div class="font-semibold text-yellow-900">{{ $openConflicts }} konflik sinkronisasi terbuka</div>
                <p class="text-sm text-yellow-800">Perubahan data user dari client dan server SSO bentrok dan perlu diselesaikan.</p>
            </div>
        </div>
        <a href="{{ route('sso.sync.conflicts.index') }}" class="inline-flex items-center justify-center px-4 py-2 bg-yellow-500 hover:bg-yellow-600 text-white text-sm font-semibold rounded-lg whitespace-nowrap">
            <i class="fas fa-scale-balanced mr-2"></i> Tinjau Konflik
        </a>
    </div>
    @endif

    {{-- SSO Apps Section --}}
    <x-sso-buttons :clients="$ssoClients" />

    <!-- Quick Actions Card -->
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Aksi Cepat</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @if($user->hasPermission('manage_users'))
                <a href="{{ route('users.index') }}" class="flex items-center p-4 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors group">
                    <div class="w-10 h-10 bg-blue-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-blue-700 transition-colors">
                        <i class="fas fa-users text-white"></i>
                    </div>
                    <div>
                        <div class="text-blue-900 font-medium">Kelola Pengguna</div>
                        <div class="text-sm text-blue-600">Manajemen data pengguna</div>
                    </div>
                </a>
                @endif
                
                @if($user->hasPermission('manage_roles'))
                <a href="{{ route('roles.index') }}" class="flex items-center p-4 bg-green-50 rounded-lg hover:bg-green-100 transition-colors group">
                    <div class="w-10 h-10 bg-green-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-green-700 transition-colors">
                        <i class="fas fa-user-tag text-white"></i>
                    </div>
                    <div>
                        <div class="text-green-900 font-medium">Kelola Role</div>
                        <div class="text-sm text-green-600">Manajemen role pengguna</div>
                    </div>
                </a>
                @endif
                
                @if($user->hasPermission('manage_permissions'))
                <a href="{{ route('permissions.index') }}" class="flex items-center p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors group">
                    <div class="w-10 h-10 bg-purple-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-purple-700 transition-colors">
                        <i class="fas fa-key text-white"></i>
                    </div>
                    <div>
                        <div class="text-purple-900 font-medium">Kelola Permission</div>
                        <div class="text-sm text-purple-600">Manajemen izin akses</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_sso_clients'))
                <a href="{{ route('sso.clients.index') }}" class="flex items-center p-4 bg-teal-50 rounded-lg hover:bg-teal-100 transition-colors group">
                    <div class="w-10 h-10 bg-teal-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-teal-700 transition-colors">
                        <i class="fas fa-plug text-white"></i>
                    </div>
                    <div>
                        <div class="text-teal-900 font-medium">SSO Clients</div>
                        <div class="text-sm text-teal-600">Kelola sistem terintegrasi</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_keys'))
                <a href="{{ route('sso.keys.index') }}" class="flex items-center p-4 bg-amber-50 rounded-lg hover:bg-amber-100 transition-colors group">
                    <div class="w-10 h-10 bg-amber-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-amber-700 transition-colors">
                        <i class="fas fa-key text-white"></i>
                    </div>
                    <div>
                        <div class="text-amber-900 font-medium">Signing Keys</div>
                        <div class="text-sm text-amber-700">
                            @if($hasSigningKey)
                                Key aktif · {{ $activeKey?->algorithm ?? 'RS256' }} {{ $activeKey?->key_length ? $activeKey->key_length.' bit' : '' }}
                            @else
                                Belum ada key aktif
                            @endif
                        </div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('view_audit_logs'))
                <a href="{{ route('audit-logs.index') }}" class="flex items-center p-4 bg-slate-50 rounded-lg hover:bg-slate-100 transition-colors group">
                    <div class="w-10 h-10 bg-slate-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-slate-700 transition-colors">
                        <i class="fas fa-clipboard-list text-white"></i>
                    </div>
                    <div>
                        <div class="text-slate-900 font-medium">Audit Log</div>
                        <div class="text-sm text-slate-600">Jejak aktivitas keamanan</div>
                    </div>
                </a>
                @endif

                @if($user->hasPermission('manage_sync'))
                <a href="{{ route('sso.sync.clients.index') }}" class="flex items-center p-4 bg-cyan-50 rounded-lg hover:bg-cyan-100 transition-colors group">
                    <div class="w-10 h-10 bg-cyan-600 rounded-lg flex items-center justify-center mr-4 group-hover:bg-cyan-700 transition-colors">
                        <i class="fas fa-arrows-rotate text-white"></i>
                    </div>
                    <div>
                        <div class="text-cyan-900 font-medium">Sinkronisasi User</div>
                        <div class="text-sm text-cyan-700">
                            {{ $syncEnabledClients }} client aktif · {{ $openConflicts }} konflik terbuka
                        </div>
                    </div>
                </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
