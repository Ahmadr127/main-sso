@extends('layouts.app')

@section('title', 'Panduan Integrasi SSO')

@section('content')
<div class="w-full max-w-full mx-auto py-6 px-2 sm:px-4">
    <div class="flex flex-col lg:flex-row gap-6 items-start">

        {{-- Side menu pintasan (kiri) --}}
        <aside class="w-full lg:w-80 xl:w-96 flex-shrink-0 lg:sticky lg:top-4 space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-sm"><i class="fas fa-folder-tree mr-2 text-teal-600"></i>Pintasan</h2>
                    <p class="text-[11px] text-gray-500 mt-1">Kontrak baku Sync API <code>POST /api/sync/reconcile</code></p>
                </div>
                <nav class="p-2 text-xs">
                    <a href="#sec-ketetapan" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700 font-semibold"><i class="fas fa-gavel w-4 mr-2 text-teal-600"></i>Ketetapan Integrasi (Wajib)</a>
                    <a href="#sec-prasyarat" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-list-check w-4 mr-2 text-gray-400"></i>1. Prasyarat (Main SSO)</a>
                    <a href="#sec-kontrak" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-table-columns w-4 mr-2 text-gray-400"></i>2. Kontrak Field &amp; Versi</a>
                    <a href="#sec-endpoint" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-right-left w-4 mr-2 text-gray-400"></i>3. Endpoint Reconcile</a>
                    <a href="#sec-password" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-key w-4 mr-2 text-gray-400"></i>3.1 Endpoint Ubah Password</a>
                    <a href="#sec-password-reset" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-rotate-left w-4 mr-2 text-gray-400"></i>3.2 Reset Password (Admin)</a>
                    <a href="#sec-merge" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-code-merge w-4 mr-2 text-gray-400"></i>4. Merge, First Link &amp; Konflik</a>
                    <div class="mt-2 mb-1 px-3 text-[10px] font-semibold uppercase tracking-wide text-gray-400">Implementasi klien</div>
                    <a href="#file-env" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-lines w-4 mr-2 text-gray-400"></i>.env</a>
                    <a href="#file-config" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>config/services.php</a>
                    <a href="#file-migration" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>migration</a>
                    <a href="#file-model" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>app/Models/User.php</a>
                    <a href="#file-web" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>routes/web.php (login SSO)</a>
                    <a href="#file-api-controller" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>Api/SsoController.php</a>
                    <a href="#file-command" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>Console/Commands/SsoSyncCommand.php</a>
                    <a href="#file-console" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>routes/console.php</a>
                    <a href="#file-password" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>ProfileController (ubah password)</a>
                    <a href="#file-password-reset" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>SsoPasswordService (admin reset)</a>
                    <div class="mt-2 mb-1 px-3 text-[10px] font-semibold uppercase tracking-wide text-gray-400">Operasional</div>
                    <a href="#sec-run" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700"><i class="fas fa-play w-4 mr-2 text-gray-400"></i>6. Menjalankan &amp; Verifikasi</a>
                    <a href="#sec-mapping" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700"><i class="fas fa-diagram-project w-4 mr-2 text-gray-400"></i>7. Pemetaan per Client</a>
                    <a href="#sec-gotcha" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700"><i class="fas fa-triangle-exclamation w-4 mr-2 text-gray-400"></i>8. Catatan / Gotcha</a>
                </nav>
            </div>
            <div class="bg-teal-50 border border-teal-200 rounded-xl p-3 text-[11px] text-teal-800 space-y-2">
                <p class="font-semibold"><i class="fas fa-shield-halved mr-1"></i> Aturan kunci</p>
                <p><strong>Role TIDAK disinkronkan.</strong> Setiap client mengatur role-nya sendiri (RBAC tiap aplikasi berbeda).</p>
                <p><strong>Password</strong> arah <strong>SSO &rarr; Klien</strong> (hash bcrypt). Client tidak boleh push password di payload sync; ubah password lewat <code>POST /api/sync/password</code>, reset oleh admin lewat <code>POST /api/sync/password/reset</code>.</p>
                <p><strong>organization_unit</strong> arah <strong>SSO &rarr; Klien</strong>.</p>
            </div>
        </aside>

        {{-- Konten utama --}}
        <main class="flex-1 min-w-0 space-y-6">

            <div class="bg-gradient-to-r from-teal-600 to-teal-700 rounded-2xl px-8 py-6 text-white shadow-lg">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold mb-1">Panduan Integrasi SSO + Sinkronisasi User</h1>
                        <p class="text-teal-100 text-sm">Kontrak baku integrasi klien dengan <code>main-sso</code> &mdash; login SSO, API login token, dan <strong>Sinkronisasi User Dua Arah</strong> (<code>POST /api/sync/reconcile</code>).</p>
                    </div>
                    <div class="text-right text-xs text-teal-200 flex-shrink-0">
                        <div>SSO Provider: <strong class="text-white">{{ config('app.name') }}</strong></div>
                        <div class="mt-1">Base URL: <code class="bg-teal-800 px-1.5 py-0.5 rounded">{{ rtrim(config('app.url'), '/') }}</code></div>
                    </div>
                </div>
            </div>

            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-sm text-blue-800">
                <p class="font-semibold mb-1"><i class="fas fa-info-circle mr-1"></i> Apa yang dicakup panduan ini</p>
                <ul class="list-disc ml-5 space-y-1">
                    <li><strong>Browser SSO</strong> (OAuth2 Authorization Code) &mdash; user klik "Login via SSO".</li>
                    <li><strong>API SSO login</strong> (token exchange) &mdash; app/mobile kirim access token SSO ke API klien (<code>POST /api/sso-login</code>).</li>
                    <li><strong>Sinkronisasi user 2 arah (reconcile)</strong> &mdash; push/pull metadata user via <code>POST /api/sync/reconcile</code> + scheduler.</li>
                    <li><strong>Ubah password terpusat</strong> &mdash; client meneruskan permintaan ganti password ke SSO via <code>POST /api/sync/password</code>; hash baru otomatis tersinkron ke client lain.</li>
                    <li><strong>Field tersinkron</strong>: <code>name, nik, username, email, password, organization_unit</code>. <strong>Role tidak pernah disinkronkan.</strong></li>
                </ul>
            </div>

            {{-- ============================ KETETAPAN ============================ --}}
            <div id="sec-ketetapan" class="bg-white rounded-xl border-2 border-teal-300 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-teal-100 bg-teal-50">
                    <h2 class="font-bold text-teal-900 text-lg"><i class="fas fa-gavel mr-2"></i>Ketetapan Integrasi (Aturan Baku)</h2>
                    <p class="text-xs text-teal-700 mt-1">Aturan berikut <strong>tidak boleh dilanggar</strong> oleh implementasi client mana pun. Bila ada perbedaan dengan kode lama, panduan ini yang berlaku.</p>
                </div>
                <div class="p-6 text-sm text-gray-700">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">#</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Ketetapan</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Konsekuensi bila dilanggar</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K1</td>
                                    <td class="px-3 py-2"><strong>Role tidak pernah disinkronkan</strong> (dua arah). Client menolak/mengabaikan <code>role</code> pada payload dan tidak membaca role dari snapshot/API SSO.</td>
                                    <td class="px-3 py-2">Eskalasi hak akses: role lokal (mis. <code>Superadmin</code>) tertimpa role SSO (<code>admin</code>/<code>staff</code>).</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K2</td>
                                    <td class="px-3 py-2"><strong>Password hanya SSO &rarr; Client.</strong> Client menarik hash bcrypt dari snapshot/API SSO dan <strong>tidak pernah</strong> mengirim <code>password</code> di <code>push</code>. Perubahan password dilakukan <strong>melalui SSO</strong> (<code>POST /api/sync/password</code> untuk self-service, <code>POST /api/sync/password/reset</code> untuk admin); client tidak pernah menulis/meng-hash password sendiri.</td>
                                    <td class="px-3 py-2">Password SSO tertimpa password lokal yang basi/acak; login SSO gagal; perubahan password tidak menular ke client lain.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K3</td>
                                    <td class="px-3 py-2"><strong>SSO = source of truth</strong> untuk <code>name, nik, username, email, password, organization_unit</code>.</td>
                                    <td class="px-3 py-2">Data SSO tertimpa data lokal pra-sinkronisasi.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K4</td>
                                    <td class="px-3 py-2"><strong>First link tidak boleh menimpa SSO dan tidak boleh membuat konflik.</strong> Push dengan <code>sso_id = null</code> <em>dan</em> <code>base_version = null</code> dijawab <code>linked</code> + snapshot server; client langsung memakai snapshot itu.</td>
                                    <td class="px-3 py-2">Ratusan konflik palsu pada sinkronisasi awal; data SSO rusak.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K5</td>
                                    <td class="px-3 py-2"><strong>Saat push berstatus <code>conflict</code>, client tidak boleh mengubah apa pun</strong> (data maupun <code>sso_sync_version</code>) dan <strong>tidak boleh menerapkan snapshot server</strong> untuk user tersebut pada siklus itu.</td>
                                    <td class="px-3 py-2">Perubahan lokal hilang sebelum admin memutuskan; atau konflik berulang tanpa henti (ping-pong).</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K6</td>
                                    <td class="px-3 py-2"><strong>Satu konflik terbuka per (client, user, operasi).</strong> Push berulang hanya memperbarui baris konflik yang sama (dijaga partial unique index).</td>
                                    <td class="px-3 py-2">Daftar konflik menumpuk (ratusan baris untuk satu user).</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K7</td>
                                    <td class="px-3 py-2"><strong>Konflik hanya untuk field yang benar-benar bertabrakan</strong> (three-way merge memakai base per client). Perubahan di field berbeda digabung otomatis.</td>
                                    <td class="px-3 py-2">Konflik palsu pada field yang tidak berubah di kedua sisi.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K8</td>
                                    <td class="px-3 py-2"><strong>Keputusan konflik milik admin SSO</strong> (menu Konflik Sinkronisasi). Setelah diputuskan, <code>sync_version</code> server naik dan client menarik snapshot hasilnya pada siklus berikutnya.</td>
                                    <td class="px-3 py-2">Konflik tidak pernah selesai; data client dan server berbeda selamanya.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K9</td>
                                    <td class="px-3 py-2"><strong>Snapshot diterapkan idempotent</strong> berdasarkan <code>sso_id + sync_version</code>. Snapshot dengan versi &le; versi lokal boleh diabaikan.</td>
                                    <td class="px-3 py-2">Data lama menimpa data baru saat urutan pull tidak monoton.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K10</td>
                                    <td class="px-3 py-2"><strong>Unit organisasi yang tidak dikenal SSO tidak boleh menggagalkan item.</strong> Pada create, user tetap dibuat tanpa unit dan hasil membawa <code>warnings</code>. Pada update, <code>organization_unit</code> dari client tidak pernah di-merge.</td>
                                    <td class="px-3 py-2">Item gagal total &amp; user tidak pernah tertaut hanya karena beda granularitas unit.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K11</td>
                                    <td class="px-3 py-2"><strong>Soft delete = tombstone.</strong> <code>deleted_at</code> terisi berarti soft delete; selalu cocokkan user dengan <code>withTrashed()</code>.</td>
                                    <td class="px-3 py-2">User terhapus dibuat ulang (duplikat) &amp; riwayat terbelah.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-500">K12</td>
                                    <td class="px-3 py-2"><strong>Scheduler wajib jalan</strong> (<code>php artisan schedule:work</code> di dev, cron <code>schedule:run</code> tiap menit di server). <strong>Tanpa queue worker, tanpa tabel outbox.</strong></td>
                                    <td class="px-3 py-2">Sinkronisasi tidak pernah berjalan otomatis.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ============================ 1. PRASYARAT ============================ --}}
            <div id="sec-prasyarat" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">1. Prasyarat (di Main SSO)</h2>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
                    <ol class="list-decimal ml-5 space-y-2">
                        <li>Daftarkan sistem klien di menu <a href="{{ route('sso.clients.index') }}" class="text-teal-600 underline font-medium">SSO Clients</a>. Simpan <strong>Client ID</strong> dan <strong>Client Secret</strong> (secret hanya tampil sekali).</li>
                        <li>Isi <strong>Redirect URI</strong> persis sama dengan callback klien. Contoh: <code class="bg-gray-100 px-1 rounded">http://127.0.0.1:8001/auth/sso-callback</code>.</li>
                        <li>Buka menu <a href="{{ route('sso.sync.clients.index') }}" class="text-teal-600 underline font-medium">Klien Sinkronisasi</a>, aktifkan <em>Aktifkan Sinkronisasi</em> beserta flag <code>can_create_users</code>, <code>can_update_users</code>, <code>can_delete_users</code> sesuai kebutuhan. Flag <code>can_reset_passwords</code> terpisah dan hanya diaktifkan bila admin client memang boleh mereset password user lain (&sect;3.2). Mengaktifkan akan menambahkan grant <code>client_credentials</code>; menonaktifkan mencabut token yang beredar.</li>
                        <li>Pastikan user SSO punya identitas yang dipakai klien (minimal <strong>NIK</strong> / email / username).</li>
                    </ol>
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 text-yellow-800">
                        <i class="fas fa-exclamation-triangle mr-1"></i> Redirect URI harus <strong>match persis</strong> (scheme/host/port/path). Jika berbeda, token exchange akan gagal.
                    </div>
                </div>
            </div>

            {{-- ============================ 2. KONTRAK ============================ --}}
            <div id="sec-kontrak" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">2. Kontrak Field &amp; Versi</h2>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Field</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Disinkronkan?</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Arah</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr><td class="px-3 py-2 font-mono">name</td><td class="px-3 py-2 text-green-700 font-semibold">Ya</td><td class="px-3 py-2">dua arah</td><td class="px-3 py-2">String, wajib.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">nik</td><td class="px-3 py-2 text-green-700 font-semibold">Ya</td><td class="px-3 py-2">dua arah</td><td class="px-3 py-2">Nullable. Kunci identitas utama (unik di SSO).</td></tr>
                                <tr><td class="px-3 py-2 font-mono">username</td><td class="px-3 py-2 text-green-700 font-semibold">Ya</td><td class="px-3 py-2">dua arah</td><td class="px-3 py-2">Wajib, unik.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">email</td><td class="px-3 py-2 text-green-700 font-semibold">Ya</td><td class="px-3 py-2">dua arah</td><td class="px-3 py-2">Wajib, unik, format email.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">password</td><td class="px-3 py-2 text-green-700 font-semibold">Ya</td><td class="px-3 py-2">SSO &rarr; Client</td><td class="px-3 py-2">Hash bcrypt; dibandingkan apa adanya. Client <strong>tidak</strong> push password (K2); perubahan lewat <code>POST /api/sync/password</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">organization_unit</td><td class="px-3 py-2 text-green-700 font-semibold">Ya</td><td class="px-3 py-2">SSO &rarr; Client</td><td class="px-3 py-2">Dikirim sebagai <strong>kode</strong> unit. Client memetakan ke unit lokal; kode tak dikenal diabaikan.</td></tr>
                                <tr class="bg-red-50"><td class="px-3 py-2 font-mono font-bold">role</td><td class="px-3 py-2 text-red-700 font-bold">TIDAK</td><td class="px-3 py-2">&mdash;</td><td class="px-3 py-2">Dikelola lokal oleh tiap client. Bila tetap dikirim client lama, nilainya <strong>diabaikan</strong> (bukan 422).</td></tr>
                                <tr><td class="px-3 py-2 font-mono">sync_version</td><td class="px-3 py-2">Metadata</td><td class="px-3 py-2">SSO &rarr; Client</td><td class="px-3 py-2">Integer, mulai 1. Naik +1 setiap perubahan efektif pada field tersinkron (termasuk soft delete/restore).</td></tr>
                                <tr><td class="px-3 py-2 font-mono">deleted_at</td><td class="px-3 py-2">Metadata</td><td class="px-3 py-2">dua arah</td><td class="px-3 py-2">Tombstone soft delete (K11).</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="text-gray-600">Snapshot user yang dikirim SSO (di <code>data[]</code> pull dan <code>results[].data</code>):</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>{
  "sso_id": 42,
  "name": "Budi Santoso",
  "nik": "3201010101010001",
  "username": "budi",
  "email": "budi@example.test",
  "password": "$2y$12$....",                     // hash bcrypt; JANGAN ditampilkan/di-log
  "organization_unit": { "id": 3, "code": "KEU", "name": "KEUANGAN", "type": "department" },
  "sync_version": 4,
  "updated_at": "2026-12-18T09:30:00+00:00",
  "deleted_at": null
}</code></pre>
                    <p class="text-xs text-gray-500">Tidak ada field <code>role</code> di snapshot. Bila kode lama masih membaca <code>$snapshot['role']</code>, hapus pembacaan itu (K1).</p>
                </div>
            </div>

            {{-- ============================ 3. ENDPOINT ============================ --}}
            <div id="sec-endpoint" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">3. Endpoint Reconcile: <span class="font-mono text-base">POST /api/sync/reconcile</span></h2>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <p><strong>Autentikasi:</strong> Bearer token OAuth2 grant <code>client_credentials</code> (token user/personal ditolak <code>401</code>). Ambil token (form-encoded):</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>POST /oauth/token
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials&amp;client_id=&lt;CLIENT_ID&gt;&amp;client_secret=&lt;CLIENT_SECRET&gt;&amp;scope=

# Respons 200: { "access_token": "...", "token_type": "Bearer", "expires_in": 86400 }
# Cache token sampai mendekati expires_in. Rate limit: 60 request/menit per client (429 + Retry-After).</code></pre>

                    <p>Satu panggilan = <strong>push</strong> perubahan lokal + <strong>pull</strong> perubahan SSO:</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>POST /api/sync/reconcile
Authorization: Bearer &lt;token&gt;
Content-Type: application/json

{
  "cursor": "&lt;meta.next_cursor sebelumnya, atau null&gt;",
  "limit": 100,
  "push": [
    {
      "sso_id": 42,                 // null untuk user lokal yang belum tertaut
      "base_version": 3,            // null HANYA saat first link (lihat K4)
      "deleted": false,
      "data": {
        "name": "Budi Santoso",
        "nik": "3201010101010001",
        "username": "budi",
        "email": "budi@example.test",
        "organization_unit": "KEU"  // kode unit (opsional); TANPA role, TANPA password
      }
    }
  ]
}</code></pre>
                    <ul class="list-disc ml-5 space-y-1 text-xs text-gray-600">
                        <li><code>limit</code>: jumlah maksimum item <em>pull</em> (default 200, maks 500).</li>
                        <li><code>push</code>: maksimum 200 item per panggilan.</li>
                        <li>Field tak dikenal di <code>data</code> &rarr; item <code>failed</code> (<code>validation_failed</code>). Field <code>role</code> dari client lama <strong>diabaikan diam-diam</strong>.</li>
                    </ul>

                    <p>Respons <code>200</code>:</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>{
  "data": [ { "sso_id": 7, "name": "Ani", "...": "...", "sync_version": 2, "deleted_at": null } ],
  "meta": { "next_cursor": "eyJ1Ijoi...In0", "has_more": false, "server_time": "2026-12-18T09:31:00+00:00" },
  "results": [
    { "index": 0, "operation": "update", "status": "succeeded", "code": "updated",
      "data": { "sso_id": 42, "sync_version": 4, "...": "..." } },
    { "index": 1, "operation": "update", "status": "conflict", "code": "conflict",
      "details": { "code": "conflict", "message": "Data user telah berubah di server SSO.",
                   "conflict_id": 17, "server_version": 2, "conflicting_fields": ["email"],
                   "server_values": { "email": "budi@rsazra.co.id" } } }
  ]
}</code></pre>

                    <p class="font-semibold text-gray-800">Arti <code>results[*]</code> (wajib ditangani client):</p>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">status / code</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Artinya</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Yang harus dilakukan client</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr><td class="px-3 py-2 font-mono">succeeded / created</td><td class="px-3 py-2">User baru dibuat di SSO.</td><td class="px-3 py-2">Simpan <code>sso_id</code> + <code>sync_version</code> dari <code>data</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">succeeded / updated</td><td class="px-3 py-2">Perubahan client diterapkan ke SSO.</td><td class="px-3 py-2">Terapkan <code>data</code> (snapshot server) ke user lokal.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">succeeded / unchanged</td><td class="px-3 py-2">Tidak ada perbedaan dengan server.</td><td class="px-3 py-2">Perbarui <code>sso_sync_version</code> ke nilai <code>data.sync_version</code>.</td></tr>
                                <tr class="bg-teal-50"><td class="px-3 py-2 font-mono">succeeded / linked</td><td class="px-3 py-2">First link (K4): user lokal ditautkan ke user SSO yang cocok.</td><td class="px-3 py-2"><strong>Wajib</strong> terapkan <code>data</code> (snapshot server) ke user lokal.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">succeeded / deleted</td><td class="px-3 py-2">User di-soft-delete di SSO.</td><td class="px-3 py-2">Soft delete user lokal.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">succeeded / noop</td><td class="px-3 py-2">Delete untuk user yang tidak ada di SSO.</td><td class="px-3 py-2">Tidak ada aksi.</td></tr>
                                <tr class="bg-amber-50"><td class="px-3 py-2 font-mono">conflict / conflict</td><td class="px-3 py-2">Field yang sama diubah di kedua sisi. Detail di <code>details</code>.</td><td class="px-3 py-2"><strong>Jangan ubah apa pun</strong> (K5). Catat log; tunggu admin SSO memutuskan.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">failed / identity_exists</td><td class="px-3 py-2">NIK/username/email bentrok (<code>existing_sso_id</code>, <code>field</code>).</td><td class="px-3 py-2">Tautkan user lokal ke <code>existing_sso_id</code>, kirim ulang siklus berikutnya.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">failed / sync_forbidden</td><td class="px-3 py-2">Flag izin operasi client tidak aktif.</td><td class="px-3 py-2">Minta admin mengaktifkan flag di menu Klien Sinkronisasi.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">failed / validation_failed</td><td class="px-3 py-2">Data tidak valid (field wajib kosong, field asing, unit/role tak dikenal, dsb).</td><td class="px-3 py-2">Perbaiki data lokal; catat <code>details.errors</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">failed / invalid_base_version</td><td class="px-3 py-2"><code>base_version</code> melebihi versi server.</td><td class="px-3 py-2">Tarik snapshot dulu (pull), baru push ulang.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="text-xs text-gray-600">Kode error level request: <code>401 unauthenticated</code>, <code>403 sync_disabled</code>, <code>422 validation_failed</code>, <code>429</code> (rate limit), <code>503 signing_key_unavailable</code>. Error per-item tetap dikirim dengan HTTP 200.</p>
                </div>
            </div>

            {{-- ============================ 3.1 UBAH PASSWORD ============================ --}}
            <div id="sec-password" class="bg-white rounded-xl border-2 border-amber-300 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-amber-100 bg-amber-50">
                    <h2 class="font-bold text-amber-900 text-lg"><i class="fas fa-key mr-2"></i>3.1 Endpoint Ubah Password: <span class="font-mono text-base">POST /api/sync/password</span></h2>
                    <p class="text-xs text-amber-700 mt-1">Satu-satunya jalur perubahan password yang benar (K2). Password <strong>tidak pernah</strong> dikirim lewat <code>push</code> reconcile.</p>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs text-amber-900">
                        <p class="font-semibold mb-1"><i class="fas fa-circle-info mr-1"></i> Kenapa harus lewat SSO?</p>
                        <p>Sync API memakai token mesin (<code>client_credentials</code>) — kalau client boleh menulis password langsung, client mana pun bisa menimpa password user SSO lain tanpa membuktikan tahu password lama. Endpoint ini mewajibkan <strong>password lama</strong> sebagai bukti identitas, lalu SSO yang menyimpan hash dan menaikkan <code>sync_version</code>. Client lain menarik hash baru otomatis lewat <code>sso:sync</code> (±1 menit).</p>
                    </div>

                    <p><strong>Autentikasi:</strong> Bearer token <code>client_credentials</code> (sama dengan reconcile) + flag <code>can_update_users</code> aktif untuk client tersebut.</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>POST /api/sync/password
Authorization: Bearer &lt;token&gt;
Content-Type: application/json

{
  "sso_id": 42,
  "current_password": "password-lama-user",
  "password": "password-baru-user",
  "password_confirmation": "password-baru-user"
}</code></pre>

                    <p>Respons <code>200</code>:</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>{
  "status": "success",
  "message": "Password berhasil diubah di SSO.",
  "data": {
    "sso_id": 42,
    "sync_version": 5,
    "password": "$2y$12$...."   // hash baru; JANGAN ditampilkan/di-log
  }
}</code></pre>
                    <p class="text-xs text-gray-500">Simpan <code>data.password</code> + <code>data.sync_version</code> ke user lokal agar kredensial langsung sama tanpa menunggu siklus sync berikutnya (cast <code>hashed</code> Laravel 12 idempotent untuk hash bcrypt).</p>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">HTTP / code</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Artinya</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Yang harus dilakukan client</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr><td class="px-3 py-2 font-mono">200 success</td><td class="px-3 py-2">Password diganti di SSO, <code>sync_version</code> naik.</td><td class="px-3 py-2">Simpan hash + <code>sso_sync_version</code> dari <code>data</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">422 invalid_current_password</td><td class="px-3 py-2">Password lama tidak cocok.</td><td class="px-3 py-2">Tampilkan pesan ke user (<code>errors.current_password</code>).</td></tr>
                                <tr><td class="px-3 py-2 font-mono">422 validation_failed</td><td class="px-3 py-2">Field wajib kosong / password &lt; 8 karakter / konfirmasi tidak sama.</td><td class="px-3 py-2">Tampilkan <code>errors</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">403 sync_forbidden</td><td class="px-3 py-2">Flag <code>can_update_users</code> client tidak aktif.</td><td class="px-3 py-2">Minta admin mengaktifkan flag di menu Klien Sinkronisasi.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">404 user_not_found</td><td class="px-3 py-2">User SSO tidak ada / sudah dihapus.</td><td class="px-3 py-2">Jangan retry; tampilkan pesan.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">401 / 403 sync_disabled</td><td class="px-3 py-2">Token tidak valid / sinkronisasi client nonaktif.</td><td class="px-3 py-2">Ambil token baru; cek pengaturan client.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-teal-50 border border-teal-200 rounded-lg p-3 text-xs text-teal-800">
                        <p class="font-semibold mb-1"><i class="fas fa-list-check mr-1"></i> Alur wajib di client</p>
                        <ol class="list-decimal ml-5 space-y-1">
                            <li>Form ubah password: minta <strong>password lama</strong>, password baru, konfirmasi.</li>
                            <li>Jangan <code>Hash::make</code> dan jangan menulis <code>users.password</code> secara lokal.</li>
                            <li>Panggil <code>POST /api/sync/password</code> dengan <code>sso_id</code> user + password lama/baru.</li>
                            <li>Bila sukses: tulis hash dari <code>data.password</code> + <code>sso_sync_version</code> dari <code>data.sync_version</code> ke baris user lokal.</li>
                            <li>Bila gagal: jangan ubah apa pun di lokal.</li>
                        </ol>
                    </div>
                </div>
            </div>

            {{-- ============================ 3.2 RESET PASSWORD ADMIN ============================ --}}
            <div id="sec-password-reset" class="bg-white rounded-xl border-2 border-rose-300 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-rose-100 bg-rose-50">
                    <h2 class="font-bold text-rose-900 text-lg"><i class="fas fa-rotate-left mr-2"></i>3.2 Reset Password oleh Admin: <span class="font-mono text-base">POST /api/sync/password/reset</span></h2>
                    <p class="text-xs text-rose-700 mt-1">Khusus admin client (mis. saat membuat user baru). Tanpa password lama, dilindungi flag terpisah <code>can_reset_passwords</code>.</p>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <div class="bg-rose-50 border border-rose-200 rounded-lg p-3 text-xs text-rose-900">
                        <p class="font-semibold mb-1"><i class="fas fa-triangle-exclamation mr-1"></i> Bedanya dengan &sect;3.1</p>
                        <p>Endpoint ini <strong>tidak memverifikasi password lama</strong> &mdash; siapa pun yang memegang token client dengan flag ini bisa menetapkan password user mana pun. Karena itu flag <code>can_reset_passwords</code> <strong>terpisah</strong> dari <code>can_update_users</code>: aktifkan hanya untuk client yang memang mengelola akun (admin create user). Setiap pemakaian dicatat di audit log (<code>user.password_reset</code>).</p>
                    </div>

                    <p><strong>Autentikasi:</strong> Bearer token <code>client_credentials</code> + flag <code>can_reset_passwords</code> aktif untuk client tersebut.</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>POST /api/sync/password/reset
Authorization: Bearer &lt;token&gt;
Content-Type: application/json

{
  "sso_id": 42,
  "password": "password-baru-user",
  "password_confirmation": "password-baru-user"
}</code></pre>

                    <p>Respons <code>200</code>:</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>{
  "status": "success",
  "message": "Password berhasil direset di SSO.",
  "data": {
    "sso_id": 42,
    "sync_version": 6,
    "password": "$2y$12$...."   // hash baru; JANGAN ditampilkan/di-log
  }
}</code></pre>
                    <p class="text-xs text-gray-500">Sama seperti &sect;3.1: simpan <code>data.password</code> + <code>data.sync_version</code> ke baris user lokal agar kredensial langsung sama.</p>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">HTTP / code</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Artinya</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Yang harus dilakukan client</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr><td class="px-3 py-2 font-mono">200 success</td><td class="px-3 py-2">Password direset di SSO, <code>sync_version</code> naik.</td><td class="px-3 py-2">Simpan hash + <code>sso_sync_version</code> dari <code>data</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">422 validation_failed</td><td class="px-3 py-2">Field wajib kosong / password &lt; 8 karakter / konfirmasi tidak sama.</td><td class="px-3 py-2">Tampilkan <code>errors</code>.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">403 sync_forbidden</td><td class="px-3 py-2">Flag <code>can_reset_passwords</code> client tidak aktif.</td><td class="px-3 py-2">Minta admin SSO mengaktifkan flag di menu Klien Sinkronisasi.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">404 user_not_found</td><td class="px-3 py-2">User SSO tidak ada / sudah dihapus.</td><td class="px-3 py-2">Jangan retry; tampilkan pesan.</td></tr>
                                <tr><td class="px-3 py-2 font-mono">401 / 403 sync_disabled</td><td class="px-3 py-2">Token tidak valid / sinkronisasi client nonaktif.</td><td class="px-3 py-2">Ambil token baru; cek pengaturan client.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-teal-50 border border-teal-200 rounded-lg p-3 text-xs text-teal-800">
                        <p class="font-semibold mb-1"><i class="fas fa-list-check mr-1"></i> Pola admin create user di client</p>
                        <ol class="list-decimal ml-5 space-y-1">
                            <li>Buat user lokal (tanpa menulis password) lalu push ke SSO lewat <code>reconcile</code> untuk mendapatkan <code>sso_id</code>.</li>
                            <li>Panggil <code>POST /api/sync/password/reset</code> dengan <code>sso_id</code> + password awal yang diisi admin.</li>
                            <li>Simpan hash + <code>sso_sync_version</code> dari respons ke baris user lokal.</li>
                            <li>Jika flag belum aktif (403), simpan user tanpa password lokal dan minta admin SSO mengaktifkan flag / reset password di SSO.</li>
                        </ol>
                    </div>
                </div>
            </div>

            {{-- ============================ 4. MERGE ============================ --}}
            <div id="sec-merge" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">4. Merge, First Link &amp; Konflik</h2>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">

                    <div class="border border-teal-200 bg-teal-50 rounded-lg p-4">
                        <p class="font-semibold text-teal-900 mb-1"><i class="fas fa-link mr-1"></i> First link (K4)</p>
                        <p class="text-teal-800 text-xs">Push dengan <code>sso_id = null</code> <strong>dan</strong> <code>base_version = null</code> dianggap first link. Server mencocokkan identitas (<code>sso_id</code> &rarr; <code>nik</code> &rarr; <code>username</code> &rarr; <code>email</code>), lalu mengembalikan <code>code: linked</code> beserta snapshot server <strong>tanpa</strong> menimpa SSO dan <strong>tanpa</strong> membuat konflik. Client wajib menerapkan snapshot itu.</p>
                    </div>

                    <div>
                        <p class="font-semibold text-gray-800 mb-1">Three-way merge per field (K7)</p>
                        <p class="text-xs text-gray-600 mb-2">Server menyimpan <em>base</em> per client per user (nilai field yang terakhir diketahui client). Untuk setiap field yang berbeda dari server:</p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                                <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                    <tr>
                                        <th class="px-3 py-2 text-left border-b border-gray-200">Server berubah sejak base?</th>
                                        <th class="px-3 py-2 text-left border-b border-gray-200">Client berubah sejak base?</th>
                                        <th class="px-3 py-2 text-left border-b border-gray-200">Hasil</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr><td class="px-3 py-2">Tidak</td><td class="px-3 py-2">Ya</td><td class="px-3 py-2 text-green-700 font-semibold">Perubahan client diterapkan</td></tr>
                                    <tr><td class="px-3 py-2">Ya</td><td class="px-3 py-2">Tidak</td><td class="px-3 py-2 text-gray-700 font-semibold">Pakai nilai server (tanpa konflik)</td></tr>
                                    <tr><td class="px-3 py-2">Ya</td><td class="px-3 py-2">Ya</td><td class="px-3 py-2 text-red-700 font-semibold">Konflik (hanya field ini)</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="text-xs text-gray-500 mt-2">Tanpa base (client baru/versi lama): field yang berbeda dianggap konflik bila <code>base_version &lt; sync_version</code> server; bila <code>base_version &ge; sync_version</code>, perubahan client diterapkan.</p>
                    </div>

                    <div>
                        <p class="font-semibold text-gray-800 mb-1">Siklus konflik &amp; resolusi (K5, K6, K8)</p>
                        <ol class="list-decimal ml-5 space-y-1 text-xs text-gray-600">
                            <li>Client push data yang bertabrakan &rarr; SSO membuat/memperbarui <strong>satu</strong> baris konflik (<code>status=open</code>) dan mengembalikan <code>conflict</code>.</li>
                            <li>Client <strong>tidak mengubah apa pun</strong>, dan <strong>melewati</strong> user itu saat menerapkan <code>data[]</code> pull pada siklus yang sama.</li>
                            <li>Admin membuka <a href="{{ route('sso.sync.conflicts.index') }}" class="text-teal-600 underline font-medium">Konflik Sinkronisasi</a> dan memilih <strong>Gunakan Data SSO</strong> atau <strong>Gunakan Data Client</strong> (bisa per item, terpilih, atau semua konflik terbuka).</li>
                            <li>Resolusi menaikkan <code>sync_version</code> server bila perlu, menutup konflik lain yang masih terbuka untuk (client, user) yang sama, dan mencatat audit log.</li>
                            <li>Client menarik snapshot terbaru pada siklus berikutnya; <code>base</code> client ikut diperbarui sehingga konflik yang sama tidak terbuka lagi.</li>
                        </ol>
                        <p class="text-xs text-gray-500 mt-2">Bila client mengirim ulang data basi yang persis sama setelah admin memilih "Gunakan Data SSO", server menjawab <code>unchanged</code> + snapshot server (loop-breaker) agar client berhenti mengulang.</p>
                    </div>
                </div>
            </div>

            {{-- ============================ 5. IMPLEMENTASI ============================ --}}
            <div id="file-env" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.1 <span class="font-mono text-base">.env</span> / <span class="font-mono text-base">.env.example</span></h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>SSO_BASE_URL={{ rtrim(config('app.url'), '/') }}
SSO_CLIENT_ID=&lt;client_id_dari_sso&gt;
SSO_CLIENT_SECRET=&lt;client_secret_dari_sso&gt;
# HARUS sama persis dengan Redirect URI yang didaftarkan di SSO
SSO_REDIRECT_URI=http://127.0.0.1:8001/auth/sso-callback
SSO_SYNC_ENABLED=true
# Role lokal default untuk user BARU hasil pull/login SSO (role user lama tidak diubah)
SSO_DEFAULT_ROLE=staff</code></pre>
                    <p class="text-xs text-gray-500 mt-2"><code>SSO_DEFAULT_ROLE</code> harus berisi nama role yang benar-benar ada di aplikasi klien.</p>
                </div>
            </div>

            <div id="file-config" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.2 <span class="font-mono text-base">config/services.php</span></h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>'sso' =&gt; [
    'base_url'      =&gt; env('SSO_BASE_URL'),
    'client_id'     =&gt; env('SSO_CLIENT_ID'),
    'client_secret' =&gt; env('SSO_CLIENT_SECRET'),
    'redirect_uri'  =&gt; env('SSO_REDIRECT_URI'),
    'sync_enabled'  =&gt; (bool) env('SSO_SYNC_ENABLED', false),
    'default_role'  =&gt; env('SSO_DEFAULT_ROLE'),
],</code></pre>
                </div>
            </div>

            <div id="file-migration" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.3 <span class="font-mono text-base">database/migrations/*_add_sso_sync_columns_to_users_table.php</span></h2>
                </div>
                <div class="p-6 text-sm space-y-2">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>Schema::table('users', function (Blueprint $table) {
    $table-&gt;unsignedBigInteger('sso_id')-&gt;nullable()-&gt;unique()-&gt;after('id');
    $table-&gt;unsignedBigInteger('sso_sync_version')-&gt;nullable()-&gt;after('sso_id');
    $table-&gt;timestamp('sso_synced_at')-&gt;nullable()-&gt;after('sso_sync_version');
    $table-&gt;softDeletes(); // deleted_at (tombstone sinkronisasi)
});</code></pre>
                    <p class="text-gray-500 text-xs">Jalankan: <code class="bg-gray-100 px-1 rounded">php artisan migrate</code>. <strong>Tidak ada</strong> kolom role yang perlu ditambahkan — role tetap kolom/pivot lokal yang sudah ada.</p>
                </div>
            </div>

            <div id="file-model" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.4 <span class="font-mono text-base">app/Models/User.php</span></h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'nik', 'username', 'email', 'password', 'role_id',
        'sso_id', 'sso_sync_version', 'sso_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' =&gt; 'datetime',
            'password'          =&gt; 'hashed', // Laravel 12: idempotent untuk hash bcrypt/argon
            'sso_sync_version'  =&gt; 'integer',
            'sso_synced_at'     =&gt; 'datetime',
        ];
    }
}</code></pre>
                </div>
            </div>

            <div id="file-web" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.5 <span class="font-mono text-base">routes/web.php</span> (Browser SSO)</h2>
                </div>
                <div class="p-6 space-y-4 text-sm">
                    <p class="text-gray-600">Redirect ke SSO, lalu callback untuk tukar <code>code</code> &rarr; <code>access_token</code> &rarr; ambil <code>/api/user</code> &rarr; login lokal.</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>Route::get('/auth/sso/redirect', function (Request $request) {
    $state = Str::random(40);
    $request-&gt;session()-&gt;put('sso_state', $state);
    $query = http_build_query([
        'client_id' =&gt; config('services.sso.client_id'),
        'redirect_uri' =&gt; config('services.sso.redirect_uri'),
        'response_type' =&gt; 'code',
        'scope' =&gt; '',
        'state' =&gt; $state,
    ]);
    return redirect(rtrim((string) config('services.sso.base_url'), '/') . '/oauth/authorize?' . $query);
})-&gt;middleware('web')-&gt;name('auth.sso.redirect');

$ssoCallback = function (Request $request) {
    $expected = $request-&gt;session()-&gt;pull('sso_state');
    if ($request-&gt;filled('state') &amp;&amp; $expected) {
        abort_unless(hash_equals($expected, (string) $request-&gt;state), 419, 'Invalid SSO state.');
    }
    $base = rtrim((string) config('services.sso.base_url'), '/');

    // 1) Tukar code -&gt; access_token
    $tokenResponse = Http::asForm()-&gt;acceptJson()-&gt;post($base . '/oauth/token', [
        'grant_type' =&gt; 'authorization_code',
        'client_id' =&gt; config('services.sso.client_id'),
        'client_secret' =&gt; config('services.sso.client_secret'),
        'redirect_uri' =&gt; config('services.sso.redirect_uri'),
        'code' =&gt; $request-&gt;code,
    ]);
    $accessToken = $tokenResponse-&gt;json('access_token');

    // 2) Ambil profil user SSO
    $ssoUser = Http::withToken($accessToken)-&gt;acceptJson()-&gt;get($base . '/api/user')-&gt;json('data');

    // 3) Cocokkan user lokal: sso_id -&gt; nik -&gt; email -&gt; username
    $localUser = !empty($ssoUser['id']) ? User::withTrashed()-&gt;where('sso_id', $ssoUser['id'])-&gt;first() : null;
    $localUser ??= !empty($ssoUser['nik']) ? User::withTrashed()-&gt;where('nik', $ssoUser['nik'])-&gt;first() : null;
    $localUser ??= !empty($ssoUser['email']) ? User::withTrashed()-&gt;where('email', $ssoUser['email'])-&gt;first() : null;

    // 4) Upsert + simpan password hash SSO (source of truth) + login lokal
    $attributes = [
        'sso_id' =&gt; $ssoUser['id'] ?? $localUser?&gt;sso_id,
        'sso_sync_version' =&gt; $ssoUser['sync_version'] ?? $localUser?&gt;sso_sync_version,
        'sso_synced_at' =&gt; now(),
        'nik' =&gt; $ssoUser['nik'],
        'name' =&gt; $ssoUser['name'],
        'email' =&gt; $ssoUser['email'] ?: ($localUser?&gt;email ?? (Str::slug($ssoUser['nik']).'@sso.local')),
        'username' =&gt; $ssoUser['username'] ?: ($localUser?&gt;username ?? $ssoUser['nik']),
    ];
    if (is_string($ssoUser['password'] ?? null) &amp;&amp; $ssoUser['password'] !== '') {
        $attributes['password'] = $ssoUser['password']; // hash dari SSO
    }
    // Role TIDAK diambil dari SSO. User BARU mendapat role default lokal:
    if ($localUser) {
        if (method_exists($localUser, 'trashed') &amp;&amp; $localUser-&gt;trashed()) $localUser-&gt;restore();
        $localUser-&gt;fill($attributes)-&gt;save();
    } else {
        $attributes['password'] = $attributes['password'] ?? bcrypt(Str::random(32));
        $attributes['role_id'] = localDefaultRoleId(); // SSO_DEFAULT_ROLE -&gt; role lokal
        $localUser = User::create($attributes);
    }

    Auth::login($localUser, remember: true);
    $request-&gt;session()-&gt;regenerate();
    return redirect()-&gt;intended('/dashboard');
};

Route::get('/auth/sso/callback', $ssoCallback)-&gt;middleware('web')-&gt;name('auth.sso.callback');
Route::get('/auth/sso-callback', $ssoCallback)-&gt;middleware('web');</code></pre>
                    <p class="text-xs text-gray-500">Pastikan Redirect URI yang didaftarkan di SSO sama persis dengan salah satu path callback di atas. <strong>Role user lama tidak pernah diubah oleh login SSO</strong> (K1).</p>
                </div>
            </div>

            <div id="file-api-controller" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.6 <span class="font-mono text-base">app/Http/Controllers/Api/SsoController.php</span></h2>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
                    <p>Untuk mobile/app yang sudah punya <code>access_token</code> SSO. Verifikasi token ke SSO lalu keluarkan token lokal (Sanctum). Route: <code>Route::post('/sso-login', [SsoController::class, 'loginViaToken']);</code></p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>public function loginViaToken(Request $request)
{
    $request-&gt;validate(['access_token' =&gt; 'required|string']);
    $base = rtrim((string) config('services.sso.base_url', ''), '/');

    // 1) Verifikasi token ke SSO
    $response = Http::withToken($request-&gt;access_token)-&gt;acceptJson()-&gt;get($base . '/api/user');
    $ssoUserData = $response-&gt;json('data') ?? $response-&gt;json();

    // 2) Cocokkan lokal: sso_id -&gt; nik -&gt; email -&gt; username (withTrashed)
    $user = User::withTrashed()-&gt;where('sso_id', $ssoUserData['id'])-&gt;first()
        ?? User::withTrashed()-&gt;where('nik', $ssoUserData['nik'])-&gt;first()
        ?? User::withTrashed()-&gt;where('email', $ssoUserData['email'])-&gt;first();

    // 3) Upsert atribut + simpan password hash SSO bila ada
    $attributes = [/* sso_id, sso_sync_version, sso_synced_at, nik, name, email, username */];
    if (is_string($ssoUserData['password'] ?? null) &amp;&amp; $ssoUserData['password'] !== '') {
        $attributes['password'] = $ssoUserData['password'];
    }
    // Role TIDAK diambil dari SSO: user lama mempertahankan role lokal;
    // user baru / belum punya role mendapat SSO_DEFAULT_ROLE (role lokal).

    // 4) Keluarkan token lokal
    $token = $user-&gt;createToken('API Token')-&gt;plainTextToken;
    return response()-&gt;json(['status'=&gt;'success','data'=&gt;['user'=&gt;...,'access_token'=&gt;$token,'token_type'=&gt;'Bearer']]);
}</code></pre>
                </div>
            </div>

            <div id="file-command" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.7 <span class="font-mono text-base">app/Console/Commands/SsoSyncCommand.php</span> (<code>sso:sync</code>)</h2>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <p>Command reconcile 2 arah: push perubahan lokal ke SSO, lalu pull snapshot SSO ke lokal. Kerangka wajib:</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// 1) Token client_credentials (cache ~55 menit)
// 2) Ambil user lokal yang berubah ATAU belum tertaut:
$locals = User::withTrashed()-&gt;with(['role', 'organizationUnit'])
    -&gt;when($last, fn ($q) =&gt; $q-&gt;where(fn ($w) =&gt; $w-&gt;where('updated_at', '&gt;=', $last)-&gt;orWhereNull('sso_id')))
    -&gt;orderBy('updated_at')-&gt;limit((int) $this-&gt;option('limit'))-&gt;get();

// 3) Payload push: TANPA role, TANPA password
'data' =&gt; [
    'name' =&gt; $user-&gt;name,
    'nik' =&gt; $user-&gt;nik,
    'username' =&gt; $user-&gt;username,
    'email' =&gt; $user-&gt;email,
    'organization_unit' =&gt; $unitCodeYangDikenalSso, // null bila tak dikenal
]

// 4) Tangani results[]:
foreach ($results as $index =&gt; $result) {
    if (($result['status'] ?? null) === 'conflict') {
        $conflicts++;
        $deferred[(int) $local-&gt;sso_id] = true; // JANGAN sentuh data lokal (K5)
        continue;
    }
    if (($result['status'] ?? null) !== 'succeeded') {
        $failedAt[] = $local-&gt;updated_at;        // item gagal dicoba lagi nanti
        continue;
    }
    $this-&gt;applyRemoteUser($result['data']);     // termasuk code "linked"
}

// 5) Pull data[]: lewati user yang konflik pada siklus ini
foreach (($body['data'] ?? []) as $remote) {
    if (isset($deferred[(int) ($remote['sso_id'] ?? 0)])) { continue; }
    $this-&gt;applyRemoteUser($remote);
}

// 6) Simpan cursor + jendela push berikutnya (mundur bila ada item gagal)
Cache::put('sso_sync_cursor', $body['meta']['next_cursor']);</code></pre>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// applyRemoteUser() (inti pull)
- match lokal: sso_id -&gt; nik -&gt; email -&gt; username (semua withTrashed)
- skip bila sso_sync_version lokal &gt;= remote DAN status deleted sama
- isi atribut: sso_id, sso_sync_version, sso_synced_at, name, nik, username, email
- password hash dari SSO -&gt; simpan (source of truth)
- role TIDAK disentuh. User baru -&gt; role default lokal; user lama -&gt; role tetap
- unit lokal dipetakan dari remote.organization_unit.code/name; tak dikenal -&gt; lewati
- bentrok username/email dengan user lokal belum tertaut -&gt; adopsi baris itu;
  bila milik user SSO lain -&gt; pakai username unik (mis. "&lt;username&gt;_sso_&lt;id&gt;")</code></pre>
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-amber-800 text-xs">
                        <p class="font-semibold mb-1"><i class="fas fa-key mr-1"></i> Password</p>
                        <p>Jangan kirim <code>password</code> di payload push (K2). Tarik password hanya dari snapshot/API SSO. Cast <code>hashed</code> Laravel 12 idempotent untuk hash bcrypt yang sudah ada. Perubahan password <strong>wajib lewat</strong> <code>POST /api/sync/password</code> (lihat &sect;3.1), bukan <code>Hash::make</code> lokal.</p>
                    </div>
                    <div class="bg-red-50 border border-red-200 rounded-lg p-3 text-red-800 text-xs">
                        <p class="font-semibold mb-1"><i class="fas fa-user-shield mr-1"></i> Role</p>
                        <p>Jangan push <code>role</code> dan jangan pernah menulis <code>role_id</code>/pivot role dari data SSO. Satu-satunya tempat role lokal boleh disentuh: memberi role default saat user <strong>baru</strong> dibuat atau belum punya role sama sekali.</p>
                    </div>
                </div>
            </div>

            <div id="file-console" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.8 <span class="font-mono text-base">routes/console.php</span> (Scheduler)</h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>use Illuminate\Support\Facades\Schedule;

// Sinkronisasi user dua arah dengan SSO (reconcile) — no-op bila SSO_SYNC_ENABLED=false.
Schedule::command('sso:sync')-&gt;everyMinute()-&gt;withoutOverlapping()-&gt;runInBackground();</code></pre>
                </div>
            </div>

            <div id="file-password" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.9 <span class="font-mono text-base">app/Http/Controllers/ProfileController.php</span> (Ubah Password)</h2>
                    <p class="text-xs text-gray-500 mt-1">Contoh untuk client yang punya form ubah password sendiri. Ganti <code>updatePassword()</code> yang biasanya memakai <code>Hash::make</code>.</p>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>use Illuminate\Support\Facades\Http;

public function updatePassword(Request $request)
{
    $data = $request-&gt;validate([
        'current_password' =&gt; ['required', 'string'],
        'password'         =&gt; ['required', 'string', 'min:8', 'confirmed'],
    ]);

    $user = $request-&gt;user();

    if (! $user-&gt;sso_id) {
        return back()-&gt;withErrors(['password' =&gt; 'Akun belum tertaut ke SSO. Jalankan sso:sync dulu.']);
    }

    $base = rtrim((string) config('services.sso.base_url'), '/');

    // 1) Token client_credentials (cache ~55 menit, jangan minta token tiap request)
    $token = Cache::remember('sso_sync_token', 3300, function () use ($base) {
        return Http::asForm()-&gt;acceptJson()-&gt;post($base.'/oauth/token', [
            'grant_type'    =&gt; 'client_credentials',
            'client_id'     =&gt; config('services.sso.client_id'),
            'client_secret' =&gt; config('services.sso.client_secret'),
            'scope'         =&gt; '',
        ])-&gt;throw()-&gt;json('access_token');
    });

    // 2) Teruskan ke SSO — JANGAN Hash::make / menulis password lokal
    $res = Http::withToken($token)-&gt;acceptJson()-&gt;post($base.'/api/sync/password', [
        'sso_id'                =&gt; $user-&gt;sso_id,
        'current_password'      =&gt; $data['current_password'],
        'password'              =&gt; $data['password'],
        'password_confirmation' =&gt; $data['password_confirmation'],
    ]);

    if ($res-&gt;status() === 422) {
        $errors = $res-&gt;json('errors', []);
        return back()-&gt;withErrors($errors ?: ['password' =&gt; $res-&gt;json('message', 'Data tidak valid.')]);
    }

    if (! $res-&gt;successful()) {
        Log::warning('SSO password change failed', ['status' =&gt; $res-&gt;status(), 'code' =&gt; $res-&gt;json('code')]);
        return back()-&gt;withErrors(['password' =&gt; 'Gagal mengubah password di SSO. Coba lagi.']);
    }

    // 3) Sukses: simpan hash + sso_sync_version dari SSO (cast hashed = idempotent)
    $user-&gt;forceFill([
        'password'          =&gt; $res-&gt;json('data.password'),
        'sso_sync_version'  =&gt; $res-&gt;json('data.sync_version'),
        'sso_synced_at'     =&gt; now(),
    ])-&gt;save();

    return back()-&gt;with('success', 'Password berhasil diubah.');
}</code></pre>
                    <div class="bg-red-50 border border-red-200 rounded-lg p-3 text-red-800 text-xs mt-3">
                        <p class="font-semibold mb-1"><i class="fas fa-triangle-exclamation mr-1"></i> Jangan pernah</p>
                        <p>Meng-hash password baru secara lokal, menulis <code>users.password</code> tanpa lewat SSO, atau mengirim <code>password</code> di payload <code>reconcile</code> (K2). Bila langkah 2 gagal, jangan ubah baris user lokal sama sekali.</p>
                    </div>
                </div>
            </div>

            <div id="file-password-reset" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5.10 <span class="font-mono text-base">SsoPasswordService::reset()</span> (Admin Reset)</h2>
                    <p class="text-xs text-gray-500 mt-1">Dipakai saat admin client membuat user baru dan perlu menetapkan password awal. Membutuhkan flag <code>can_reset_passwords</code>.</p>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// Service yang sama dengan update(); hanya endpoint + payload yang berbeda.
public function reset(User $user, string $password): array
{
    if (! $user-&gt;sso_id) {
        throw new RuntimeException('Akun belum tertaut ke SSO.');
    }

    $res = $this-&gt;http()-&gt;post($this-&gt;base().'/api/sync/password/reset', [
        'sso_id'                =&gt; $user-&gt;sso_id,
        'password'              =&gt; $password,
        'password_confirmation' =&gt; $password,
    ]);

    if ($res-&gt;status() === 403) {
        throw new RuntimeException('Client belum diizinkan reset password (can_reset_passwords).');
    }

    if (! $res-&gt;successful()) {
        throw new RuntimeException('Gagal reset password di SSO.');
    }

    $user-&gt;forceFill([
        'password'         =&gt; $res-&gt;json('data.password'),
        'sso_sync_version' =&gt; $res-&gt;json('data.sync_version'),
    ])-&gt;save();

    return $res-&gt;json('data');
}</code></pre>
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-amber-900 text-xs mt-3">
                        <p class="font-semibold mb-1"><i class="fas fa-circle-info mr-1"></i> Bila flag belum aktif</p>
                        <p>Jangan fallback ke <code>Hash::make</code>. Simpan user tanpa password lokal dan tampilkan pesan agar admin SSO mengaktifkan <code>can_reset_passwords</code> (atau reset password langsung di Main SSO).</p>
                    </div>
                </div>
            </div>

            {{-- ============================ 6. RUN ============================ --}}
            <div id="sec-run" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">6. Menjalankan &amp; Verifikasi</h2>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code># 1. Migrasi kolom sync
php artisan migrate

# 2. Bersihkan cache (token/cursor/last_at disimpan di cache)
php artisan cache:clear

# 3. Jalankan scheduler (wajib agar sso:sync otomatis jalan)
php artisan schedule:work

# 4. (Opsional) Tes tarik/push sekali sekarang
php artisan sso:sync

# 5. Cek log jika ada masalah
# storage/logs/laravel.log  (cari "sso:sync")</code></pre>
                    <p class="font-semibold text-gray-800">Kriteria lulus verifikasi (wajib dicek setelah integrasi):</p>
                    <ol class="list-decimal ml-5 space-y-1 text-xs">
                        <li><code>sso:sync</code> selesai tanpa exception; <code>konflik=0</code> dan <code>gagal=0</code> pada sinkronisasi awal yang bersih.</li>
                        <li>Distribusi role lokal <strong>tidak berubah</strong> dibanding sebelum sync (bandingkan <code>GROUP BY role</code>).</li>
                        <li>Jumlah konflik terbuka di <code>sync_conflicts</code> tetap <strong>0</strong> setelah beberapa kali sync berturut-turut (tidak ada ping-pong).</li>
                        <li>Menjalankan <code>sso:sync</code> 2&ndash;3x berturut-turut: run terakhir <code>pull_diterapkan=0</code> dan <code>konflik=0</code>.</li>
                        <li>Uji konflik sengaja: ubah field yang sama di SSO dan di client, lalu sync &rarr; harus muncul <strong>tepat 1</strong> baris konflik dengan <code>base_values</code> terisi, dan data lokal tidak tertimpa.</li>
                        <li>Setelah admin resolve konflik, sync berikutnya menarik snapshot hasil resolusi dan tidak membuka konflik baru.</li>
                    </ol>
                    <p class="text-xs text-gray-600">Konflik dapat dilihat/di-resolve di <a href="{{ route('sso.sync.conflicts.index') }}" class="text-teal-600 underline font-medium">Konflik Sinkronisasi</a>. Klien sinkronisasi diatur di <a href="{{ route('sso.sync.clients.index') }}" class="text-teal-600 underline font-medium">Klien Sinkronisasi</a>.</p>
                </div>
            </div>

            {{-- ============================ 7. MAPPING ============================ --}}
            <div id="sec-mapping" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">7. Pemetaan per Client</h2>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <p class="text-xs text-gray-600">SSO hanya punya <strong>14 unit organisasi</strong> (<code>MUTU, PENMED, SDM, DIR, PTASP, PELMED, KEU, IT, AKPAJ, LEGAL, DIVKEP, SEKR, UMUM, MARK</code>) dan role internal sendiri (<code>admin, user, manager, staff, direktur, hospital_director, presiden_komisaris, kepala</code>). Client yang punya struktur lebih rinci wajib memetakan, bukan memaksa SSO mengikuti.</p>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gray-50 text-gray-600 uppercase tracking-wide text-[10px]">
                                <tr>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Client</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Role lokal</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Unit organisasi</th>
                                    <th class="px-3 py-2 text-left border-b border-gray-200">Catatan khusus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr>
                                    <td class="px-3 py-2 font-semibold">pum</td>
                                    <td class="px-3 py-2">17 role lokal (<code>staff, koordinator, penanggung_jawab, manager, dokter_spesialis, kepala_unit/_instalasi, manager_pt, admin, direktur_pt, supervisor, hospital_director, manajer_keuangan, Manager fatp, presiden_komisaris, kepala, ...</code>)</td>
                                    <td class="px-3 py-2">Kolom <code>users.organization_unit_id</code> (61 unit). Hanya kode yang ada di SSO yang dipush; sisanya dipetakan lewat alias atau dikirim <code>null</code>.</td>
                                    <td class="px-3 py-2">Role tunggal (<code>role_id</code>). User baru dari SSO memakai <code>SSO_DEFAULT_ROLE=staff</code>.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-semibold">agenda-rapat-rs</td>
                                    <td class="px-3 py-2"><code>Superadmin</code>, <code>Admin</code>, <code>Staff</code> (many-to-many <code>role_user</code>)</td>
                                    <td class="px-3 py-2">Lewat <code>employees.unit_id</code> (tabel <code>units</code> hanya punya <code>name</code>); dipetakan via daftar identifier + alias.</td>
                                    <td class="px-3 py-2">User tanpa <code>nik</code> memakai <code>employees.nip</code> sebagai NIK saat push. Jangan pernah memetakan <code>Superadmin</code> ke role SSO.</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-semibold">supplychain</td>
                                    <td class="px-3 py-2">17 role lokal (<code>staff, koordinator, penanggung_jawab, manager, dokter_spesialis, kepala_unit/_instalasi, purchasing, presiden_komisaris, kepala, admin, supervisor, manager_keuangan, hospital_director, manager_fatp, general_manager_pt, manager_it, direktur_pt</code>)</td>
                                    <td class="px-3 py-2">Pivot <code>departments</code> (63 departemen, <code>is_primary</code>). Kode yang dikirim = kode departemen primary.</td>
                                    <td class="px-3 py-2">Role tunggal (<code>role_id</code>).</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-semibold">serah-terima-asset</td>
                                    <td class="px-3 py-2">Role lokal via <code>role_id</code> + permission lokal (<code>manage_users</code>, <code>manage_departments</code>)</td>
                                    <td class="px-3 py-2">Tabel lokal <code>departments</code> (<code>users.department_id</code>). Departemen otomatis dibuat dari snapshot SSO; admin boleh merapikan/menambah lewat CRUD lokal (tidak disinkronkan balik).</td>
                                    <td class="px-3 py-2">CRUD user + departemen penuh di lokal; password hanya lewat SSO (§3.1 self-service, §3.2 reset admin).</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-semibold">asset_it</td>
                                    <td class="px-3 py-2">Role lokal via <code>role_id</code> + permission lokal (<code>manage_users</code>, <code>manage_departments</code>)</td>
                                    <td class="px-3 py-2">Tabel lokal <code>departments</code> (<code>users.department_id</code>) + <code>organization_unit_id</code> legacy.</td>
                                    <td class="px-3 py-2">CRUD user + departemen penuh di lokal; password hanya lewat SSO (<code>SsoPasswordService</code> change + reset); <code>must_change_password</code> direset ke <code>false</code> setiap perubahan sukses.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ============================ 8. GOTCHA ============================ --}}
            <div id="sec-gotcha" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">8. Catatan penting / gotcha</h2>
                </div>
                <div class="p-6 text-sm text-gray-700">
                    <ul class="list-disc ml-5 space-y-2">
                        <li><strong>Redirect URI mismatch</strong> = penyebab paling umum token exchange gagal. Samakan persis dengan yang didaftarkan di SSO.</li>
                        <li><strong>Role bukan milik SSO.</strong> Jangan pernah memetakan role SSO ke role lokal (mis. <code>admin</code> SSO &rarr; <code>Superadmin</code> lokal). Ini pernah menyebabkan eskalasi hak akses.</li>
                        <li><strong>Jangan push password</strong> dari klien ke SSO. Password hanya ditarik dari SSO; ubah password lewat <code>POST /api/sync/password</code> (&sect;3.1) atau reset oleh admin lewat <code>POST /api/sync/password/reset</code> (&sect;3.2, butuh flag <code>can_reset_passwords</code>), lalu simpan hash + <code>sync_version</code> dari respons. Jangan pernah <code>Hash::make</code> lokal.</li>
                        <li><strong>Jangan menaikkan <code>sso_sync_version</code> saat konflik</strong> dan jangan menerapkan snapshot server untuk user yang konflik pada siklus itu.</li>
                        <li><strong>Granularitas unit berbeda.</strong> PUM 61 unit, supplychain 63 departemen, SSO 14 unit. Push kode yang tidak dikenal SSO hanya menghasilkan <code>warnings</code>/item gagal.</li>
                        <li><strong>Scheduler wajib jalan</strong> (<code>php artisan schedule:work</code> di dev, cron <code>schedule:run</code> tiap menit di server).</li>
                        <li><strong>Soft delete / restore</strong>: sync membawa status deleted; pakai <code>withTrashed()</code> saat mencocokkan user.</li>
                        <li><strong>Keamanan</strong>: endpoint <code>/api/user</code> SSO mengembalikan field sinkronisasi (termasuk password hash) untuk klien tepercaya; lindungi dengan HTTPS + izin client yang ketat di production. Jangan pernah menampilkan/men-<em>log</em> hash password.</li>
                    </ul>

                    <div class="mt-4 border border-amber-200 bg-amber-50 rounded-lg p-4 text-sm text-amber-900 space-y-2">
                        <p class="font-semibold"><i class="fas fa-user-slash mr-1"></i> User yang pernah dihapus dibuat ulang → &ldquo;username has already been taken&rdquo;</p>
                        <p>
                            Bila admin membuat ulang user yang sebelumnya dihapus (soft delete), validasi
                            <code>unique:users</code> tetap menghitung baris yang ter-soft-delete, sehingga muncul error
                            <strong>&ldquo;username/email/nik has already been taken&rdquo;</strong> — padahal user tersebut
                            sudah tidak tampil di daftar. Jangan akali dengan mengganti username (mis. menambah akhiran):
                            identitas user di SSO/riwayat akan terbelah menjadi dua akun.
                        </p>
                        <p>
                            <strong>Pola yang benar (sudah diterapkan di main-sso, agenda-rapat-rs, pum, supplychain):</strong>
                            sebelum validasi <code>unique</code>, cari user terhapus yang cocok berdasarkan
                            <code>username</code> &rarr; <code>email</code> &rarr; <code>nik</code>. Bila ditemukan, validasi
                            <code>unique</code> mengabaikan (<code>Rule::unique(...)-&gt;ignore($trashedUser-&gt;id)</code>), lalu
                            akun lama di-<code>restore()</code> dan diperbarui dengan data dari form — ID user, riwayat, dan
                            <code>sso_id</code> tetap, tidak terbentuk akun duplikat.
                        </p>
                        <pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// Contoh di UserController@store (main-sso)
$trashedUser = null;
if ($request-&gt;filled('username')) {
    $trashedUser = User::onlyTrashed()-&gt;where('username', $request-&gt;username)-&gt;first();
}
if (! $trashedUser &amp;&amp; $request-&gt;filled('email')) {
    $trashedUser = User::onlyTrashed()-&gt;where('email', $request-&gt;email)-&gt;first();
}
if (! $trashedUser &amp;&amp; $request-&gt;filled('nik')) {
    $trashedUser = User::onlyTrashed()-&gt;where('nik', $request-&gt;nik)-&gt;first();
}

$validator = Validator::make($request-&gt;all(), [
    'username' =&gt; ['required', 'string', 'max:255',
        Rule::unique('users', 'username')-&gt;ignore($trashedUser?&gt;id)],
    // email &amp; nik: pola sama
]);

if ($trashedUser) {
    $trashedUser-&gt;restore();
    $trashedUser-&gt;update($data); // data form terbaru; sync_version ikut naik via observer
    // pesan: "User yang sebelumnya dihapus telah dipulihkan dan diperbarui!"
}</code></pre>
                        <ul class="list-disc ml-5 space-y-1 text-xs">
                            <li>Di <strong>agenda-rapat-rs</strong>, pencocokan memakai username/email, dan relasi employee ikut ditautkan ulang ke user hasil restore.</li>
                            <li><strong>Import Excel di main-sso</strong> sengaja tetap menolak baris dengan NIK milik user terhapus (&ldquo;NIK terdaftar pada user yang sudah dihapus&rdquo;) agar admin memeriksa barisnya secara sadar — tidak diubah oleh pola ini.</li>
                            <li>Di <strong>Sync API</strong>, identitas yang bentrok dengan user terhapus dijawab <code>identity_exists</code> beserta <code>existing_sso_id</code> — client harus menautkan ke akun lama tersebut, bukan membuat akun baru.</li>
                        </ul>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>
@endsection
