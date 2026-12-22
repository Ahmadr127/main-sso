# Panduan Integrasi Sinkronisasi User (SSO â†” Aplikasi Client)

Dokumen kontrak **Sync API** `main-sso` (hub). Berlaku untuk semua aplikasi client
(`pum`, `agenda-rapat-rs`, `supplychain`, dan client baru lainnya).

- Base URL: `https://sso.example` (ganti sesuai environment; selalu HTTPS di production)
- Semua respons JSON.
- **Satu endpoint utama:** `POST /api/sync/reconcile` (push + pull dalam satu panggilan).
- **Ubah password terpusat:** `POST /api/sync/password` (Â§3.1) â€” client meneruskan
  permintaan ganti password ke SSO; hash baru otomatis tersinkron ke client lain.
- Versi halaman HTML: `/sso/integration-guide` (halaman ini adalah ringkasan teks dari
  ketetapan yang sama).

---

## 0. Ketetapan Integrasi (aturan baku, tidak boleh dilanggar)

| # | Ketetapan | Konsekuensi bila dilanggar |
|---|---|---|
| K1 | **Role tidak pernah disinkronkan** (dua arah). Client menolak/mengabaikan `role` pada payload dan tidak membaca role dari snapshot/API SSO. | Eskalasi hak akses: role lokal (mis. `Superadmin`) tertimpa role SSO (`admin`/`staff`). |
| K2 | **Password hanya SSO â†’ Client.** Client menarik hash bcrypt dari snapshot/API SSO dan **tidak pernah** mengirim `password` di `push`. Perubahan password dilakukan **melalui SSO** (`POST /api/sync/password`); client tidak pernah menulis/meng-hash password sendiri. | Password SSO tertimpa password lokal yang basi/acak; login SSO gagal; perubahan password tidak menular ke client lain. |
| K3 | **SSO = source of truth** untuk `name, nik, username, email, password, organization_unit`. | Data SSO tertimpa data lokal pra-sinkronisasi. |
| K4 | **First link tidak boleh menimpa SSO dan tidak boleh membuat konflik.** Push dengan `sso_id = null` **dan** `base_version = null` dijawab `linked` + snapshot server; client langsung memakai snapshot itu. | Ratusan konflik palsu pada sinkronisasi awal; data SSO rusak. |
| K5 | **Saat push berstatus `conflict`, client tidak boleh mengubah apa pun** (data maupun `sso_sync_version`) dan **tidak boleh menerapkan snapshot server** untuk user tersebut pada siklus itu. | Perubahan lokal hilang sebelum admin memutuskan; konflik berulang tanpa henti (ping-pong). |
| K6 | **Satu konflik terbuka per (client, user, operasi).** Push berulang hanya memperbarui baris konflik yang sama (dijaga partial unique index). | Daftar konflik menumpuk (ratusan baris untuk satu user). |
| K7 | **Konflik hanya untuk field yang benar-benar bertabrakan** (three-way merge memakai base per client). Perubahan di field berbeda digabung otomatis. | Konflik palsu pada field yang tidak berubah di kedua sisi. |
| K8 | **Keputusan konflik milik admin SSO** (menu Konflik Sinkronisasi). Setelah diputuskan, `sync_version` server naik dan client menarik snapshot hasilnya pada siklus berikutnya. | Konflik tidak pernah selesai; data client dan server berbeda selamanya. |
| K9 | **Snapshot diterapkan idempotent** berdasarkan `sso_id + sync_version`. Snapshot dengan versi â‰¤ versi lokal boleh diabaikan. | Data lama menimpa data baru saat urutan pull tidak monoton. |
| K10 | **Unit organisasi yang tidak dikenal SSO tidak boleh menggagalkan item.** Pada create, user tetap dibuat tanpa unit dan hasil membawa `warnings`. Pada update, `organization_unit` dari client tidak pernah di-merge. | Item gagal total & user tidak pernah tertaut hanya karena beda granularitas unit. |
| K11 | **Soft delete = tombstone.** `deleted_at` terisi berarti soft delete; selalu cocokkan user dengan `withTrashed()`. | User terhapus dibuat ulang (duplikat) & riwayat terbelah. |
| K12 | **Scheduler wajib jalan** (`php artisan schedule:work` di dev, cron `schedule:run` tiap menit di server). **Tanpa queue worker, tanpa tabel outbox.** | Sinkronisasi tidak pernah berjalan otomatis. |

---

## 1. Autentikasi: token `client_credentials`

Sync API **hanya** menerima Bearer token OAuth2 hasil grant `client_credentials`
(token user/personal access ditolak `401 unauthenticated`).

```http
POST /oauth/token
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials&client_id=<CLIENT_ID>&client_secret=<CLIENT_SECRET>&scope=

# 200: { "access_token": "...", "token_type": "Bearer", "expires_in": 86400 }
# Cache token sampai mendekati expires_in. Rate limit: 60 request/menit per client (429 + Retry-After).
```

Prasyarat (dilakukan admin SSO di dashboard):

1. Client terdaftar sebagai **confidential client** (punya client secret) di menu SSO Clients.
2. Admin membuka **SSO â†’ Sinkronisasi â†’ Klien Sinkronisasi**, mengaktifkan *Aktifkan Sinkronisasi*
   dan flag izin yang dibutuhkan (`can_create_users`, `can_update_users`, `can_delete_users`).
   Flag `can_reset_passwords` terpisah dan hanya diaktifkan bila admin client memang boleh
   mereset password user lain (Â§3.2). Mengaktifkan menambahkan grant `client_credentials`
   (grant authorization code/refresh tetap). Menonaktifkan mencabut token yang beredar.
3. Redirect URI harus sama persis dengan callback client, contoh
   `http://127.0.0.1:8001/auth/sso-callback`.

---

## 2. Kontrak field & versi

| Field | Disinkronkan? | Arah | Catatan |
|---|---|---|---|
| `name` | Ya | dua arah | String, wajib. |
| `nik` | Ya | dua arah | Nullable. Kunci identitas utama (unik di SSO). |
| `username` | Ya | dua arah | Wajib, unik. |
| `email` | Ya | dua arah | Wajib, unik, format email. |
| `password` | Ya | SSO â†’ Client | Hash bcrypt; dibandingkan apa adanya. Client **tidak** push password (K2); perubahan lewat `POST /api/sync/password`, reset admin lewat `POST /api/sync/password/reset`. |
| `organization_unit` | Ya | SSO â†’ Client | Dikirim sebagai **kode** unit. Client memetakan ke unit lokal; kode tak dikenal diabaikan. |
| **`role`** | **TIDAK** | â€” | Dikelola lokal oleh tiap client. Bila tetap dikirim client lama, nilainya **diabaikan** (bukan 422). |
| `sync_version` | Metadata | SSO â†’ Client | Integer, mulai 1. Naik +1 setiap perubahan efektif pada field tersinkron (termasuk soft delete/restore). |
| `deleted_at` | Metadata | dua arah | Tombstone soft delete (K11). |

Snapshot user yang dikirim SSO (di `data[]` pull dan `results[].data`):

```json
{
  "sso_id": 42,
  "name": "Budi Santoso",
  "nik": "3201010101010001",
  "username": "budi",
  "email": "budi@example.test",
  "password": "$2y$12$....",
  "organization_unit": { "id": 3, "code": "KEU", "name": "KEUANGAN", "type": "department" },
  "sync_version": 4,
  "updated_at": "2026-12-18T09:30:00+00:00",
  "deleted_at": null
}
```

- Tidak ada field `role` di snapshot. Bila kode lama masih membaca `$snapshot['role']`, hapus (K1).
- `password` adalah hash bcrypt â€” **jangan** ditampilkan, di-log, atau dikirim balik ke SSO.

---

## 3. Endpoint: `POST /api/sync/reconcile`

Satu panggilan = **push** perubahan lokal + **pull** perubahan SSO.

```json
{
  "cursor": "<meta.next_cursor sebelumnya, atau null>",
  "limit": 100,
  "push": [
    {
      "sso_id": 42,
      "base_version": 3,
      "deleted": false,
      "data": {
        "name": "Budi Santoso",
        "nik": "3201010101010001",
        "username": "budi",
        "email": "budi@example.test",
        "organization_unit": "KEU"
      }
    }
  ]
}
```

- `limit`: jumlah maksimum item *pull* (default 200, maks 500).
- `push`: maksimum 200 item per panggilan.
- `sso_id`: `null` untuk user lokal yang belum tertaut.
- `base_version`: `null` **hanya** saat first link (K4).
- `data`: TANPA `role`, TANPA `password`. Field tak dikenal â†’ item `failed`
  (`validation_failed`). Field `role` dari client lama **diabaikan diam-diam**.
- `organization_unit` boleh `null` bila kode unit lokal tidak ada di SSO (K10).

Respons `200`:

```json
{
  "data": [ { "sso_id": 7, "name": "Ani", "sync_version": 2, "deleted_at": null } ],
  "meta": { "next_cursor": "eyJ1Ijoi...In0", "has_more": false, "server_time": "2026-12-18T09:31:00+00:00" },
  "results": [
    { "index": 0, "operation": "update", "status": "succeeded", "code": "updated",
      "data": { "sso_id": 42, "sync_version": 4 } },
    { "index": 1, "operation": "update", "status": "conflict", "code": "conflict",
      "details": { "code": "conflict", "message": "Data user telah berubah di server SSO.",
                   "conflict_id": 17, "server_version": 2, "conflicting_fields": ["email"],
                   "server_values": { "email": "budi@rsazra.co.id" } } }
  ]
}
```

### Arti `results[*]` (wajib ditangani client)

| status / code | Artinya | Yang harus dilakukan client |
|---|---|---|
| `succeeded` / `created` | User baru dibuat di SSO. | Simpan `sso_id` + `sync_version` dari `data`. |
| `succeeded` / `updated` | Perubahan client diterapkan ke SSO. | Terapkan `data` (snapshot server) ke user lokal. |
| `succeeded` / `unchanged` | Tidak ada perbedaan dengan server (atau loop-breaker). | Perbarui `sso_sync_version` ke `data.sync_version`. |
| `succeeded` / `linked` | First link (K4): user lokal ditautkan ke user SSO yang cocok. | **Wajib** terapkan `data` (snapshot server) ke user lokal. |
| `succeeded` / `deleted` | User di-soft-delete di SSO. | Soft delete user lokal. |
| `succeeded` / `noop` | Delete untuk user yang tidak ada di SSO. | Tidak ada aksi. |
| `conflict` / `conflict` | Field yang sama diubah di kedua sisi. Detail di `details`. | **Jangan ubah apa pun** (K5). Catat log; tunggu admin SSO memutuskan. |
| `failed` / `identity_exists` | NIK/username/email bentrok (`existing_sso_id`, `field`). | Tautkan user lokal ke `existing_sso_id`, kirim ulang siklus berikutnya. |
| `failed` / `sync_forbidden` | Flag izin operasi client tidak aktif. | Minta admin mengaktifkan flag di menu Klien Sinkronisasi. |
| `failed` / `validation_failed` | Data tidak valid (field wajib kosong, field asing, dsb). | Perbaiki data lokal; catat `details.errors`. |
| `failed` / `invalid_base_version` | `base_version` melebihi versi server. | Tarik snapshot dulu (pull), baru push ulang. |

`created` dapat membawa `warnings` (mis. unit organisasi tidak dikenal SSO) â€” user tetap
dibuat dan item berstatus `succeeded`.

Kode error level request: `401 unauthenticated`, `403 sync_disabled`,
`422 validation_failed`, `429` (rate limit), `503 signing_key_unavailable`.
Error per-item tetap dikirim dengan HTTP `200`.

---

## 3.1 Endpoint ubah password: `POST /api/sync/password`

Satu-satunya jalur perubahan password yang benar (K2). Password **tidak pernah**
dikirim lewat `push` reconcile.

Sync API memakai token mesin (`client_credentials`); bila client boleh menulis
password langsung, client mana pun bisa menimpa password user SSO lain tanpa
membuktikan tahu password lama. Endpoint ini mewajibkan **password lama** sebagai
bukti identitas, lalu SSO yang menyimpan hash dan menaikkan `sync_version`.
Client lain menarik hash baru otomatis lewat `sso:sync` (Â±1 menit).

**Autentikasi:** Bearer token `client_credentials` (sama dengan reconcile) + flag
`can_update_users` aktif untuk client tersebut.

```json
POST /api/sync/password
Authorization: Bearer <token>
Content-Type: application/json

{
  "sso_id": 42,
  "current_password": "password-lama-user",
  "password": "password-baru-user",
  "password_confirmation": "password-baru-user"
}
```

Respons `200`:

```json
{
  "status": "success",
  "message": "Password berhasil diubah di SSO.",
  "data": {
    "sso_id": 42,
    "sync_version": 5,
    "password": "$2y$12$...."
  }
}
```

Simpan `data.password` + `data.sync_version` ke user lokal agar kredensial langsung
sama tanpa menunggu siklus sync berikutnya (cast `hashed` Laravel 12 idempotent
untuk hash bcrypt). Jangan pernah menampilkan/men-log hash tersebut.

| HTTP / code | Artinya | Yang harus dilakukan client |
|---|---|---|
| `200 success` | Password diganti di SSO, `sync_version` naik. | Simpan hash + `sso_sync_version` dari `data`. |
| `422 invalid_current_password` | Password lama tidak cocok. | Tampilkan pesan ke user (`errors.current_password`). |
| `422 validation_failed` | Field wajib kosong / password < 6 karakter / konfirmasi tidak sama. | Tampilkan `errors`. |
| `403 sync_forbidden` | Flag `can_update_users` client tidak aktif. | Minta admin mengaktifkan flag di menu Klien Sinkronisasi. |
| `404 user_not_found` | User SSO tidak ada / sudah dihapus. | Jangan retry; tampilkan pesan. |
| `401 / 403 sync_disabled` | Token tidak valid / sinkronisasi client nonaktif. | Ambil token baru; cek pengaturan client. |

Alur wajib di client:

1. Form ubah password: minta **password lama**, password baru, konfirmasi.
2. Jangan `Hash::make` dan jangan menulis `users.password` secara lokal.
3. Panggil `POST /api/sync/password` dengan `sso_id` user + password lama/baru.
4. Bila sukses: tulis hash dari `data.password` + `sso_sync_version` dari
   `data.sync_version` ke baris user lokal.
5. Bila gagal: jangan ubah apa pun di lokal.

---

## 3.2 Endpoint reset password admin: `POST /api/sync/password/reset`

Dipakai saat admin client perlu menetapkan password user lain, mis. ketika membuat
akun baru agar user bisa langsung login. **Tidak memverifikasi password lama**, jadi
dilindungi flag terpisah `can_reset_passwords` (bukan `can_update_users`).

**Autentikasi:** Bearer token `client_credentials` + flag `can_reset_passwords` aktif.

```json
POST /api/sync/password/reset
Authorization: Bearer <token>
Content-Type: application/json

{
  "sso_id": 42,
  "password": "password-baru-user",
  "password_confirmation": "password-baru-user"
}
```

Respons `200`:

```json
{
  "status": "success",
  "message": "Password berhasil direset di SSO.",
  "data": {
    "sso_id": 42,
    "sync_version": 6,
    "password": "$2y$12$...."
  }
}
```

Sama seperti Â§3.1: simpan `data.password` + `data.sync_version` ke baris user lokal.
Setiap pemakaian dicatat di audit log dengan event `user.password_reset`.

| HTTP / code | Artinya | Yang harus dilakukan client |
|---|---|---|
| `200 success` | Password direset di SSO, `sync_version` naik. | Simpan hash + `sso_sync_version` dari `data`. |
| `422 validation_failed` | Field wajib kosong / password < 6 karakter / konfirmasi tidak sama. | Tampilkan `errors`. |
| `403 sync_forbidden` | Flag `can_reset_passwords` client tidak aktif. | Minta admin SSO mengaktifkan flag di menu Klien Sinkronisasi. |
| `404 user_not_found` | User SSO tidak ada / sudah dihapus. | Jangan retry; tampilkan pesan. |
| `401 / 403 sync_disabled` | Token tidak valid / sinkronisasi client nonaktif. | Ambil token baru; cek pengaturan client. |

Pola admin create user di client:

1. Buat user lokal (tanpa menulis password) lalu push ke SSO lewat `reconcile`
   untuk mendapatkan `sso_id`.
2. Panggil `POST /api/sync/password/reset` dengan `sso_id` + password awal.
3. Simpan hash + `sso_sync_version` dari respons ke baris user lokal.
4. Bila flag belum aktif (403): jangan fallback ke `Hash::make`; simpan user tanpa
   password lokal dan minta admin SSO mengaktifkan flag / reset password di SSO.

---

## 4. Merge, first link & konflik

### First link (K4)

Push dengan `sso_id = null` **dan** `base_version = null` dianggap first link. Server
mencocokkan identitas (`sso_id` â†’ `nik` â†’ `username` â†’ `email`), lalu mengembalikan
`code: linked` beserta snapshot server **tanpa** menimpa SSO dan **tanpa** membuat
konflik. Client wajib menerapkan snapshot itu.

### Three-way merge per field (K7)

Server menyimpan *base* per client per user (tabel `sync_user_states`). Untuk setiap
field yang berbeda dari server:

| Server berubah sejak base? | Client berubah sejak base? | Hasil |
|---|---|---|
| Tidak | Ya | Perubahan client diterapkan |
| Ya | Tidak | Pakai nilai server (tanpa konflik) |
| Ya | Ya | Konflik (hanya field ini) |

Tanpa base (client baru/versi lama): field yang berbeda dianggap konflik bila
`base_version < sync_version` server; bila `base_version >= sync_version`, perubahan
client diterapkan.

`organization_unit` **tidak pernah** di-merge saat update (K10). Unit hanya dipakai
saat `create` bila kodenya dikenal SSO.

### Siklus konflik & resolusi (K5, K6, K8)

1. Client push data yang bertabrakan â†’ SSO membuat/memperbarui **satu** baris konflik
   (`status=open`) dan mengembalikan `conflict`.
2. Client **tidak mengubah apa pun**, dan **melewati** user itu saat menerapkan `data[]`
   pull pada siklus yang sama.
3. Admin membuka **Konflik Sinkronisasi** (`/sso/sync/conflicts`) dan memilih
   **Gunakan Data SSO** atau **Gunakan Data Client** (per item, terpilih, atau
   *Selesaikan Semua Konflik Terbuka*).
4. Resolusi menaikkan `sync_version` server bila perlu, menutup konflik lain yang masih
   terbuka untuk (client, user) yang sama, dan mencatat audit log.
5. Client menarik snapshot terbaru pada siklus berikutnya; base client ikut diperbarui
   sehingga konflik yang sama tidak terbuka lagi.

Bila client mengirim ulang data basi yang persis sama setelah admin memilih
"Gunakan Data SSO", server menjawab `unchanged` + snapshot server (loop-breaker) agar
client berhenti mengulang.

Konflik terbuka **tidak** ditutup otomatis walaupun data client sudah sama dengan server
â€” keputusan tetap milik admin.

---

## 5. Implementasi client (wajib)

### 5.1 `.env` / `.env.example`

```env
SSO_BASE_URL=https://sso.example
SSO_CLIENT_ID=<client_id_dari_sso>
SSO_CLIENT_SECRET=<client_secret_dari_sso>
# HARUS sama persis dengan Redirect URI yang didaftarkan di SSO
SSO_REDIRECT_URI=http://127.0.0.1:8001/auth/sso-callback
SSO_SYNC_ENABLED=true
# Role lokal default untuk user BARU hasil pull/login SSO (role user lama tidak diubah)
SSO_DEFAULT_ROLE=staff
```

`SSO_DEFAULT_ROLE` harus berisi nama role yang benar-benar ada di aplikasi klien.

### 5.2 `config/services.php`

```php
'sso' => [
    'base_url'      => env('SSO_BASE_URL'),
    'client_id'     => env('SSO_CLIENT_ID'),
    'client_secret' => env('SSO_CLIENT_SECRET'),
    'redirect_uri'  => env('SSO_REDIRECT_URI'),
    'sync_enabled'  => (bool) env('SSO_SYNC_ENABLED', false),
    'default_role'  => env('SSO_DEFAULT_ROLE'),
],
```

### 5.3 Migration kolom sync

```php
Schema::table('users', function (Blueprint $table) {
    $table->unsignedBigInteger('sso_id')->nullable()->unique()->after('id');
    $table->unsignedBigInteger('sso_sync_version')->nullable()->after('sso_id');
    $table->timestamp('sso_synced_at')->nullable()->after('sso_sync_version');
    $table->softDeletes(); // deleted_at (tombstone sinkronisasi)
});
```

Jalankan `php artisan migrate`. **Tidak ada** kolom role yang perlu ditambahkan â€” role
tetap kolom/pivot lokal yang sudah ada.

### 5.4 `app/Models/User.php`

```php
protected $fillable = [
    'name', 'nik', 'username', 'email', 'password', 'role_id',
    'sso_id', 'sso_sync_version', 'sso_synced_at',
];

protected function casts(): array
{
    return [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed', // Laravel 12: idempotent untuk hash bcrypt/argon
        'sso_sync_version'  => 'integer',
        'sso_synced_at'     => 'datetime',
    ];
}
```

### 5.5 Login SSO (browser) & API token

Alur: redirect ke `/oauth/authorize` â†’ callback tukar `code` â†’ `access_token` â†’ ambil
`/api/user` â†’ cocokkan user lokal (`sso_id` â†’ `nik` â†’ `email` â†’ `username`, semua
`withTrashed()`) â†’ upsert atribut + **salin password hash dari SSO** â†’ login lokal.

Aturan role saat login:

- **User lama:** role lokal tidak pernah disentuh (K1).
- **User baru / belum punya role:** beri role default lokal (`SSO_DEFAULT_ROLE` â†’ role
  lokal, fallback role `staff`/`user` bila ada).

### 5.6 `app/Console/Commands/SsoSyncCommand.php`

```php
// 1) Token client_credentials (cache ~55 menit)
// 2) Ambil user lokal yang berubah ATAU belum tertaut:
$locals = User::withTrashed()->with(['role', 'organizationUnit'])
    ->when($last, fn ($q) => $q->where(fn ($w) => $w->where('updated_at', '>=', $last)->orWhereNull('sso_id')))
    ->orderBy('updated_at')->limit((int) $this->option('limit'))->get();

// 3) Payload push: TANPA role, TANPA password
'data' => [
    'name'              => $user->name,
    'nik'               => $user->nik,
    'username'          => $user->username,
    'email'             => $user->email,
    'organization_unit' => $unitCodeYangDikenalSso, // null bila tak dikenal
]

// 4) Tangani results[]:
foreach ($results as $index => $result) {
    if (($result['status'] ?? null) === 'conflict') {
        $conflicts++;
        $deferred[(int) $local->sso_id] = true; // JANGAN sentuh data lokal (K5)
        continue;
    }
    if (($result['status'] ?? null) !== 'succeeded') {
        $failedAt[] = $local->updated_at;        // item gagal dicoba lagi nanti
        continue;
    }
    $this->applyRemoteUser($result['data']);     // termasuk code "linked"
}

// 5) Pull data[]: lewati user yang konflik pada siklus ini
foreach (($body['data'] ?? []) as $remote) {
    if (isset($deferred[(int) ($remote['sso_id'] ?? 0)])) { continue; }
    $this->applyRemoteUser($remote);
}

// 6) Simpan cursor + jendela push berikutnya (mundur bila ada item gagal)
Cache::put('sso_sync_cursor', $body['meta']['next_cursor']);
```

`applyRemoteUser()` (inti pull):

- match lokal: `sso_id` â†’ `nik` â†’ `email` â†’ `username` (semua `withTrashed()`);
- skip bila `sso_sync_version` lokal `>=` remote DAN status deleted sama;
- isi atribut: `sso_id, sso_sync_version, sso_synced_at, name, nik, username, email`;
- password hash dari SSO â†’ simpan (source of truth);
- **role tidak disentuh.** User baru â†’ role default lokal; user lama â†’ role tetap;
- unit lokal dipetakan dari `remote.organization_unit.code/name`; tak dikenal â†’ lewati;
- bentrok username/email dengan user lokal belum tertaut â†’ adopsi baris itu; bila milik
  user SSO lain â†’ pakai username unik (mis. `<username>_sso_<id>`).

### 5.7 Scheduler (`routes/console.php`)

```php
Schedule::command('sso:sync')->everyMinute()->withoutOverlapping()->runInBackground();
```

### 5.8 Ubah password di client (`ProfileController::updatePassword`)

Ganti implementasi yang biasa memakai `Hash::make` dengan meneruskan permintaan ke SSO:

```php
use Illuminate\Support\Facades\Http;

public function updatePassword(Request $request)
{
    $data = $request->validate([
        'current_password' => ['required', 'string'],
        'password'         => ['required', 'string', 'min:6', 'confirmed'],
    ]);

    $user = $request->user();

    if (! $user->sso_id) {
        return back()->withErrors(['password' => 'Akun belum tertaut ke SSO. Jalankan sso:sync dulu.']);
    }

    $base = rtrim((string) config('services.sso.base_url'), '/');

    // 1) Token client_credentials (cache ~55 menit)
    $token = Cache::remember('sso_sync_token', 3300, function () use ($base) {
        return Http::asForm()->acceptJson()->post($base.'/oauth/token', [
            'grant_type'    => 'client_credentials',
            'client_id'     => config('services.sso.client_id'),
            'client_secret' => config('services.sso.client_secret'),
            'scope'         => '',
        ])->throw()->json('access_token');
    });

    // 2) Teruskan ke SSO â€” JANGAN Hash::make / menulis password lokal
    $res = Http::withToken($token)->acceptJson()->post($base.'/api/sync/password', [
        'sso_id'                => $user->sso_id,
        'current_password'      => $data['current_password'],
        'password'              => $data['password'],
        'password_confirmation' => $data['password_confirmation'],
    ]);

    if ($res->status() === 422) {
        $errors = $res->json('errors', []);
        return back()->withErrors($errors ?: ['password' => $res->json('message', 'Data tidak valid.')]);
    }

    if (! $res->successful()) {
        Log::warning('SSO password change failed', ['status' => $res->status(), 'code' => $res->json('code')]);
        return back()->withErrors(['password' => 'Gagal mengubah password di SSO. Coba lagi.']);
    }

    // 3) Sukses: simpan hash + sso_sync_version dari SSO (cast hashed = idempotent)
    $user->forceFill([
        'password'         => $res->json('data.password'),
        'sso_sync_version' => $res->json('data.sync_version'),
        'sso_synced_at'    => now(),
    ])->save();

    return back()->with('success', 'Password berhasil diubah.');
}
```

### 5.9 Reset password admin (`SsoPasswordService::reset`)

Dipakai saat admin client membuat user baru dan perlu menetapkan password awal.
Membutuhkan flag `can_reset_passwords`.

```php
public function reset(User $user, string $password): array
{
    if (! $user->sso_id) {
        throw new RuntimeException('Akun belum tertaut ke SSO.');
    }

    $res = $this->http()->post($this->base().'/api/sync/password/reset', [
        'sso_id'                => $user->sso_id,
        'password'              => $password,
        'password_confirmation' => $password,
    ]);

    if ($res->status() === 403) {
        throw new RuntimeException('Client belum diizinkan reset password (can_reset_passwords).');
    }

    if (! $res->successful()) {
        throw new RuntimeException('Gagal reset password di SSO.');
    }

    $user->forceFill([
        'password'         => $res->json('data.password'),
        'sso_sync_version' => $res->json('data.sync_version'),
    ])->save();

    return $res->json('data');
}
```

Bila flag belum aktif (403): jangan fallback ke `Hash::make`. Simpan user tanpa
password lokal dan minta admin SSO mengaktifkan flag / reset password di SSO.

**Jangan pernah** meng-hash password baru secara lokal, menulis `users.password` tanpa lewat
SSO, atau mengirim `password` di payload `reconcile` (K2). Bila panggilan SSO gagal, jangan
ubah baris user lokal sama sekali.

---

## 6. Menjalankan & verifikasi

```bash
php artisan migrate
php artisan cache:clear
php artisan schedule:work     # wajib agar sso:sync otomatis jalan
php artisan sso:sync          # tes sekali jalan
# cek storage/logs/laravel.log (cari "sso:sync")
```

Kriteria lulus verifikasi:

1. `sso:sync` selesai tanpa exception; `konflik=0` dan `gagal=0` pada sinkronisasi awal
   yang bersih.
2. Distribusi role lokal **tidak berubah** dibanding sebelum sync (`GROUP BY role`).
3. Jumlah konflik terbuka di `sync_conflicts` tetap **0** setelah beberapa kali sync
   berturut-turut (tidak ada ping-pong).
4. Menjalankan `sso:sync` 2â€“3x berturut-turut: run terakhir `pull_diterapkan=0` dan
   `konflik=0`.
5. Uji konflik sengaja: ubah field yang sama di SSO dan di client, lalu sync â†’ harus
   muncul **tepat 1** baris konflik dengan `base_values` terisi, dan data lokal tidak
   tertimpa.
6. Setelah admin resolve konflik, sync berikutnya menarik snapshot hasil resolusi dan
   tidak membuka konflik baru.

Konflik dilihat/di-resolve di **Konflik Sinkronisasi**; izin client diatur di
**Klien Sinkronisasi**.

---

## 7. Pemetaan per client

SSO hanya punya **14 unit organisasi** (`MUTU, PENMED, SDM, DIR, PTASP, PELMED, KEU,
IT, AKPAJ, LEGAL, DIVKEP, SEKR, UMUM, MARK`) dan role internal sendiri (`admin, user,
manager, staff, direktur, hospital_director, presiden_komisaris, kepala`). Client yang
punya struktur lebih rinci wajib memetakan, bukan memaksa SSO mengikuti.

| Client | Role lokal | Unit organisasi | Catatan |
|---|---|---|---|
| `pum` | 17 role lokal (`staff, koordinator, penanggung_jawab, manager, dokter_spesialis, kepala_unit/_instalasi, manager_pt, admin, direktur_pt, supervisor, hospital_director, manajer_keuangan, Manager fatp, presiden_komisaris, kepala, ...`) | `users.organization_unit_id` (61 unit). Hanya kode yang ada di SSO yang dipush; sisanya dipetakan lewat alias atau dikirim `null`. | Role tunggal (`role_id`). User baru dari SSO memakai `SSO_DEFAULT_ROLE=staff`. |
| `agenda-rapat-rs` | `Superadmin`, `Admin`, `Staff` (many-to-many `role_user`) | Lewat `employees.unit_id`; dipetakan via daftar identifier + alias. | User tanpa `nik` memakai `employees.nip` sebagai NIK saat push. Jangan pernah memetakan `Superadmin` ke role SSO. |
| `supplychain` | 17 role lokal (`staff, koordinator, penanggung_jawab, manager, dokter_spesialis, kepala_unit/_instalasi, purchasing, presiden_komisaris, kepala, admin, supervisor, manager_keuangan, hospital_director, manager_fatp, general_manager_pt, manager_it, direktur_pt`) | Pivot `departments` (63 departemen, `is_primary`). Kode yang dikirim = kode departemen primary. | Role tunggal (`role_id`). |
| `serah-terima-asset` | Role lokal via `role_id` + permission lokal (`manage_users`, `manage_departments`) | Tabel lokal `departments` (`users.department_id`). Departemen dibuat otomatis dari snapshot SSO; admin boleh merapikan/menambah lewat CRUD lokal (tidak disinkronkan balik). | CRUD user + departemen penuh di lokal; password hanya lewat SSO (Â§3.1 self-service, Â§3.2 reset admin). |
| `asset_it` | Role lokal via `role_id` + permission lokal (`manage_users`, `manage_departments`) | Tabel lokal `departments` (`users.department_id`) + `organization_unit_id` legacy. | CRUD user + departemen penuh di lokal; password hanya lewat SSO (`SsoPasswordService` change + reset); kolom `must_change_password` direset ke `false` setiap perubahan sukses. |

---

## 8. Catatan penting / gotcha

- **Redirect URI mismatch** = penyebab paling umum token exchange gagal. Samakan persis
  dengan yang didaftarkan di SSO.
- **Role bukan milik SSO.** Jangan pernah memetakan role SSO ke role lokal (mis. `admin`
  SSO â†’ `Superadmin` lokal). Ini pernah menyebabkan eskalasi hak akses.
- **Jangan push password** dari klien ke SSO. Password hanya ditarik dari SSO; ubah
  password lewat `POST /api/sync/password` (Â§3.1) atau reset oleh admin lewat
  `POST /api/sync/password/reset` (Â§3.2, butuh flag `can_reset_passwords`), lalu simpan
  hash + `sync_version` dari respons. Jangan pernah `Hash::make` lokal.
- **Jangan menaikkan `sso_sync_version` saat konflik** dan jangan menerapkan snapshot
  server untuk user yang konflik pada siklus itu.
- **Granularitas unit berbeda.** PUM 61 unit, supplychain 63 departemen, SSO 14 unit.
  Push kode yang tidak dikenal SSO hanya menghasilkan `warnings`.
- **Scheduler wajib jalan** (`php artisan schedule:work` di dev, cron `schedule:run` tiap
  menit di server).
- **Soft delete / restore**: sync membawa status deleted; pakai `withTrashed()` saat
  mencocokkan user.
- **Keamanan**: endpoint `/api/user` SSO mengembalikan field sinkronisasi (termasuk
  password hash) untuk klien tepercaya; lindungi dengan HTTPS + izin client yang ketat
  di production. Jangan pernah menampilkan/men-log hash password.
- **User yang pernah dihapus dibuat ulang â†’ "username has already been taken"**:
  sebelum validasi `unique`, cari user terhapus yang cocok (`username` â†’ `email` â†’
  `nik`), abaikan dari aturan `unique` dengan `Rule::unique(...)->ignore($trashedUser->id)`,
  lalu `restore()` dan perbarui akun lama. Jangan mengganti username dengan akhiran â€”
  identitas user akan terbelah. Di Sync API, bentrok dengan user terhapus dijawab
  `identity_exists` + `existing_sso_id`; client harus menautkan ke akun lama itu.
