@extends('layouts.app')

@section('title', 'Panduan Integrasi SSO')

@section('content')
<div class="w-full max-w-full mx-auto py-6 px-2 sm:px-4">
    <div class="flex flex-col lg:flex-row gap-6 items-start">

        {{-- Side menu pintasan (kiri) --}}
        <aside class="w-full lg:w-80 xl:w-96 flex-shrink-0 lg:sticky lg:top-4 space-y-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-sm"><i class="fas fa-folder-tree mr-2 text-teal-600"></i>Pintasan File / Direktori</h2>
                    <p class="text-[11px] text-gray-500 mt-1">Acuan: supplychain commit <code>d608717e</code></p>
                </div>
                <nav class="p-2 text-xs">
                    <a href="#sec-prasyarat" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 hover:text-teal-700"><i class="fas fa-list-check w-4 mr-2 text-gray-400"></i>Prasyarat (Main SSO)</a>
                    <div class="mt-2 mb-1 px-3 text-[10px] font-semibold uppercase tracking-wide text-gray-400">File klien (supplychain)</div>
                    <a href="#file-env" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-lines w-4 mr-2 text-gray-400"></i>.env / .env.example</a>
                    <a href="#file-config" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>config/services.php</a>
                    <a href="#file-migration" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>database/migrations/*_add_sso_sync_columns...</a>
                    <a href="#file-model" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>app/Models/User.php</a>
                    <a href="#file-web" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>routes/web.php</a>
                    <a href="#file-api-route" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>routes/api.php</a>
                    <a href="#file-api-controller" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>app/Http/Controllers/Api/SsoController.php</a>
                    <a href="#file-command" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>app/Console/Commands/SsoSyncCommand.php</a>
                    <a href="#file-console" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700 font-mono"><i class="far fa-file-code w-4 mr-2 text-gray-400"></i>routes/console.php</a>
                    <div class="mt-2 mb-1 px-3 text-[10px] font-semibold uppercase tracking-wide text-gray-400">Operasional</div>
                    <a href="#sec-run" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700"><i class="fas fa-play w-4 mr-2 text-gray-400"></i>Menjalankan &amp; Verifikasi</a>
                    <a href="#sec-gotcha" class="block px-3 py-2 rounded-lg hover:bg-teal-50 text-gray-700"><i class="fas fa-triangle-exclamation w-4 mr-2 text-gray-400"></i>Catatan / Gotcha</a>
                </nav>
            </div>
            <div class="bg-teal-50 border border-teal-200 rounded-xl p-3 text-[11px] text-teal-800">
                <p class="font-semibold mb-1"><i class="fas fa-shield-halved mr-1"></i> Aturan kunci</p>
                <p>Password: <strong>SSO &rarr; Klien</strong> (satu arah). Jangan push password dari klien ke SSO.</p>
            </div>
        </aside>

        {{-- Konten utama --}}
        <main class="flex-1 min-w-0 space-y-6">

            <div class="bg-gradient-to-r from-teal-600 to-teal-700 rounded-2xl px-8 py-6 text-white shadow-lg">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold mb-1">Panduan Integrasi SSO + Sinkronisasi User</h1>
                        <p class="text-teal-100 text-sm">Panduan implementasi nyata (berdasarkan integrasi <code>supplychain</code>, commit <code>d608717e</code>) untuk developer sistem klien.</p>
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
                    <li><strong>Password</strong>: SSO adalah <em>source of truth</em>. Password ditarik dari SSO ke klien (satu arah SSO &rarr; klien), bukan didorong klien &rarr; SSO.</li>
                </ul>
            </div>

            <div id="sec-prasyarat" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">1. Prasyarat (di Main SSO)</h2>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
                    <ol class="list-decimal ml-5 space-y-2">
                        <li>Daftarkan sistem klien di menu <a href="{{ route('sso.clients.index') }}" class="text-teal-600 underline font-medium">SSO Clients</a>. Simpan <strong>Client ID</strong> dan <strong>Client Secret</strong> (secret hanya tampil sekali).</li>
                        <li>Isi <strong>Redirect URI</strong> persis sama dengan callback klien. Contoh: <code class="bg-gray-100 px-1 rounded">http://127.0.0.1:8003/auth/sso-callback</code>.</li>
                        <li>Untuk sinkronisasi user, aktifkan izin sync pada client (menu <a href="{{ route('sso.sync.clients.index') }}" class="text-teal-600 underline font-medium">Sync Clients</a>, mis. <code>can_sync_users</code>/reconcile).</li>
                        <li>Pastikan user SSO punya identitas yang dipakai klien (minimal <strong>NIK</strong> / email / username).</li>
                    </ol>
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 text-yellow-800">
                        <i class="fas fa-exclamation-triangle mr-1"></i> Redirect URI harus <strong>match persis</strong> (scheme/host/port/path). Jika berbeda, token exchange akan gagal.
                    </div>
                </div>
            </div>

            <div id="file-env" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">2. <span class="font-mono text-base">.env</span> / <span class="font-mono text-base">.env.example</span></h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>SSO_BASE_URL={{ rtrim(config('app.url'), '/') }}
SSO_CLIENT_ID=&lt;client_id_dari_sso&gt;
SSO_CLIENT_SECRET=&lt;client_secret_dari_sso&gt;
# HARUS sama persis dengan Redirect URI yang didaftarkan di SSO
SSO_REDIRECT_URI=http://127.0.0.1:8003/auth/sso-callback
SSO_SYNC_ENABLED=true
# Role lokal default bila role SSO tidak cocok / belum ada
SSO_DEFAULT_ROLE=staff</code></pre>
                </div>
            </div>

            <div id="file-config" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">3. <span class="font-mono text-base">config/services.php</span></h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// Tambahkan di return [...]
'sso' =&gt; [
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
                    <h2 class="font-bold text-gray-800 text-lg">4. <span class="font-mono text-base">database/migrations/*_add_sso_sync_columns_to_users_table.php</span></h2>
                </div>
                <div class="p-6 text-sm space-y-2">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>Schema::table('users', function (Blueprint $table) {
    $table-&gt;unsignedBigInteger('sso_id')-&gt;nullable()-&gt;unique()-&gt;after('id');
    $table-&gt;unsignedBigInteger('sso_sync_version')-&gt;nullable()-&gt;after('sso_id');
    $table-&gt;timestamp('sso_synced_at')-&gt;nullable()-&gt;after('sso_sync_version');
    $table-&gt;softDeletes(); // deleted_at (tombstone sinkronisasi)
});</code></pre>
                    <p class="text-gray-500 text-xs">Jalankan: <code class="bg-gray-100 px-1 rounded">php artisan migrate</code></p>
                </div>
            </div>

            <div id="file-model" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">5. <span class="font-mono text-base">app/Models/User.php</span></h2>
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
                    <h2 class="font-bold text-gray-800 text-lg">6. <span class="font-mono text-base">routes/web.php</span> (Browser SSO)</h2>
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

    // 3) Cocokkan user lokal: sso_id -&gt; nik -&gt; email
    $localUser = !empty($ssoUser['id']) ? User::withTrashed()-&gt;where('sso_id', $ssoUser['id'])-&gt;first() : null;
    $localUser ??= User::withTrashed()-&gt;where('nik', $ssoUser['nik'])-&gt;first();
    $localUser ??= !empty($ssoUser['email']) ? User::withTrashed()-&gt;where('email', $ssoUser['email'])-&gt;first() : null;

    // 4) Upsert + simpan password hash SSO (source of truth) + login lokal
    $attributes = [
        'sso_id' =&gt; $ssoUser['id'] ?? $localUser?->sso_id,
        'sso_sync_version' =&gt; $ssoUser['sync_version'] ?? $localUser?->sso_sync_version,
        'sso_synced_at' =&gt; now(),
        'nik' =&gt; $ssoUser['nik'],
        'name' =&gt; $ssoUser['name'],
        'email' =&gt; $ssoUser['email'] ?: ($localUser-&gt;email ?? (Str::slug($ssoUser['nik']).'@sso.local')),
        'username' =&gt; $ssoUser['username'] ?: ($localUser?->username ?? $ssoUser['nik']),
    ];
    if (is_string($ssoUser['password'] ?? null) &amp;&amp; $ssoUser['password'] !== '') {
        $attributes['password'] = $ssoUser['password']; // hash dari SSO
    }
    if ($localUser) {
        if (method_exists($localUser, 'trashed') &amp;&amp; $localUser-&gt;trashed()) $localUser-&gt;restore();
        $localUser-&gt;fill($attributes)-&gt;save();
    } else {
        $attributes['password'] = $attributes['password'] ?? bcrypt(Str::random(32));
        $localUser = User::create($attributes);
    }

    Auth::login($localUser, remember: true);
    $request-&gt;session()-&gt;regenerate();
    return redirect()-&gt;intended('/dashboard');
};

// Kompatibel dengan 2 bentuk path callback
Route::get('/auth/sso/callback', $ssoCallback)-&gt;middleware('web')-&gt;name('auth.sso.callback');
Route::get('/auth/sso-callback', $ssoCallback)-&gt;middleware('web');</code></pre>
                    <p class="text-xs text-gray-500">Pastikan Redirect URI yang didaftarkan di SSO sama persis dengan salah satu path callback di atas.</p>
                </div>
            </div>

            <div id="file-api-route" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">7. <span class="font-mono text-base">routes/api.php</span></h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>use App\Http\Controllers\Api\SsoController;

Route::post('/sso-login', [SsoController::class, 'loginViaToken']);</code></pre>
                </div>
            </div>

            <div id="file-api-controller" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">8. <span class="font-mono text-base">app/Http/Controllers/Api/SsoController.php</span></h2>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
                    <p>Untuk mobile/app yang sudah punya <code>access_token</code> SSO. Verifikasi token ke SSO lalu keluarkan token lokal (Sanctum).</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>public function loginViaToken(Request $request)
{
    $request-&gt;validate(['access_token' =&gt; 'required|string']);
    $base = rtrim((string) config('services.sso.base_url', ''), '/');

    // 1) Verifikasi token ke SSO
    $response = Http::withToken($request-&gt;access_token)-&gt;acceptJson()-&gt;get($base . '/api/user');
    $ssoUserData = $response-&gt;json('data') ?? $response-&gt;json();

    // 2) Cocokkan lokal: sso_id -&gt; nik -&gt; email -&gt; username
    $user = User::withTrashed()-&gt;where('sso_id', $ssoUserData['id'])-&gt;first()
        ?? User::withTrashed()-&gt;where('nik', $ssoUserData['nik'])-&gt;first()
        ?? ...

    // 3) Upsert atribut + simpan password hash SSO bila ada
    $attributes = [/* sso_id, sso_sync_version, sso_synced_at, nik, name, email, username */];
    if (is_string($ssoUserData['password'] ?? null) &amp;&amp; $ssoUserData['password'] !== '') {
        $attributes['password'] = $ssoUserData['password'];
    }
    // restore jika trashed, fill/save atau create (random password jika baru &amp; SSO tak kirim)

    // 4) Keluarkan token lokal
    $token = $user-&gt;createToken('Supplychain API Token')-&gt;plainTextToken;
    return response()-&gt;json(['status'=&gt;'success','data'=&gt;['user'=&gt;...,'access_token'=&gt;$token,'token_type'=&gt;'Bearer']]);
}</code></pre>
                    <p class="text-xs text-gray-500">Implementasi lengkap: <code>app/Http/Controllers/Api/SsoController.php</code> (commit <code>d608717e</code>).</p>
                </div>
            </div>

            <div id="file-command" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">9. <span class="font-mono text-base">app/Console/Commands/SsoSyncCommand.php</span> (<code>sso:sync</code>)</h2>
                </div>
                <div class="p-6 space-y-4 text-sm text-gray-700">
                    <p>Command reconcile 2 arah: push metadata user lokal ke SSO, lalu pull snapshot user SSO ke lokal.</p>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// 1) Token client_credentials
POST /oauth/token { grant_type: 'client_credentials', client_id, client_secret, scope: '' }

// 2) Reconcile
POST /api/sync/reconcile (Bearer token)
{
  "cursor": "&lt;cursor_cache&gt;", "limit": 100,
  "push": [
    { "sso_id": 26, "base_version": 3, "deleted": false,
      "data": { "name","nik","username","email","role","organization_unit" } }
  ]
}
// Catatan: PASSWORD SENGAJA TIDAK DIPUSH (SSO = source of truth).

// 3) Proses response
- results[]: per item push (succeeded/conflict/failed) -> apply snapshot hasil push
- data[]:    snapshot user SSO (pull) -> upsert lokal (termasuk password hash SSO)
- meta.next_cursor / meta.has_more</code></pre>
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// applyRemoteUser() (inti pull)
- match lokal: sso_id -&gt; nik -&gt; email (withTrashed)
- skip jika sso_sync_version lokal sudah &gt;= remote (kecuali status deleted berubah)
- isi atribut: sso_id, sso_sync_version, sso_synced_at, name, nik, username, email
- jika remote punya password hash -&gt; simpan (SSO source of truth)
- resolve role: role remote -&gt; SSO_DEFAULT_ROLE -&gt; fallback role lokal
- create/restore/update + syncPrimaryDepartment()</code></pre>
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-amber-800 text-xs">
                        <p class="font-semibold mb-1"><i class="fas fa-key mr-1"></i> Password</p>
                        <p>Jangan kirim <code>password</code> di payload push. Tarik password hanya dari snapshot SSO. Cast <code>hashed</code> Laravel 12 idempotent untuk hash bcrypt yang sudah ada.</p>
                    </div>
                </div>
            </div>

            <div id="file-console" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">10. <span class="font-mono text-base">routes/console.php</span> (Scheduler)</h2>
                </div>
                <div class="p-6 text-sm">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>use Illuminate\Support\Facades\Schedule;

// Sinkronisasi user dua arah dengan SSO (reconcile) — no-op bila SSO_SYNC_ENABLED=false.
Schedule::command('sso:sync')-&gt;everyMinute()-&gt;withoutOverlapping()-&gt;runInBackground();</code></pre>
                </div>
            </div>

            <div id="sec-run" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">11. Menjalankan &amp; Verifikasi</h2>
                </div>
                <div class="p-6 space-y-3 text-sm text-gray-700">
<pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code># 1. Migrasi
php artisan migrate

# 2. Jalankan scheduler (wajib agar sso:sync otomatis jalan)
php artisan schedule:work

# 3. (Opsional) Tes tarik/push sekali sekarang
php artisan sso:sync

# 4. Cek log jika ada masalah
# storage/logs/laravel.log  (cari "sso:sync")</code></pre>
                    <ul class="list-disc ml-5 space-y-1">
                        <li>Pastikan <code>SSO_SYNC_ENABLED=true</code> dan kredensial SSO benar.</li>
                        <li>User SC lama yang password-nya masih random akan sinkron setelah <strong>login sekali via tombol SSO</strong> (callback simpan hash password SSO) atau setelah <code>sso:sync</code> menarik snapshot.</li>
                        <li>Konflik sync bisa dilihat/di-resolve di <a href="{{ route('sso.sync.conflicts.index') }}" class="text-teal-600 underline font-medium">Sync Conflicts</a>.</li>
                    </ul>
                </div>
            </div>

            <div id="sec-gotcha" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden scroll-mt-6">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50">
                    <h2 class="font-bold text-gray-800 text-lg">12. Catatan penting / gotcha</h2>
                </div>
                <div class="p-6 text-sm text-gray-700">
                    <ul class="list-disc ml-5 space-y-2">
                        <li><strong>Redirect URI mismatch</strong> = penyebab paling umum token exchange gagal. Samakan persis dengan yang didaftarkan di SSO.</li>
                        <li><strong>Password SSO &ne; password lokal.</strong> Akun yang diprovision lokal/sync lama bisa punya password random; selaraskan lewat login SSO / sync pull.</li>
                        <li><strong>Jangan push password</strong> dari klien ke SSO. Bisa menimpa password SSO dengan password lokal stale/random.</li>
                        <li><strong>Role mapping</strong>: samakan nama role SSO &harr; klien, atau set <code>SSO_DEFAULT_ROLE</code>. Role tak dikenal di SSO bikin item reconcile gagal (<code>Role tidak ditemukan</code>).</li>
                        <li><strong>Scheduler wajib jalan</strong> (<code>php artisan schedule:work</code> di dev, cron <code>schedule:run</code> tiap menit di server).</li>
                        <li><strong>Soft delete / restore</strong>: sync membawa status deleted; pakai <code>withTrashed()</code> saat mencocokkan user.</li>
                        <li><strong>Keamanan</strong>: endpoint <code>/api/user</code> SSO mengembalikan field sinkronisasi (termasuk password hash) untuk klien tepercaya; lindungi dengan HTTPS + izin client yang ketat di production.</li>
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
                            <strong>Pola yang benar (sudah diterapkan di main-sso, agenda-rapat-rs, pum, dan supplychain):</strong>
                            sebelum validasi <code>unique</code>, cari user terhapus yang cocok berdasarkan
                            <code>username</code> &rarr; <code>email</code> &rarr; <code>nik</code>. Bila ditemukan, validasi
                            <code>unique</code> mengabaikan (`<code>Rule::unique(...)-&gt;ignore($trashedUser-&gt;id)</code>`), lalu
                            akun lama di-<code>restore()</code> dan diperbarui dengan data dari form — ID user, riwayat, dan
                            <code>sso_id</code> tetap, tidak terbentuk akun duplikat.
                        </p>
                        <pre class="bg-gray-900 text-teal-300 rounded-xl p-4 text-xs overflow-x-auto leading-relaxed"><code>// Contoh di UserController@store (main-sso)
$trashedUser = null;
if ($request->filled('username')) {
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
        Rule::unique('users', 'username')-&gt;ignore($trashedUser?-&gt;id)],
    // email &amp; nik: pola sama
]);

if ($trashedUser) {
    $trashedUser-&gt;restore();
    $trashedUser-&gt;update($data); // data form terbaru; sync_version ikut naik via observer
    // pesan: "User yang sebelumnya dihapus telah dipulihkan dan diperbarui!"
}</code></pre>
                        <ul class="list-disc ml-5 space-y-1 text-xs">
                            <li>Di <strong>agenda-rapat-rs</strong>, pencocokan hanya memakai username/email (belum ada kolom nik), dan relasi employee ikut ditautkan ulang ke user hasil restore.</li>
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
