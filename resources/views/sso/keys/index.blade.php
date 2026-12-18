@extends('layouts.app')

@section('title', 'Signing Keys')

@section('content')
@php
    $publicModel = $activeKey ?? $keys->first();
@endphp
<div class="max-w-6xl mx-auto space-y-6">

    {{-- Header --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-gradient-to-r from-green-600 to-green-700 px-6 py-4 flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold text-white"><i class="fas fa-key mr-2"></i>OAuth2 Signing Keys</h1>
                <p class="text-green-100 text-sm mt-1">Kelola pasangan RSA key untuk menandatangani token OAuth2 (Passport)</p>
            </div>
            <a href="{{ route('dashboard') }}" class="inline-flex items-center px-4 py-2 bg-white text-green-700 font-semibold rounded-lg hover:bg-green-50 text-sm">
                <i class="fas fa-arrow-left mr-2"></i> Dashboard
            </a>
        </div>
    </div>

    {{-- Peringatan file key tidak tersedia --}}
    @if($activeKey && ! $available)
    <div class="bg-red-50 border border-red-300 rounded-xl p-5 flex items-start gap-3">
        <i class="fas fa-exclamation-triangle text-red-600 text-xl mt-0.5"></i>
        <div>
            <div class="font-semibold text-red-800">File signing key tidak ditemukan di server!</div>
            <p class="text-sm text-red-700 mt-1">
                Endpoint OAuth2 (<code>/oauth/token</code>, <code>/oauth/authorize</code>) akan mengembalikan 503 sampai file key pulih.
                Lokasi: <code class="bg-red-100 px-1 rounded">{{ $keyPath }}</code>.
                Gunakan <strong>Rotasi Key</strong> untuk membuat pasangan key baru dan memulihkan layanan.
            </p>
        </div>
    </div>
    @endif

    {{-- Kartu Status --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6" x-data="{ showRotate: false, showRevokeActive: false }">
        @if(! $activeKey)
            {{-- Kondisi A: belum ada key --}}
            <div class="flex flex-col md:flex-row md:items-center gap-6">
                <div class="w-16 h-16 rounded-2xl bg-yellow-100 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-yellow-600 text-2xl"></i>
                </div>
                <div class="flex-1">
                    <h2 class="text-lg font-bold text-gray-900">Belum ada signing key aktif</h2>
                    <p class="text-sm text-gray-600 mt-1">
                        Login SSO tidak dapat memproses token. Buat pasangan RSA key baru ({{ $keyBits }} bit) untuk mengaktifkan endpoint OAuth2.
                    </p>
                    <form action="{{ route('sso.keys.generate') }}" method="POST" class="mt-4 flex flex-col sm:flex-row gap-3 sm:items-end">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center px-5 py-2.5 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg text-sm"
                                onclick="return confirm('Generate signing key baru sekarang?')">
                            <i class="fas fa-plus-circle mr-2"></i> Generate Key
                        </button>
                    </form>
                    <p class="text-xs text-gray-500 mt-2">Lokasi penyimpanan: <code class="bg-gray-100 px-1 rounded">{{ $keyPath }}</code> (private key hanya disimpan di file server, tidak di database).</p>
                </div>
            </div>
        @else
            {{-- Kondisi B: key aktif --}}
            <div class="flex flex-col lg:flex-row lg:items-start gap-6">
                <div class="w-16 h-16 rounded-2xl bg-green-100 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-shield-alt text-green-600 text-2xl"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-lg font-bold text-gray-900">Signing Key Aktif</h2>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                            <i class="fas fa-check-circle mr-1"></i> Aktif
                        </span>
                        @if(! $available)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">File hilang</span>
                        @endif
                    </div>

                    <dl class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
                        <div>
                            <dt class="text-xs font-semibold uppercase text-gray-500">KID</dt>
                            <dd class="font-mono text-gray-800 break-all">{{ $activeKey->kid }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-gray-500">Fingerprint (SHA-256)</dt>
                            <dd class="font-mono text-gray-800 break-all">{{ $activeKey->public_key_fingerprint }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-gray-500">Algoritma / Panjang</dt>
                            <dd class="text-gray-800">{{ $activeKey->algorithm }} / {{ $activeKey->key_length }} bit</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-gray-500">Dibuat</dt>
                            <dd class="text-gray-800">
                                {{ $activeKey->activated_at?->format('d M Y H:i') ?? $activeKey->created_at?->format('d M Y H:i') }}
                                oleh {{ $activeKey->creator?->name ?? 'system' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-gray-500">Access Token Aktif</dt>
                            <dd class="text-gray-800 font-semibold">{{ number_format($impact['access_tokens']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-gray-500">Refresh Token Aktif</dt>
                            <dd class="text-gray-800 font-semibold">{{ number_format($impact['refresh_tokens']) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-5 flex flex-wrap gap-3">
                        <button type="button" @click="showRotate = true"
                                class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm">
                            <i class="fas fa-rotate mr-2"></i> Rotasi Key
                        </button>
                        <button type="button" @click="showRevokeActive = true"
                                class="inline-flex items-center px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-semibold rounded-lg text-sm">
                            <i class="fas fa-ban mr-2"></i> Cabut Key (Darurat)
                        </button>
                    </div>
                </div>
            </div>

            {{-- Modal Rotasi --}}
            <div x-show="showRotate" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                <div class="bg-white rounded-xl shadow-xl max-w-lg w-full p-6" @click.away="showRotate = false">
                    <h3 class="text-lg font-bold text-gray-900"><i class="fas fa-rotate text-blue-600 mr-2"></i>Rotasi Signing Key</h3>
                    <div class="mt-3 bg-yellow-50 border border-yellow-200 rounded-lg p-3 text-sm text-yellow-800 space-y-1">
                        <p><strong>Dampak rotasi:</strong></p>
                        <ul class="list-disc list-inside">
                            <li>Key lama berstatus <em>retired</em> dan tidak lagi digunakan untuk menandatangani token.</li>
                            <li><strong>{{ number_format($impact['access_tokens']) }} access token</strong> aktif dan auth code akan dicabut.</li>
                            <li>Refresh token tetap berlaku sehingga client dapat menukar access token baru.</li>
                            <li>Lakukan di luar jam sibuk bila memungkinkan.</li>
                        </ul>
                    </div>
                    <form action="{{ route('sso.keys.rotate') }}" method="POST" class="mt-4 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Alasan (opsional)</label>
                            <input type="text" name="reason" maxlength="255" placeholder="mis. rotasi berkala"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="confirm" value="1" required class="mt-1">
                            <span>Saya memahami dampak rotasi dan menyetujui pencabutan access token lama.</span>
                        </label>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="showRotate = false" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg text-sm font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold">Rotasi Key</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Cabut Key Aktif (Darurat) --}}
            <div x-show="showRevokeActive" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                <div class="bg-white rounded-xl shadow-xl max-w-lg w-full p-6" @click.away="showRevokeActive = false">
                    <h3 class="text-lg font-bold text-red-800"><i class="fas fa-triangle-exclamation mr-2"></i>Cabut Key Aktif (Darurat)</h3>
                    <div class="mt-3 bg-red-50 border border-red-200 rounded-lg p-3 text-sm text-red-800 space-y-1">
                        <p>File private &amp; public key akan <strong>dihapus dari server</strong> dan <strong>seluruh token</strong> (access, refresh, auth code) dicabut.</p>
                        <p>Layanan OAuth2 akan berhenti (503) sampai signing key baru dibuat.</p>
                    </div>
                    <form action="{{ route('sso.keys.revoke', $activeKey) }}" method="POST" class="mt-4 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Alasan pencabutan <span class="text-red-500">*</span></label>
                            <input type="text" name="reason" required maxlength="255" placeholder="mis. dugaan kebocoran key"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Ketik <code class="bg-gray-200 px-1 rounded">CABUT</code> untuk konfirmasi</label>
                            <input type="text" name="confirm_text" required pattern="CABUT" autocomplete="off"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="showRevokeActive = false" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 rounded-lg text-sm font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-semibold">Cabut Key Sekarang</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    {{-- Public Key Panel --}}
    @if($publicModel)
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden" x-data="{ open: false }">
        <button type="button" @click="open = !open"
                class="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-gray-50">
            <div>
                <h3 class="font-semibold text-gray-900"><i class="fas fa-file-code text-green-600 mr-2"></i>Public Key</h3>
                <p class="text-xs text-gray-500 mt-0.5">Public key aman dibagikan untuk verifikasi token (kid {{ $publicModel->kid }})</p>
            </div>
            <i class="fas fa-chevron-down text-gray-400 transition-transform" :class="{ 'rotate-180': open }"></i>
        </button>
        <div x-show="open" x-cloak class="px-6 pb-6 space-y-3">
            <pre class="bg-gray-900 text-green-200 text-xs rounded-lg p-4 overflow-x-auto select-all">{{ $publicModel->public_key }}</pre>
            <div class="flex flex-wrap gap-2">
                <button type="button"
                        onclick="navigator.clipboard.writeText(@js($publicModel->public_key)).then(() => { this.innerHTML = '<i class=\'fas fa-check mr-1\'></i> Tersalin'; })"
                        class="inline-flex items-center px-3 py-1.5 text-xs font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg">
                    <i class="fas fa-copy mr-1"></i> Salin Public Key
                </button>
                <a href="{{ route('sso.keys.public', ['signingKey' => $publicModel, 'download' => 1]) }}"
                   class="inline-flex items-center px-3 py-1.5 text-xs font-semibold bg-green-50 hover:bg-green-100 text-green-700 rounded-lg">
                    <i class="fas fa-download mr-1"></i> Unduh .pem
                </a>
            </div>
        </div>
    </div>
    @endif

    {{-- Riwayat Key --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="font-semibold text-gray-900"><i class="fas fa-clock-rotate-left text-gray-500 mr-2"></i>Riwayat Signing Key</h3>
        </div>
        @if($keys->isEmpty())
            <div class="p-8 text-center text-gray-400 text-sm">Belum ada signing key tercatat.</div>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">KID</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Fingerprint</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Panjang</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Sumber</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Dibuat</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Diubah / Dicabut</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($keys as $key)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3 font-mono text-xs text-gray-800 break-all">{{ $key->kid }}</td>
                        <td class="px-4 py-3 font-mono text-xs text-gray-600" title="{{ $key->public_key_fingerprint }}">{{ $key->shortFingerprint() }}…</td>
                        <td class="px-4 py-3">
                            @if($key->isActive())
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">Aktif</span>
                            @elseif($key->isRetired())
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">Retired</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Revoked</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $key->key_length }} bit</td>
                        <td class="px-4 py-3 text-gray-600">{{ $key->source }}</td>
                        <td class="px-4 py-3 text-gray-600">
                            <div>{{ $key->created_at?->format('d M Y H:i') }}</div>
                            <div class="text-xs text-gray-400">{{ $key->creator?->name ?? 'system' }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-600 text-xs">
                            @if($key->retired_at)
                                <div>Retired: {{ $key->retired_at->format('d M Y H:i') }}</div>
                            @endif
                            @if($key->revoked_at)
                                <div class="text-red-600">Revoked: {{ $key->revoked_at->format('d M Y H:i') }}</div>
                                <div>Oleh: {{ $key->revoker?->name ?? 'system' }}</div>
                            @endif
                            @if($key->revoke_reason)
                                <div class="text-gray-500">Alasan: {{ $key->revoke_reason }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-col gap-2 items-start">
                                <a href="{{ route('sso.keys.public', $key) }}" target="_blank" class="text-xs text-green-700 hover:underline">
                                    <i class="fas fa-external-link-alt mr-1"></i>Public key
                                </a>
                                @if($key->isRetired())
                                <div x-data="{ open: false }" class="relative">
                                    <button type="button" @click="open = true"
                                            class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-red-600 bg-red-50 hover:bg-red-100 rounded-lg">
                                        <i class="fas fa-ban mr-1"></i> Cabut
                                    </button>
                                    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                                        <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-6 text-left" @click.away="open = false">
                                            <h4 class="font-bold text-gray-900 mb-2">Cabut Key Retired</h4>
                                            <p class="text-sm text-gray-600 mb-4">Key <code class="bg-gray-100 px-1 rounded">{{ $key->kid }}</code> akan ditandai <strong>revoked</strong> (metadata tetap tersimpan).</p>
                                            <form action="{{ route('sso.keys.revoke', $key) }}" method="POST" class="space-y-3">
                                                @csrf
                                                <div>
                                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Alasan <span class="text-red-500">*</span></label>
                                                    <input type="text" name="reason" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                                </div>
                                                <div class="flex justify-end gap-2">
                                                    <button type="button" @click="open = false" class="px-3 py-1.5 bg-gray-200 rounded-lg text-sm">Batal</button>
                                                    <button type="submit" class="px-3 py-1.5 bg-red-600 text-white rounded-lg text-sm font-semibold">Cabut</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($keys->hasPages())
        <div class="px-6 py-3 border-t border-gray-200">{{ $keys->links() }}</div>
        @endif
        @endif
    </div>
</div>
@endsection
