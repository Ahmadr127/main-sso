# Panduan Integrasi Sinkronisasi User (SSO ↔ Aplikasi Client)

Dokumen kontrak **Sync API** `main-sso` (hub). Berlaku untuk semua aplikasi client
(`pum`, `agenda-rapat-rs`, `supplychain`, dan client baru lainnya).

- Base URL: `https://sso.example` (ganti sesuai environment; selalu HTTPS di production)
- Semua respons JSON.
- **Satu endpoint utama:** `POST /api/sync/reconcile` (push + pull dalam satu panggilan).
- Versi halaman HTML: `/sso/integration-guide` (halaman ini adalah ringkasan teks dari
  ketetapan yang sama).

---

## 0. Ketetapan Integrasi (aturan baku, tidak boleh dilanggar)

| # | Ketetapan | Konsekuensi bila dilanggar |
|---|---|---|
| K1 | **Role tidak pernah disinkronkan** (dua arah). Client menolak/mengabaikan `role` pada payload dan tidak membaca role dari snapshot/API SSO. | Eskalasi hak akses: role lokal (mis. `Superadmin`) tertimpa role SSO (`admin`/`staff`). |
| K2 | **Password hanya SSO → Client.** Client menarik hash bcrypt dari snapshot/API SSO dan **tidak pernah** mengirim `password` di `push`. | Password SSO tertimpa password lokal yang basi/acak; login SSO gagal. |
| K3 | **SSO = source of truth** untuk `name, nik, username, email, password, organization_unit`. | Data SSO tertimpa data lokal pra-sinkronisasi. |
| K4 | **First link tidak boleh menimpa SSO dan tidak boleh membuat konflik.** Push dengan `sso_id = null` **dan** `base_version = null` dijawab `linked` + snapshot server; client langsung memakai snapshot itu. | Ratusan konflik palsu pada sinkronisasi awal; data SSO rusak. |
| K5 | **Saat push berstatus `conflict`, client tidak boleh mengubah apa pun** (data maupun `sso_sync_version`) dan **tidak boleh menerapkan snapshot server** untuk user tersebut pada siklus itu. | Perubahan lokal hilang sebelum admin memutuskan; konflik berulang tanpa henti (ping-pong). |
| K6 | **Satu konflik terbuka per (client, user, operasi).** Push berulang hanya memperbarui baris konflik yang sama (dijaga partial unique index). | Daftar konflik menumpuk (ratusan baris untuk satu user). |
| K7 | **Konflik hanya untuk field yang benar-benar bertabrakan** (three-way merge memakai base per client). Perubahan di field berbeda digabung otomatis. | Konflik palsu pada field yang tidak berubah di kedua sisi. |
| K8 | **Keputusan konflik milik admin SSO** (menu Konflik Sinkronisasi). Setelah diputuskan, `sync_version` server naik dan client menarik snapshot hasilnya pada siklus berikutnya. | Konflik tidak pernah selesai; data client dan server berbeda selamanya. |
| K9 | **Snapshot diterapkan idempotent** berdasarkan `sso_id + sync_version`. Snapshot dengan versi ≤ versi lokal boleh diabaikan. | Data lama menimpa data baru saat urutan pull tidak monoton. |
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
2. Admin membuka **SSO → Sinkronisasi → Klien Sinkronisasi**, mengaktifkan *Aktifkan Sinkronisasi*
   dan flag izin yang dibutuhkan (`can_create_users`, `can_update_users`, `can_delete_users`).
   Mengaktifkan menambahkan grant `client_credentials` (grant authorization code/refresh tetap).
   Menonaktifkan mencabut token yang beredar.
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
| `password` | Ya | SSO → Client | Hash bcrypt; dibandingkan apa adanya. Client **tidak** push password (K2). |
| `organization_unit` | Ya | SSO → Client | Dikirim sebagai **kode** unit. Client memetakan ke unit lokal; kode tak dikenal diabaikan. |
| **`role`** | **TIDAK** | — | Dikelola lokal oleh tiap client. Bila tetap dikirim client lama, nilainya **diabaikan** (bukan 422). |
| `sync_version` | Metadata | SSO → Client | Integer, mulai 1. Naik +1 setiap perubahan efektif pada field tersinkron (termasuk soft delete/restore). |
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
- `password` adalah hash bcrypt — **jangan** ditampilkan, di-log, atau dikirim balik ke SSO.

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
- `data`: TANPA `role`, TANPA `password`. Field tak dikenal → item `failed`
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

`created` dapat membawa `warnings` (mis. unit organisasi tidak dikenal SSO) — user tetap
dibuat dan item berstatus `succeeded`.

Kode error level request: `401 unauthenticated`, `403 sync_disabled`,
`422 validation_failed`, `429` (rate limit), `503 signing_key_unavailable`.
Error per-item tetap dikirim dengan HTTP `200`.

---

## 4. Merge, first link & konflik

### First link (K4)

Push dengan `sso_id = null` **dan** `base_version = null` dianggap first link. Server
mencocokkan identitas (`sso_id` → `nik` → `username` → `email`), lalu mengembalikan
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

1. Client push data yang bertabrakan → SSO membuat/memperbarui **satu** baris konflik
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
— keputusan tetap milik admin.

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

Jalankan `php artisan migrate`. **Tidak ada** kolom role yang perlu ditambahkan — role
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

Alur: redirect ke `/oauth/authorize` → callback tukar `code` → `access_token` → ambil
`/api/user` → cocokkan user lokal (`sso_id` → `nik` → `email` → `username`, semua
`withTrashed()`) → upsert atribut + **salin password hash dari SSO** → login lokal.

Aturan role saat login:

- **User lama:** role lokal tidak pernah disentuh (K1).
- **User baru / belum punya role:** beri role default lokal (`SSO_DEFAULT_ROLE` → role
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

- match lokal: `sso_id` → `nik` → `email` → `username` (semua `withTrashed()`);
- skip bila `sso_sync_version` lokal `>=` remote DAN status deleted sama;
- isi atribut: `sso_id, sso_sync_version, sso_synced_at, name, nik, username, email`;
- password hash dari SSO → simpan (source of truth);
- **role tidak disentuh.** User baru → role default lokal; user lama → role tetap;
- unit lokal dipetakan dari `remote.organization_unit.code/name`; tak dikenal → lewati;
- bentrok username/email dengan user lokal belum tertaut → adopsi baris itu; bila milik
  user SSO lain → pakai username unik (mis. `<username>_sso_<id>`).

### 5.7 Scheduler (`routes/console.php`)

```php
Schedule::command('sso:sync')->everyMinute()->withoutOverlapping()->runInBackground();
```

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
4. Menjalankan `sso:sync` 2–3x berturut-turut: run terakhir `pull_diterapkan=0` dan
   `konflik=0`.
5. Uji konflik sengaja: ubah field yang sama di SSO dan di client, lalu sync → harus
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

---

## 8. Catatan penting / gotcha

- **Redirect URI mismatch** = penyebab paling umum token exchange gagal. Samakan persis
  dengan yang didaftarkan di SSO.
- **Role bukan milik SSO.** Jangan pernah memetakan role SSO ke role lokal (mis. `admin`
  SSO → `Superadmin` lokal). Ini pernah menyebabkan eskalasi hak akses.
- **Jangan push password** dari klien ke SSO. Password hanya ditarik dari SSO.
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
- **User yang pernah dihapus dibuat ulang → "username has already been taken"**:
  sebelum validasi `unique`, cari user terhapus yang cocok (`username` → `email` →
  `nik`), abaikan dari aturan `unique` dengan `Rule::unique(...)->ignore($trashedUser->id)`,
  lalu `restore()` dan perbarui akun lama. Jangan mengganti username dengan akhiran —
  identitas user akan terbelah. Di Sync API, bentrok dengan user terhapus dijawab
  `identity_exists` + `existing_sso_id`; client harus menautkan ke akun lama itu.
