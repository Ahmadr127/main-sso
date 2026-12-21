@extends('layouts.app')

@section('title', 'Konflik Sinkronisasi')

@section('content')
@php
    $statusLabels = [
        'open' => ['Bentrok / Terbuka', 'bg-red-100 text-red-700'],
        'resolved_server' => ['Selesai — Data SSO', 'bg-teal-100 text-teal-700'],
        'resolved_client' => ['Selesai — Data Client', 'bg-blue-100 text-blue-700'],
        'ignored' => ['Diabaikan', 'bg-gray-200 text-gray-700'],
    ];
@endphp
<div class="max-w-7xl mx-auto space-y-4">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-gradient-to-r from-teal-600 to-teal-700 px-6 py-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-white"><i class="fas fa-triangle-exclamation mr-2"></i>Konflik Sinkronisasi</h1>
                <p class="text-teal-100 text-sm mt-1">{{ $openCount }} konflik terbuka menunggu penyelesaian admin</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('sso.sync.clients.index') }}" class="inline-flex items-center px-4 py-2 bg-white text-teal-700 text-sm font-semibold rounded-lg hover:bg-teal-50">
                    <i class="fas fa-plug mr-2"></i> Klien Sinkronisasi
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
            <div class="w-40">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Per Halaman</label>
                <select name="per_page" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach([10, 20, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" @selected($perPage === $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="inline-flex items-center px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-lg">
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
        <form id="batch-form" method="POST" action="{{ route('sso.sync.conflicts.batchResolve') }}">
            @csrf
            <input type="hidden" name="status" value="{{ $selectedStatus }}">
            <input type="hidden" name="client_id" value="{{ request('client_id') }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">

            <div class="px-4 py-3 border-b border-gray-200 bg-teal-50 flex flex-wrap items-end gap-3">
                <div class="text-sm text-teal-900 font-semibold">
                    <i class="fas fa-check-double mr-1"></i> Aksi Massal
                    <span id="batch-count" class="ml-2 inline-flex px-2 py-0.5 rounded-full bg-teal-600 text-white text-xs font-bold">0 terpilih</span>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Resolusi</label>
                    <select id="batch-resolution" name="resolution" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="use_server">Gunakan Data SSO (server)</option>
                        <option value="use_client">Gunakan Data Client</option>
                    </select>
                </div>
                <div class="flex-1 min-w-52">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Catatan (opsional)</label>
                    <input type="text" name="note" maxlength="500" placeholder="Catatan penyelesaian massal..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
                <button type="submit" id="batch-submit" disabled
                        class="inline-flex items-center px-4 py-2 bg-teal-600 hover:bg-teal-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-lg">
                    <i class="fas fa-check mr-2"></i> Selesaikan Terpilih
                </button>
                <div class="text-xs text-gray-500">Hanya konflik berstatus <strong>Terbuka</strong> yang bisa dipilih massal.</div>
            </div>

            <div class="px-4 py-3 border-b border-gray-200 bg-amber-50 flex flex-wrap items-end gap-3">
                <div class="text-sm text-amber-900 font-semibold">
                    <i class="fas fa-bolt mr-1"></i> Selesaikan Semua Konflik Terbuka
                    <span class="ml-2 text-xs font-normal text-amber-700">({{ $openCount }} konflik{{ request('client_id') ? ' untuk client terpilih' : ' di semua client' }})</span>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Resolusi</label>
                    <select id="all-resolution" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="use_server">Gunakan Data SSO (server)</option>
                        <option value="use_client">Gunakan Data Client</option>
                    </select>
                </div>
                <div class="flex-1 min-w-52">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Catatan (opsional)</label>
                    <input type="text" id="all-note" maxlength="500" placeholder="Catatan penyelesaian semua konflik..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                </div>
                <button type="button" id="all-submit"
                        class="inline-flex items-center px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg">
                    <i class="fas fa-check-double mr-2"></i> Selesaikan Semua
                </button>
            </div>
            <form id="all-form" method="POST" action="{{ route('sso.sync.conflicts.resolveAll') }}" class="hidden">
                @csrf
                <input type="hidden" name="status" value="{{ $selectedStatus }}">
                <input type="hidden" name="client_id" value="{{ request('client_id') }}">
                <input type="hidden" name="resolution" id="all-form-resolution">
                <input type="hidden" name="note" id="all-form-note">
            </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left">
                            <input type="checkbox" id="select-all" class="w-4 h-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500" title="Pilih semua konflik terbuka di halaman ini">
                        </th>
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
                        <td class="px-4 py-3">
                            <input type="checkbox" name="ids[]" value="{{ $conflict->id }}" class="conflict-checkbox w-4 h-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500"
                                   @checked(old('ids') && in_array($conflict->id, old('ids', []))) @disabled(! $conflict->isOpen())
                                   title="{{ $conflict->isOpen() ? 'Pilih untuk aksi massal' : 'Sudah diselesaikan' }}">
                        </td>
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
                                    <a href="{{ route('users.history', $conflict->user_id) }}" class="text-xs text-teal-700 hover:underline">Riwayat user</a>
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
                            <a href="{{ route('sso.sync.conflicts.show', $conflict) }}" class="text-teal-700 hover:text-teal-900 font-semibold text-xs">
                                {{ $conflict->isOpen() ? 'Tinjau' : 'Lihat' }}
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        </form>
        <div class="px-6 py-3 border-t border-gray-200 flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs text-gray-500">
                Menampilkan <strong>{{ $conflicts->firstItem() ?? 0 }}–{{ $conflicts->lastItem() ?? 0 }}</strong>
                dari <strong>{{ $conflicts->total() }}</strong> data · per halaman
                <form method="GET" action="{{ route('sso.sync.conflicts.index') }}" class="inline-flex items-center gap-1 ml-1">
                    <input type="hidden" name="status" value="{{ $selectedStatus }}">
                    <input type="hidden" name="client_id" value="{{ request('client_id') }}">
                    <select name="per_page" onchange="this.form.submit()" class="px-2 py-1 border border-gray-300 rounded-md text-xs bg-white">
                        @foreach([10, 20, 25, 50, 100] as $pp)
                            <option value="{{ $pp }}" @selected($perPage === $pp)>{{ $pp }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            @if($conflicts->hasPages())
                <div>{{ $conflicts->links() }}</div>
            @endif
        </div>
        @endif
    </div>
</div>

<script>
(function () {
    var selectAll = document.getElementById('select-all');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.conflict-checkbox:not(:disabled)'));
    var countEl = document.getElementById('batch-count');
    var submitBtn = document.getElementById('batch-submit');
    var resolutionEl = document.getElementById('batch-resolution');
    var form = document.getElementById('batch-form');

    if (!selectAll || !form) return;

    function refresh() {
        var checked = boxes.filter(function (b) { return b.checked; });
        countEl.textContent = checked.length + ' terpilih';
        submitBtn.disabled = checked.length === 0;
        selectAll.checked = boxes.length > 0 && checked.length === boxes.length;
        selectAll.indeterminate = checked.length > 0 && checked.length < boxes.length;
    }

    selectAll.addEventListener('change', function () {
        boxes.forEach(function (b) { b.checked = selectAll.checked; });
        refresh();
    });

    boxes.forEach(function (b) { b.addEventListener('change', refresh); });

    form.addEventListener('submit', function (e) {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        var label = resolutionEl.options[resolutionEl.selectedIndex].text;
        if (!confirm('Selesaikan ' + n + ' konflik terpilih dengan pilihan "' + label + '"? Tindakan ini tidak dapat dibatalkan.')) {
            e.preventDefault();
        }
    });

    // Selesaikan semua konflik terbuka (opsional per client terfilter)
    var allBtn = document.getElementById('all-submit');
    var allForm = document.getElementById('all-form');
    var allResolution = document.getElementById('all-resolution');
    var allNote = document.getElementById('all-note');

    if (allBtn && allForm) {
        allBtn.addEventListener('click', function () {
            var label = allResolution.options[allResolution.selectedIndex].text;
            if (!confirm('Selesaikan SEMUA konflik terbuka dengan pilihan "' + label + '"? Tindakan ini tidak dapat dibatalkan.')) {
                return;
            }
            document.getElementById('all-form-resolution').value = allResolution.value;
            document.getElementById('all-form-note').value = allNote.value;
            allForm.submit();
        });
    }

    refresh();
})();
</script>
@endsection
