@extends('layouts.app')

@section('title', 'Panduan Integrasi SSO')

@section('content')
<div class="max-w-5xl mx-auto py-6 space-y-6">

    {{-- Header --}}
    <div class="bg-gradient-to-r from-teal-600 to-teal-700 rounded-2xl px-8 py-6 text-white shadow-lg">
        <div class="flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold mb-1">📘 Panduan Integrasi SSO</h1>
                <p class="text-teal-100 text-sm">Panduan lengkap untuk developer sistem klien yang ingin terintegrasi dengan SSO ini.</p>
            </div>
            <div class="text-right text-xs text-teal-200">
                <div>SSO Provider: <strong class="text-white">{{ config('app.name') }}</strong></div>
                <div class="mt-1">Base URL: <code class="bg-teal-800 px-1.5 py-0.5 rounded">{{ config('app.url') }}</code></div>
            </div>
        </div>
    </div>

    {{-- Alur SSO --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">1</span>
                Alur SSO (Authorization Code Grant)
            </h2>
        </div>
        <div class="p-6">
            <div class="flex flex-col md:flex-row items-center gap-2 text-sm text-center overflow-x-auto pb-2">
                @php
                    $steps = [
                        ['🖥️', 'Sistem Klien', 'User klik\nLogin via SSO'],
                        ['🔀', null, '→'],
                        ['🔐', 'SSO (main-sso)', 'Login (jika belum)\nKlik Izinkan'],
                        ['🔀', null, '→'],
                        ['🖥️', 'Sistem Klien', 'Terima auth_code\ndari callback'],
                        ['🔀', null, '→'],
                        ['🔐', 'SSO /oauth/token', 'Tukar code\n→ access_token'],
                        ['🔀', null, '→'],
                        ['🔐', 'SSO /api/user', 'Ambil data\nuser lengkap'],
                        ['🔀', null, '→'],
                        ['✅', 'Sistem Klien', 'User login\nlokal berhasil'],
                    ];
                @endphp
                @foreach($steps as $step)
                    @if($step[1] === null)
                        <div class="text-gray-400 text-xl flex-shrink-0">→</div>
                    @else
                        <div class="flex-shrink-0 bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 min-w-[120px]">
                            <div class="text-2xl">{{ $step[0] }}</div>
                            <div class="font-semibold text-gray-700 text-xs mt-1">{{ $step[1] }}</div>
                            <div class="text-gray-400 text-xs mt-0.5 whitespace-pre-line leading-4">{{ $step[2] }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="mt-4 bg-blue-50 border border-blue-200 rounded-lg p-3 text-sm text-blue-700">
                <i class="fas fa-info-circle mr-1"></i>
                <strong>Penting:</strong> Session user di <strong>{{ config('app.name') }}</strong> tidak pernah logout saat SSO. User hanya login <strong>sekali</strong> di SSO, kemudian semua sistem klien bisa diakses tanpa login ulang.
            </div>
        </div>
    </div>

    {{-- Langkah 1: Daftar Client --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">2</span>
                Prasyarat: Daftarkan Sistem Klien
            </h2>
        </div>
        <div class="p-6 space-y-4">
            <p class="text-sm text-gray-600">Sebelum integrasi, admin <strong>{{ config('app.name') }}</strong> harus mendaftarkan sistem klien terlebih dahulu di
                <a href="{{ route('sso.clients.index') }}" class="text-teal-600 underline font-medium">SSO Clients</a>.
            </p>
            <p class="text-sm text-gray-600">Setelah terdaftar, catat <strong>Client ID</strong> dan <strong>Client Secret</strong>, lalu tambahkan ke file <code class="bg-gray-100 px-1 rounded">.env</code> sistem klien:</p>

            <pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-sm overflow-x-auto leading-relaxed"><code>SSO_BASE_URL="{{ config('app.url') }}"
SSO_CLIENT_ID=&lt;client_id_dari_tabel&gt;
SSO_CLIENT_SECRET=&lt;client_secret_dari_saat_daftar&gt;
SSO_REDIRECT_URI=https://sistem-klien-anda.com/auth/sso/callback</code></pre>

            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 text-sm text-yellow-700">
                <i class="fas fa-key mr-1"></i>
                Client Secret <strong>hanya ditampilkan sekali</strong> saat client dibuat. Simpan dengan aman!
            </div>
        </div>
    </div>

    {{-- Langkah 2: Kode Implementasi Laravel --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">3</span>
                Implementasi di Sistem Klien (Laravel)
            </h2>
            <span class="text-xs bg-teal-100 text-teal-700 px-2 py-1 rounded-full font-medium">Laravel 10/11/12</span>
        </div>
        <div class="p-6 space-y-5">

            {{-- Syarat Akun --}}
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 text-sm text-red-700">
                <i class="fas fa-exclamation-triangle mr-1"></i>
                <strong>Syarat Login SSO:</strong> Akun user di <strong>{{ config('app.name') }}</strong> harus memiliki <code>NIK</code> yang terisi.
                NIK digunakan sebagai <strong>identifier utama</strong> untuk mencocokkan user antara SSO dan sistem klien.
                Kolom <code>email</code> dan <code>username</code> bersifat opsional dan akan otomatis disinkronisasi jika tersedia.
            </div>

            {{-- routes/web.php di klien --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">📄 <code>routes/web.php</code> di sistem klien:</h3>
                <pre class="bg-gray-900 text-gray-100 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>&lt;?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\User;

// Langkah 1: Redirect user ke SSO untuk login / authorize
Route::get('/auth/sso/redirect', function (Request $request) {
    $state = Str::random(40);
    $request->session()->put('state', $state);

    $query = http_build_query([
        'client_id'     => env('SSO_CLIENT_ID'),
        'redirect_uri'  => env('SSO_REDIRECT_URI'),
        'response_type' => 'code',
        'scope'         => '',
        'state'         => $state,
    ]);

    return redirect(env('SSO_BASE_URL') . '/oauth/authorize?' . $query);
})->middleware('web')->name('auth.sso.redirect');

// Langkah 2: Terima auth code dari SSO, tukar dengan token, login lokal
Route::get('/auth/sso/callback', function (Request $request) {
    // a. Validasi CSRF state
    abort_if($request->state !== session('state'), 419, 'Invalid state');

    // b. Tukar auth code dengan access token
    $response = Http::post(env('SSO_BASE_URL') . '/oauth/token', [
        'grant_type'    => 'authorization_code',
        'client_id'     => env('SSO_CLIENT_ID'),
        'client_secret' => env('SSO_CLIENT_SECRET'),
        'redirect_uri'  => env('SSO_REDIRECT_URI'),
        'code'          => $request->code,
    ]);

    if (!$response->successful()) {
        return redirect('/login')->withErrors(['sso' => 'Gagal mendapatkan token dari SSO.']);
    }

    $accessToken = $response->json('access_token');

    // c. Ambil data user dari SSO
    $ssoUser = Http::withToken($accessToken)
        ->get(env('SSO_BASE_URL') . '/api/user')
        ->json();

    // d. Cari atau buat user lokal — hanya berdasarkan NIK
    $localUser = User::where('nik', $ssoUser['nik'])->first();

    if ($localUser) {
        // Update data yang ada
        $localUser->update([
            'name'     => $ssoUser['name'],
            'email'    => $ssoUser['email']    ?? $localUser->email,
            'username' => $ssoUser['username'] ?? $localUser->username,
        ]);
    } else {
        // Buat user baru
        $localUser = User::create([
            'nik'      => $ssoUser['nik'],          // REQUIRED
            'name'     => $ssoUser['name'],
            'email'    => $ssoUser['email']    ?? null, // optional
            'username' => $ssoUser['username'] ?? null, // optional
            'password' => bcrypt(Str::random(32)),   // random — login via SSO
        ]);
    }

    // e. Login lokal
    Auth::login($localUser, true);
    $request->session()->regenerate();

    return redirect()->intended('/dashboard');
})->middleware('web')->name('auth.sso.callback');</code></pre>
            </div>

            {{-- Tombol Login di klien --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">🎨 Tombol Login SSO di halaman login sistem klien:</h3>
                <pre class="bg-gray-900 text-gray-100 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>@verbatim{{-- resources/views/auth/login.blade.php --}}
&lt;a href="{{ route('auth.sso.redirect') }}"
   class="flex items-center justify-center gap-2 w-full px-4 py-2.5 border border-teal-600 text-teal-700 rounded-lg hover:bg-teal-50 transition-colors font-medium"&gt;
    &lt;img src="https://ui-avatars.com/api/?name=SSO&amp;background=16a34a&amp;color=fff&amp;size=24" class="w-5 h-5 rounded" alt="SSO"&gt;
    Login via SSO (nama-aplikasi-sso)
&lt;/a&gt;@endverbatim</code></pre>
            </div>

        </div>
    </div>

    {{-- Response /api/user --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">4</span>
                Response Data User dari <code class="text-base font-mono">GET /api/user</code>
            </h2>
        </div>
        <div class="p-6 grid md:grid-cols-2 gap-4">
            <div>
                <p class="text-sm text-gray-600 mb-3">Endpoint ini mengembalikan data user yang terautentikasi via Bearer token:</p>
                <pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>{
  "id": 1,
  "name": "Ahmad Rizki",
  "nik": "3201234567890001",
  "username": "ahmad.rizki",
  "email": "ahmad@example.com",
  "role": {
    "id": 1,
    "name": "admin",
    "display_name": "Administrator"
  },
  "organization_unit": {
    "id": 2,
    "name": "Bagian Keuangan"
  }
}</code></pre>
            </div>
            <div class="space-y-3">
                <h3 class="text-sm font-semibold text-gray-700">Field yang tersedia:</h3>
                <table class="text-xs w-full">
                    <thead><tr class="bg-gray-50"><th class="text-left p-2 rounded-tl-lg border">Field</th><th class="text-left p-2 rounded-tr-lg border">Keterangan</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr><td class="p-2 font-mono border-x"><code>id</code></td><td class="p-2 border-x text-gray-600">ID user di SSO (jangan jadikan FK)</td></tr>
                         <tr><td class="p-2 font-mono border-x"><code>name</code></td><td class="p-2 border-x text-gray-600">Nama lengkap</td></tr>
                        <tr class="bg-yellow-50"><td class="p-2 font-mono border-x font-bold"><code>nik</code></td><td class="p-2 border-x text-gray-700 font-bold">⭐ Identifier Utama (WAJIB di klien)</td></tr>
                        <tr><td class="p-2 font-mono border-x"><code>username</code></td><td class="p-2 border-x text-gray-600">Opsional — disinkronisasi jika ada</td></tr>
                        <tr><td class="p-2 font-mono border-x"><code>email</code></td><td class="p-2 border-x text-gray-600">Opsional — disinkronisasi jika ada</td></tr>
                        <tr><td class="p-2 font-mono border-x"><code>role</code></td><td class="p-2 border-x text-gray-600">Role di SSO (id, name, display_name)</td></tr>
                        <tr><td class="p-2 font-mono border-x border-b rounded-b"><code>organization_unit</code></td><td class="p-2 border-x border-b text-gray-600">Unit organisasi (id, name)</td></tr>
                    </tbody>
                </table>
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-700">
                    <i class="fas fa-lightbulb mr-1"></i>
                    <strong>Rekomendasi:</strong> tabel <code>users</code> di sistem klien cukup memiliki kolom <code>nik</code> sebagai identifier wajib. Kolom <code>email</code> dan <code>username</code> opsional namun tetap disarankan.
                </div>
            </div>
        </div>
    </div>

    {{-- Sinkronisasi User --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">5</span>
                Sinkronisasi User ke SSO (Opsional, Transactional Outbox)
            </h2>
            <span class="text-xs bg-teal-100 text-teal-700 px-2 py-1 rounded-full font-medium">trait + outbox + sso:sync</span>
        </div>
        <div class="p-6 space-y-5">

            <p class="text-sm text-gray-600">
                Selain login Authorization Code, SSO menyediakan <strong>Sync API</strong> agar data user di sistem klien
                tersimpan ke SSO. Pola yang direkomendasikan adalah <strong>Transactional Outbox</strong>:
                setiap perubahan user di klien hanya menulis satu baris ke tabel
                <code class="bg-gray-100 px-1 rounded">sso_sync_outbox</code> dalam transaksi database yang sama,
                lalu dikirim ke SSO oleh Artisan Command <code class="bg-gray-100 px-1 rounded">sso:sync</code>
                yang dijadwalkan tiap menit. Tidak ada request HTTP di request pengguna.
            </p>

            {{-- Prasyarat sync --}}
            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 text-sm text-blue-800 space-y-1">
                <div><i class="fas fa-info-circle mr-1"></i><strong>Prasyarat di SSO:</strong> admin membuka
                    <a href="{{ route('sso.sync.clients.index') }}" class="underline font-medium">SSO → Sinkronisasi → Klien Sinkronisasi</a>,
                    mengaktifkan <em>Aktifkan Sinkronisasi</em> untuk client ini, dan mencentang flag
                    <code>can_create_users</code>, <code>can_update_users</code>, <code>can_delete_users</code> sesuai kebutuhan.
                    Client wajib <strong>confidential</strong> (punya client secret).
                </div>
            </div>

            {{-- .env --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">1) Tambahkan ke <code>.env</code> sistem klien:</h3>
                <pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>SSO_SYNC_ENABLED=true
SSO_BASE_URL="{{ config('app.url') }}"
SSO_CLIENT_ID=&lt;client_id&gt;
SSO_CLIENT_SECRET=&lt;client_secret&gt;
SSO_SYNC_CONNECT_TIMEOUT=3
SSO_SYNC_TIMEOUT=10</code></pre>
                <p class="text-xs text-gray-500 mt-2">
                    <code>SSO_SYNC_ENABLED</code> default <code>false</code> — bila mati, tidak ada baris outbox yang ditulis
                    dan command <code>sso:sync</code> menjadi no-op (tidak ada request HTTP sama sekali).
                    Tambahkan juga blok <code>sso_sync</code> di <code>config/services.php</code> (lihat kit referensi).
                </p>
            </div>

            {{-- Migration --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">2) Migration aditif di tabel <code>users</code> klien:</h3>
                <pre class="bg-gray-900 text-gray-100 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>Schema::table('users', function (Blueprint $table) {
    $table-&gt;unsignedBigInteger('sso_id')-&gt;nullable()-&gt;unique()-&gt;after('id');
    $table-&gt;unsignedBigInteger('sso_sync_version')-&gt;nullable()-&gt;after('sso_id');
    $table-&gt;timestamp('sso_synced_at')-&gt;nullable()-&gt;after('sso_sync_version');
    // deleted_at (soft delete) bila tabel users belum memakainya
});</code></pre>
                <p class="text-xs text-gray-500 mt-2">
                    Ditambah tabel antrean <code>sso_sync_outbox</code> (<code>user_id</code>, <code>operation</code>,
                    <code>sso_id</code>, <code>payload</code>, <code>base_version</code>,
                    <code>idempotency_key</code> unique, <code>status</code>, <code>attempts</code>,
                    <code>last_error</code>, <code>last_response</code>, <code>available_at</code>,
                    <code>processed_at</code>) — file migration tersedia di kit referensi.
                </p>
            </div>

            {{-- Model --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">3) Pakai trait di model <code>App\Models\User</code>:</h3>
                <pre class="bg-gray-900 text-gray-100 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>&lt;?php

namespace App\Models;

use App\Traits\SyncsSsoUser;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use SoftDeletes, SyncsSsoUser;

    protected $fillable = [
        // ... field lama tetap
        'sso_id', 'sso_sync_version', 'sso_synced_at',
    ];
}</code></pre>
                <p class="text-xs text-gray-500 mt-2">
                    Salin komponen kit dari <code>docs/client-sync-kit/</code> ke repo klien:
                    <code>SyncsSsoUser.php</code> (trait), <code>SsoSyncOutbox.php</code> (model),
                    <code>SsoSyncService.php</code>, <code>SsoSyncCommand.php</code>, dan migration
                    <code>create_sso_sync_outbox_table.php</code>.
                </p>
            </div>

            {{-- Perilaku --}}
            <div class="overflow-x-auto">
                <h3 class="text-sm font-semibold text-gray-700 mb-2">4) Perilaku otomatis trait (menulis outbox, tanpa HTTP):</h3>
                <table class="min-w-full text-xs">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="text-left px-3 py-2 border font-semibold text-gray-500 uppercase">Kejadian di klien</th>
                            <th class="text-left px-3 py-2 border font-semibold text-gray-500 uppercase">Baris outbox</th>
                            <th class="text-left px-3 py-2 border font-semibold text-gray-500 uppercase">Dikirim oleh <code>sso:sync</code></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr>
                            <td class="px-3 py-2 border font-mono">created</td>
                            <td class="px-3 py-2 border font-mono">create</td>
                            <td class="px-3 py-2 border font-mono text-teal-700">POST /api/sync/users → simpan <code>sso_id</code> + <code>sso_sync_version</code></td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 border font-mono">updated</td>
                            <td class="px-3 py-2 border font-mono">update</td>
                            <td class="px-3 py-2 border font-mono text-teal-700">PATCH /api/sync/users/{sso_id} (<code>base_version</code> + <code>base</code> + <code>changes</code>)</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 border font-mono">deleted (soft delete)</td>
                            <td class="px-3 py-2 border font-mono">delete</td>
                            <td class="px-3 py-2 border font-mono text-teal-700">DELETE /api/sync/users/{sso_id} (tombstone)</td>
                        </tr>
                    </tbody>
                </table>
                <p class="text-xs text-gray-500 mt-2">
                    Field tersinkron: <code>name</code>, <code>nik</code>, <code>username</code>, <code>email</code>,
                    <code>role</code> (nama role), <code>organization_unit</code> (kode unit). <strong>Password tidak pernah dikirim.</strong>
                    Bila user lokal belum punya <code>sso_id</code> lalu diubah, trait mengantrekan <em>create</em> (enroll).
                    Baris outbox ditulis dalam transaksi database yang sama dengan perubahan user — bila transaksi
                    di-rollback, outbox ikut batal.
                </p>
            </div>

            {{-- Command & scheduler --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">5) Pengiriman lewat Artisan Command <code>sso:sync</code>:</h3>
                <pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>php artisan sso:sync              # proses antrean bertahap (default 50 baris)
php artisan sso:sync --limit=200  # ubah batas per eksekusi
php artisan sso:sync --status     # ringkasan antrean + item conflict/failed terbaru

# routes/console.php (Laravel 11/12)
Schedule::command('sso:sync')
    -&gt;everyMinute()
    -&gt;withoutOverlapping()
    -&gt;runInBackground();</code></pre>

                {{-- Scheduler / cron --}}
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 text-sm text-blue-800 space-y-2 mt-3">
                    <div class="font-semibold"><i class="fas fa-clock mr-1"></i>Menjalankan scheduler (wajib agar antrean terkirim otomatis)</div>
                    <ul class="list-disc pl-5 space-y-1 text-xs">
                        <li>
                            <strong>Queue worker tidak diperlukan.</strong> Outbox ini tidak memakai Job/Queue —
                            pengiriman hanya lewat Artisan Command <code>sso:sync</code>. Menjalankan
                            <code>php artisan queue:work</code> tidak berefek pada sinkronisasi user.
                        </li>
                        <li>
                            <strong>Yang wajib jalan adalah scheduler</strong> yang memanggil
                            <code>sso:sync</code> tiap menit. Tanpa itu, CRUD user tetap normal tetapi baris
                            outbox menumpuk sebagai <code>pending</code> (tidak ada data hilang).
                        </li>
                        <li>
                            <strong>Development</strong> (Windows/Linux/macOS): jalankan satu proses di terminal terpisah.
                            <pre class="bg-gray-900 text-teal-300 rounded-lg p-3 text-xs overflow-x-auto mt-1"><code>php artisan schedule:work</code></pre>
                        </li>
                        <li>
                            <strong>Produksi (Linux) — cron</strong> (satu baris, jalankan tiap menit):
                            <pre class="bg-gray-900 text-teal-300 rounded-lg p-3 text-xs overflow-x-auto mt-1"><code>* * * * * cd /path/to/aplikasi-klien &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code></pre>
                        </li>
                        <li>
                            <strong>Alternatif tanpa scheduler Laravel</strong> — cron langsung ke command
                            (berguna bila tidak ingin memakai <code>schedule:run</code>):
                            <pre class="bg-gray-900 text-teal-300 rounded-lg p-3 text-xs overflow-x-auto mt-1"><code>* * * * * cd /path/to/aplikasi-klien &amp;&amp; php artisan sso:sync &gt;&gt; /dev/null 2&gt;&amp;1</code></pre>
                        </li>
                        <li>
                            <strong>Produksi (Windows)</strong> — Task Scheduler: Program <code>php.exe</code>,
                            argumen <code>artisan schedule:run</code>, trigger tiap 1 menit,
                            <em>Start in</em> = folder aplikasi klien.
                        </li>
                    </ul>
                </div>

                {{-- Verifikasi scheduler --}}
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-xs text-gray-600 space-y-2 mt-3">
                    <div class="font-semibold text-gray-700"><i class="fas fa-check-circle text-teal-600 mr-1"></i>Cara memverifikasi scheduler berjalan</div>
                    <pre class="bg-gray-900 text-teal-300 rounded-lg p-3 text-xs overflow-x-auto"><code>php artisan schedule:list    # harus muncul baris "sso:sync" dengan Next Due
php artisan schedule:run     # uji sekali jalan (output: Running ["artisan" sso:sync] ... DONE)
php artisan sso:sync --status # cek antrean: pending / processing / done / conflict / failed</code></pre>
                    <p>
                        Bila <code>schedule:list</code> menampilkan <code>sso:sync</code> tetapi antrean tidak pernah
                        berkurang, berarti cron/scheduler belum terpasang di server. Catatan: <code>withoutOverlapping()</code>
                        memakai cache lock (default <code>CACHE_STORE=database</code>), sehingga hanya satu
                        <code>sso:sync</code> yang berjalan pada saat bersamaan dan <code>runInBackground()</code>
                        opsional — tanpa itu pun command tetap selesai dalam hitungan detik karena dibatasi
                        <code>--limit</code>.
                    </p>
                </div>

                <div class="overflow-x-auto mt-3">
                    <table class="min-w-full text-xs">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="text-left px-3 py-2 border font-semibold text-gray-500 uppercase">Hasil SSO</th>
                                <th class="text-left px-3 py-2 border font-semibold text-gray-500 uppercase">Status baris</th>
                                <th class="text-left px-3 py-2 border font-semibold text-gray-500 uppercase">Tindakan berikutnya</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr>
                                <td class="px-3 py-2 border font-mono">2xx</td>
                                <td class="px-3 py-2 border font-mono text-teal-700">done</td>
                                <td class="px-3 py-2 border text-gray-600">Simpan <code>sso_id</code>/<code>sso_sync_version</code> ke user lokal</td>
                            </tr>
                            <tr>
                                <td class="px-3 py-2 border font-mono">409</td>
                                <td class="px-3 py-2 border font-mono text-yellow-700">conflict</td>
                                <td class="px-3 py-2 border text-gray-600">Detail respons disimpan di <code>last_response</code>; selesaikan di dashboard SSO / rapikan data lokal; tidak di-retry otomatis</td>
                            </tr>
                            <tr>
                                <td class="px-3 py-2 border font-mono">0, 401, 403, 408, 425, 429, 5xx</td>
                                <td class="px-3 py-2 border font-mono text-blue-700">pending (retry)</td>
                                <td class="px-3 py-2 border text-gray-600"><code>attempts+1</code> + backoff (30s·2^(n-1), maks 30 menit, atau <code>Retry-After</code>) dengan <strong>Idempotency-Key sama</strong>; berlanjut sampai SSO kembali</td>
                            </tr>
                            <tr>
                                <td class="px-3 py-2 border font-mono">404, 422, lainnya</td>
                                <td class="px-3 py-2 border font-mono text-red-700">failed</td>
                                <td class="px-3 py-2 border text-gray-600">Tidak di-retry; perbaiki data lokal lalu buat perubahan baru</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Konsekuensi --}}
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 text-sm text-yellow-800 space-y-1">
                <div><i class="fas fa-exclamation-triangle mr-1"></i><strong>Yang perlu disepakati:</strong></div>
                <ul class="list-disc pl-5 space-y-1 text-xs">
                    <li><strong>Tidak ada HTTP di request pengguna:</strong> CRUD user hanya menulis baris outbox; pengiriman dilakukan command terjadwal (eventual consistency, paling lambat satu siklus scheduler).</li>
                    <li><strong>Tahan gangguan:</strong> bila SSO mati, event tetap tersimpan dan dicoba ulang otomatis sampai SSO kembali; <code>Idempotency-Key</code> persisten per baris mencegah pengiriman ganda.</li>
                    <li><strong>Kegagalan worker tidak menghilangkan event:</strong> baris yang macet di <code>processing</code> dikembalikan ke <code>pending</code> setelah visibility timeout 5 menit; urutan per user dijaga.</li>
                    <li><strong>Tidak ada pull dua arah:</strong> perubahan dari SSO tidak ditarik otomatis; user SSO dikenali saat login lewat callback (<code>sso_id</code> → fallback <code>nik</code> → <code>email</code>).</li>
                    <li><strong>Anti-duplikasi:</strong> beberapa perubahan beruntun sebelum terkirim digabung (create+update → segarkan snapshot create; update+update → gabung <code>changes</code>; update+delete → jadi delete; create+delete → batal).</li>
                    <li><strong>Konflik (<code>409</code>)</strong> tidak diselesaikan klien: selesaikan di <a href="{{ route('sso.sync.conflicts.index') }}" class="underline font-medium">SSO → Sinkronisasi → Konflik</a>, lalu jalankan <code>sso:sync</code> lagi.</li>
                </ul>
            </div>

            {{-- Callback --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-2">6) Callback login SSO di klien (pencocokan user):</h3>
                <pre class="bg-gray-900 text-gray-100 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// Saat callback OAuth / login token: cari user lokal berurutan
// Data berasal dari SSO → tulis tanpa memicu outbox (tidak memantul balik).
$localUser = User::withoutSsoSync(function () use ($ssoUser) {
    $user = ! empty($ssoUser['id'])
        ? User::where('sso_id', $ssoUser['id'])-&gt;first()
        : null;
    $user ??= User::where('nik', $ssoUser['nik'] ?? null)-&gt;first();
    $user ??= ! empty($ssoUser['email'])
        ? User::where('email', $ssoUser['email'])-&gt;first()
        : null;

    if ($user) {
        $user-&gt;update([
            'sso_id' =&gt; $ssoUser['id'] ?? $user-&gt;sso_id,
            'sso_sync_version' =&gt; $ssoUser['sync_version'] ?? $user-&gt;sso_sync_version,
            'sso_synced_at' =&gt; now(),
            'name' =&gt; $ssoUser['name'],
            'email' =&gt; $ssoUser['email'] ?? $user-&gt;email,
            'username' =&gt; $ssoUser['username'] ?? $user-&gt;username,
        ]);

        return $user;
    }

    // Buat user lokal dari snapshot SSO (password acak)
    return User::create([
        'sso_id' =&gt; $ssoUser['id'] ?? null,
        'sso_sync_version' =&gt; $ssoUser['sync_version'] ?? null,
        'sso_synced_at' =&gt; now(),
        'nik' =&gt; $ssoUser['nik'] ?? null,
        'name' =&gt; $ssoUser['name'],
        'email' =&gt; $ssoUser['email'] ?? null,
        'username' =&gt; $ssoUser['username'] ?? null,
        'password' =&gt; bcrypt(Str::random(32)),
    ]);
});</code></pre>
            </div>

            <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 text-xs text-gray-600">
                <i class="fas fa-book mr-1"></i>
                Kontrak lengkap Sync API (konflik, idempotency, kode error, pola outbox) dan kode kit siap salin:
                <code>docs/sync-integration-guide.md</code> &amp; <code>docs/client-sync-kit/</code>.
            </div>
        </div>
    </div>

    {{-- Endpoint Referensi --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">6</span>
                Referensi Endpoint SSO
            </h2>
        </div>
        <div class="p-6 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="text-left px-4 py-2 text-xs font-semibold text-gray-500 uppercase border">Method</th>
                        <th class="text-left px-4 py-2 text-xs font-semibold text-gray-500 uppercase border">Endpoint</th>
                        <th class="text-left px-4 py-2 text-xs font-semibold text-gray-500 uppercase border">Keterangan</th>
                        <th class="text-left px-4 py-2 text-xs font-semibold text-gray-500 uppercase border">Auth</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach([
                        ['GET', '/oauth/authorize', 'Halaman consent / authorization screen', 'Session (harus login di SSO)'],
                        ['POST', '/oauth/token', 'Tukar auth code dengan access token / ambil token client_credentials', 'Client credentials (basic / form)'],
                        ['POST', '/oauth/token/refresh', 'Refresh access token', 'Client credentials + refresh token'],
                        ['GET', '/api/user', 'Ambil data user terautentikasi', 'Bearer access token'],
                        ['GET', '/api/sync/users', 'Pull perubahan user (opsional - tidak dipakai pada pola outbox default)', 'Bearer token client_credentials'],
                        ['POST', '/api/sync/users', 'Push create user ke SSO (wajib Idempotency-Key)', 'Bearer token client_credentials'],
                        ['PATCH', '/api/sync/users/{sso_id}', 'Push update user (three-way merge + optimistic locking)', 'Bearer token client_credentials'],
                        ['DELETE', '/api/sync/users/{sso_id}', 'Push delete user (tombstone)', 'Bearer token client_credentials'],
                    ] as [$method, $path, $desc, $auth])
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 border">
                            <span class="px-2 py-0.5 rounded text-xs font-bold
                                {{ $method === 'GET' ? 'bg-blue-100 text-blue-700' : 'bg-teal-100 text-teal-700' }}">
                                {{ $method }}
                            </span>
                        </td>
                        <td class="px-4 py-3 border font-mono text-xs">
                            <span class="text-gray-400">{{ config('app.url') }}</span>{{ $path }}
                        </td>
                        <td class="px-4 py-3 border text-gray-600 text-xs">{{ $desc }}</td>
                        <td class="px-4 py-3 border text-xs text-gray-500">{{ $auth }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- FAQ / Troubleshooting --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
            <h2 class="font-bold text-gray-800 text-lg flex items-center">
                <span class="w-7 h-7 bg-teal-600 text-white rounded-lg flex items-center justify-center text-sm font-bold mr-3">7</span>
                Troubleshooting & FAQ
            </h2>
        </div>
        <div class="p-6 space-y-4" x-data="{ open: null }">
            @php
            $faqs = [
                [
                    'q' => 'User diarahkan ke halaman Profil bukan ke sistem klien?',
                    'a' => 'Artinya akun user belum memiliki NIK atau username. Akun harus dilengkapi oleh admin di sistem SSO ini sebelum bisa login via SSO.',
                ],
                [
                    'q' => 'Error "Invalid state" saat callback?',
                    'a' => 'State CSRF tidak cocok. Pastikan sistem klien menyimpan state di session dan membandingkannya dengan benar. Periksa konfigurasi session di sistem klien.',
                ],
                [
                    'q' => 'Gagal tukar token (error 401 / invalid_client)?',
                    'a' => 'Periksa: (1) CLIENT_ID dan CLIENT_SECRET benar, (2) REDIRECT_URI di .env cocok persis dengan yang didaftarkan di SSO Clients, (3) Client belum dihapus/dicabut.',
                ],
                [
                    'q' => 'Apakah user bisa langsung masuk tanpa consent screen?',
                    'a' => 'Ya. Passport otomatis skip consent screen untuk client yang sama jika user sudah pernah approve. Untuk first-party client, bisa set skip_authorization = true di tabel oauth_clients.',
                ],
                [
                    'q' => 'Bagaimana cara logout dari semua sistem sekaligus?',
                    'a' => 'Saat ini setiap sistem memiliki session sendiri. Untuk global logout, setiap sistem klien perlu menghapus token dari Passport via DELETE /oauth/tokens/{id} dan menghapus session lokal.',
                ],
                [
                    'q' => 'User baru di sistem klien tidak muncul di SSO (sinkronisasi)?',
                    'a' => 'Periksa berurutan: (1) SSO_SYNC_ENABLED=true dan SSO_BASE_URL/SSO_CLIENT_ID/SSO_CLIENT_SECRET terisi di .env klien; (2) trait SyncsSsoUser sudah dipakai di model User dan migration sso_sync_outbox sudah dijalankan; (3) ada baris di tabel sso_sync_outbox — bila kosong, trait tidak menulis (SSO_SYNC_ENABLED false saat user dibuat, atau penulisan dibungkus withoutSsoSync); (4) scheduler menjalankan php artisan sso:sync tiap menit, atau jalankan manual: php artisan sso:sync; (5) periksa php artisan sso:sync --status dan storage/logs/laravel.log — baris pending dengan attempts naik berarti SSO tidak tersedia/kredensial salah; 403 sync_forbidden berarti flag belum aktif; 409 identity_exists berarti NIK/username/email sudah dipakai user lain di SSO.',
                ],
                [
                    'q' => 'Sinkronisasi menolak dengan 401 / 403 / 409 — apa artinya?',
                    'a' => '401 unauthenticated: token tidak valid atau secret salah (pastikan grant client_credentials dan secret tanpa spasi) — baris outbox otomatis dijadwalkan ulang. 403 sync_disabled: sinkronisasi client belum/tidak aktif di SSO. 403 sync_forbidden: flag operasi (can_create_users/can_update_users/can_delete_users) belum dicentang. 409 identity_exists: NIK/username/email bentrok dengan user lain di SSO — rapikan data lokal lalu edit ulang user. 409 conflict: field yang sama diubah di SSO dan klien — detail konflik tersimpan di baris outbox (last_response) dan tidak di-retry otomatis; selesaikan di SSO → Sinkronisasi → Konflik lalu jalankan php artisan sso:sync lagi.',
                ],
                [
                    'q' => 'SSO sedang mati saat user diubah — apakah perubahan hilang?',
                    'a' => 'Tidak. Perubahan user ditulis ke tabel sso_sync_outbox dalam transaksi database yang sama dengan perubahan user, lalu dikirim oleh php artisan sso:sync. Bila SSO tidak tersedia, baris tetap pending, attempts bertambah, dan dicoba ulang otomatis dengan backoff (30 detik, 1 menit, 2 menit, ... maksimum 30 menit) memakai Idempotency-Key yang sama sampai SSO kembali aktif. Kegagalan worker di tengah pengiriman juga tidak menghilangkan event: baris yang macet di status processing dikembalikan ke pending setelah 5 menit.',
                ],
                [
                    'q' => 'Apakah perlu menjalankan queue worker untuk sinkronisasi user?',
                    'a' => 'Tidak. Outbox ini tidak memakai Job/Queue — pengiriman hanya lewat Artisan Command sso:sync. Yang wajib berjalan adalah scheduler: php artisan schedule:work saat development, atau cron "* * * * * cd /path && php artisan schedule:run" di produksi (alternatif: cron langsung ke php artisan sso:sync). Tanpa scheduler, CRUD user tetap berjalan normal tetapi baris outbox menumpuk sebagai pending dan baru terkirim saat sso:sync dijalankan manual. Cek dengan php artisan schedule:list dan php artisan sso:sync --status.',
                ],
                [
                    'q' => 'Apakah password ikut disinkronkan?',
                    'a' => 'Tidak. Password tidak pernah dikirim ke maupun dari SSO (payload yang menyertakan field password ditolak 422). User hasil sinkronisasi di klien diberi password acak sehingga hanya bisa login lewat SSO.',
                ],
            ];
            @endphp

            @foreach($faqs as $i => $faq)
            <div class="border border-gray-200 rounded-xl overflow-hidden" x-data="{ open: false }">
                <button @click="open = !open" class="w-full flex items-center justify-between px-5 py-4 text-left hover:bg-gray-50 transition-colors">
                    <span class="text-sm font-medium text-gray-700">
                        <i class="fas fa-question-circle text-teal-500 mr-2"></i>
                        {{ $faq['q'] }}
                    </span>
                    <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200 flex-shrink-0 ml-3" :class="{ 'rotate-180': open }"></i>
                </button>
                <div x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
                     class="px-5 pb-4 text-sm text-gray-600 border-t border-gray-100 bg-gray-50 pt-3">
                    {{ $faq['a'] }}
                </div>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Tombol navigasi --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('sso.clients.index') }}" class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-600 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors shadow-sm">
            <i class="fas fa-plug mr-2"></i> SSO Clients
        </a>
        <span class="text-xs text-gray-400">Panduan Integrasi SSO — {{ config('app.name') }}</span>
    </div>

</div>
@endsection
