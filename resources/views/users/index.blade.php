@extends('layouts.app')

@section('title', 'Kelola Users')

@section('content')
<div class="w-full mx-auto">
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6 bg-white border-b border-gray-200">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-2xl font-bold text-gray-900">Kelola Users</h2>
                <div class="flex gap-2">
                    <a href="{{ route('users.import') }}" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                        Import Excel
                    </a>
                    <a href="{{ route('users.create') }}" class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">
                        Tambah User
                    </a>
                </div>
            </div>
        </div>

        <!-- Table Filter Component -->
        <div x-data="tableFilter({}, window.rolesData)">
            <x-table-filter 
                search-placeholder="Cari nama, NIK, username, atau email..."
                :show-role-filter="true"
                :roles="$roles"
            />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Nama/NIK
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Username
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Email
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Organization Unit
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Role
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Tanggal Dibuat
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Aksi
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @foreach($users as $user)
                    <tr>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10">
                                    <div class="h-10 w-10 rounded-full bg-gray-300 flex items-center justify-center">
                                        <span class="text-sm font-medium text-gray-700">
                                            {{ strtoupper(substr($user->name, 0, 2)) }}
                                        </span>
                                    </div>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-gray-900">{{ $user->name }}</div>
                                    <div class="text-xs text-gray-500">NIK: {{ $user->nik ?? '-' }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900">{{ $user->username }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900">{{ $user->email }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($user->organizationUnit)
                                <div class="flex flex-col gap-1">
                                    <div class="text-sm text-gray-900 border-l-2 border-green-500 pl-2">
                                        {{ $user->organizationUnit->name }}
                                        <span class="text-xs text-green-600 font-medium ml-1">(Utama)</span>
                                    </div>
                                </div>
                            @else
                                <span class="text-gray-400 text-sm">-</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($user->role)
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                    @if($user->role->name === 'admin') bg-red-100 text-red-800
                                    @elseif($user->role->name === 'librarian') bg-blue-100 text-blue-800
                                    @else bg-green-100 text-green-800 @endif">
                                    {{ $user->role->display_name }}
                                </span>
                            @else
                                <span class="text-gray-500">Tidak ada role</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            {{ $user->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <a href="{{ route('users.edit', $user) }}" class="text-indigo-600 hover:text-indigo-900 mr-3">Edit</a>
                            @if(auth()->user()->hasPermission('view_user_history'))
                            <a href="{{ route('users.history', $user->id) }}" class="text-green-700 hover:text-green-900 mr-3">Riwayat</a>
                            @endif
                            @if($user->id !== auth()->id())
                                <form action="{{ route('users.destroy', $user) }}" method="POST" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-900" 
                                            onclick="return confirm('Yakin ingin menghapus user ini?')">
                                        Hapus
                                    </button>
                                </form>
                            @else
                                <span class="text-gray-400">(Akun Anda)</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
        <div class="px-6 py-3 border-t border-gray-200">
            {{ $users->links() }}
        </div>
        @endif
    </div>
</div>

<script>
// Store roles data globally before Alpine initializes
window.rolesData = @json($roles ?? []);

document.addEventListener('alpine:init', () => {
    Alpine.data('tableFilter', (initialFilters = {}, rolesData = []) => ({
        filters: {
            search: initialFilters.search || '',
            dateFrom: initialFilters.dateFrom || '',
            dateTo: initialFilters.dateTo || '',
            roleId: initialFilters.roleId || '',
            ...initialFilters
        },
        roles: rolesData,
        roleOpen: false,
        roleSearch: '',

        init() {
            // Initialize filters from URL params
            this.filters = {
                search: new URLSearchParams(window.location.search).get('search') || '',
                dateFrom: new URLSearchParams(window.location.search).get('date_from') || '',
                dateTo: new URLSearchParams(window.location.search).get('date_to') || '',
                roleId: new URLSearchParams(window.location.search).get('role_id') || '',
                ...initialFilters
            };
        },

        applyFilters() {
            const params = new URLSearchParams();
            
            if (this.filters.search) params.set('search', this.filters.search);
            if (this.filters.dateFrom) params.set('date_from', this.filters.dateFrom);
            if (this.filters.dateTo) params.set('date_to', this.filters.dateTo);
            if (this.filters.roleId) params.set('role_id', this.filters.roleId);
            
            const currentPage = new URLSearchParams(window.location.search).get('page');
            if (currentPage) params.set('page', currentPage);
            
            const newUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
            window.location.href = newUrl;
        },

        clearFilters() {
            this.filters = {
                search: '',
                dateFrom: '',
                dateTo: '',
                roleId: '',
                ...initialFilters
            };
            this.roleSearch = '';
            
            const newUrl = window.location.pathname;
            window.location.href = newUrl;
        },

        removeFilter(key) {
            this.filters[key] = '';
            this.applyFilters();
        },

        hasActiveFilters() {
            return Object.values(this.filters).some(value => value !== '' && value !== null);
        },

        getActiveFilters() {
            const active = {};
            Object.entries(this.filters).forEach(([key, value]) => {
                if (value !== '' && value !== null) {
                    active[key] = value;
                }
            });
            return active;
        },

        getFilterLabel(key, value) {
            const labels = {
                search: `Pencarian: "${value}"`,
                dateFrom: `Dari: ${this.formatDate(value)}`,
                dateTo: `Sampai: ${this.formatDate(value)}`,
                roleId: `Role: ${this.getRoleLabel(value)}`
            };
            return labels[key] || `${key}: ${value}`;
        },

        getRoleLabel(roleId) {
            const role = this.roles.find(r => r.id == roleId);
            return role?.display_name || 'Unknown';
        },

        formatDate(dateString) {
            if (!dateString) return '';
            const date = new Date(dateString);
            return date.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            });
        },

        filteredRoles() {
            if (!this.roleSearch) return this.roles;
            return this.roles.filter(role => {
                const displayName = role?.display_name || '';
                return displayName.toLowerCase().includes(this.roleSearch.toLowerCase());
            });
        },

        selectRole(roleId) {
            this.filters.roleId = roleId;
            this.roleOpen = false;
            this.applyFilters();
        },

        clearRole() {
            this.filters.roleId = '';
            this.roleSearch = '';
            this.applyFilters();
        }
    }));
});
</script>
@endsection
