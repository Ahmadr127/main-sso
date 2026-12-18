# Analisis dan Rancangan Pengembangan SSO

| Item | Keterangan |
|---|---|
| Proyek | `C:\Programming\main-sso` (Laravel + Passport 13) |
| Basis analisis | Branch `refactor-sso`, commit `eafda3b` |
| Tanggal | 18 Desember 2026 |
| Status | Final — rancangan disetujui sebagai acuan implementasi; implementasi berjalan (belum di-commit) |
| Dokumen terkait | [task-pengembangan-sso.md](task-pengembangan-sso.md) |

---

## 1. Ringkasan Eksekutif

`main-sso` sudah berfungsi sebagai **Identity Provider (IdP)** berbasis Laravel Passport 13
(Authorization Code Grant) dengan dashboard manajemen user, role/permission, organisasi, dan
SSO client. Namun sistem belum memiliki:

- manajemen **signing key** OAuth2 melalui dashboard (masih CLI),
- **audit log** dan riwayat perubahan data user,
- mekanisme **sinkronisasi data user** dua arah dengan aplikasi client.

Rancangan ini mempertahankan seluruh alur SSO yang berjalan dan menambahkan fitur secara
**aditif** (tanpa breaking change), dengan memanfaatkan komponen yang sudah ada (Passport,
RBAC kustom, Blade + Tailwind + Alpine, PostgreSQL, queue/cache/session database, PhpSpreadsheet).

Urutan pengerjaan yang direkomendasikan:

```
Fase 0  Prasyarat keamanan & kualitas data
Fase 1  Audit Log + Riwayat Perubahan User
Fase 2  Manajemen Signing Key            (paralel setelah fondasi audit)
Fase 3  Sinkronisasi Data User dua arah  (setelah audit + riwayat user)
Fase 4  Hardening, dokumentasi, rollout
```

### 1.1 Interpretasi "Generate Key"

Di proyek ini, key yang pembuatannya masih melalui CLI adalah pasangan kunci RSA milik
Laravel Passport/OAuth2 (`php artisan passport:keys`), yang oleh `AppServiceProvider` dimuat
dari `storage_path()` (`storage/oauth-private.key` dan `storage/oauth-public.key`).
Key ini dipakai untuk menandatangani dan memverifikasi access token OAuth2.

Karena itu fokus **Generate Key** pada rancangan ini adalah **manajemen OAuth2 signing key**:
melihat status & metadata key, membuat key, merotasi (memperbarui), dan mencabut key.

Yang **tidak** termasuk di fitur ini:

- `APP_KEY` Laravel — tetap dibuat via CLI saat instalasi (`php artisan key:generate`) karena
  rotasi dari web akan memutus semua session/cookie dan merusak data terenkripsi.
- **Client secret** sudah dibuat melalui dashboard SSO Clients; rotasi/revoke menjadi task
  pendukung prioritas P2.
- **Personal Access Token** user (dibuat oleh `POST /api/login` untuk mobile/API) dicatat
  sebagai backlog P3.

---

## 2. Analisis Kondisi Sistem Saat Ini

### 2.1 Stack dan konfigurasi

| Komponen | Kondisi saat ini | Sumber |
|---|---|---|
| Framework | Laravel 12.27.1, PHP `^8.2` (lokal 8.4.27) | `composer.json` |
| OAuth2 Server | Laravel Passport 13.0 (`OAuth2 Authorization Code Grant`) | `composer.json`, `config/passport.php` |
| Database | PostgreSQL (`DB_CONNECTION=pgsql`, database `main_sso`); test memakai SQLite in-memory | `.env.example`, `.env`, `phpunit.xml` |
| Session / Cache / Queue | Driver `database`; tabel `jobs`, `job_batches`, `failed_jobs` sudah ada | `.env.example`, migrasi jobs |
| Frontend | Blade + Tailwind (CDN) + Alpine.js (CDN), JavaScript di `public/js` | `layouts/app.blade.php` |
| Excel | `phpoffice/phpspreadsheet` untuk import user | `UserImportController` |
| Spreadsheet | `phpseclib3` tersedia sebagai dependency transitif Passport | `vendor/laravel/passport/src/Console/KeysCommand.php` |
| Test | Hanya `tests/Feature/ExampleTest.php` dan `tests/Unit/ExampleTest.php` (stub) | folder `tests` |
| Working tree | Ada perubahan pra-ada pada `package-lock.json` (tidak disentuh) | `git status` |

### 2.2 Fitur yang sudah tersedia

| Area | Implementasi saat ini | Status |
|---|---|---|
| Autentikasi web | Login email/username (`AuthController`), register publik, logout, profil (hanya lihat) | Ada; register publik bermasalah (lihat §3) |
| RBAC | Tabel `roles`, `permissions`, `role_permission`; middleware alias `permission` (`CheckPermission`); permission di-seed di `RolePermissionSeeder` | Ada; belum granular untuk fitur baru |
| Manajemen user | CRUD via `UserController` (name, nik, username, email, password, role_id); import Excel via `UserImportController` | Ada; belum lengkap (org unit, riwayat) |
| Organisasi | CRUD `organization-types` dan `organization-units`; tambah/hapus anggota dan kepala unit | Ada |
| SSO Clients | Daftar, buat, hapus client (Passport `createAuthorizationCodeGrantClient`), panduan integrasi | Ada; belum ada edit/rotasi secret/audit |
| OAuth2 SSO | `/oauth/authorize` (Passport) + custom view `sso/authorize.blade.php`; syarat eligible: NIK & username terisi (`CheckSsoEligible`) | Berjalan |
| API SSO | `POST /api/login` (login langsung → Personal Access Token), `GET /api/user` (Bearer token, data user + role + organization unit) | Berjalan |
| Dashboard | Statistik singkat, tombol peluncur aplikasi SSO terintegrasi, aksi cepat | Ada |
| Panduan integrasi | Halaman `/sso/integration-guide` dan file `SSO_INTEGRATION.md` | Ada; sebagian tidak sinkron dengan implementasi |

Permission yang saat ini di-seed (`database/seeders/RolePermissionSeeder.php`):

`manage_roles`, `manage_permissions`, `view_dashboard`, `manage_users`,
`manage_organization_types`, `manage_organization_units`, `manage_sso_clients`.
Role `admin` mendapat semua permission; role `user` hanya `view_dashboard`.

### 2.3 Alur SSO yang berjalan

```
Client App                         main-sso (IdP)                       User
   |  GET /auth/sso/redirect          |                                  |
   |--------------------------------->| /oauth/authorize                 |
   |                                  |  - cek login session             |
   |                                  |  - CheckSsoEligible (NIK+username)|
   |                                  |  - tampilkan consent (jika perlu)|
   |  redirect callback?code=...      |                                  |
   |<---------------------------------|                                  |
   |  POST /oauth/token (code)        |                                  |
   |--------------------------------->| access_token (RSA-signed)        |
   |  GET /api/user (Bearer)          |                                  |
   |--------------------------------->| {status, data:{id,name,nik,     |
   |<---------------------------------|  username,email,role,org_unit}}  |
   |  updateOrCreate user lokal       |                                  |
   |  login lokal                     |                                  |
```

Detail penting yang ditemukan:

- `AppServiceProvider` memanggil `Passport::loadKeysFrom(storage_path())`,
  menetapkan `authorizationView('sso.authorize')`, serta masa berlaku token:
  access token 1 hari, refresh token 30 hari, personal access token 6 bulan.
- Direktori `storage/` saat analisis **tidak berisi** `oauth-private.key` maupun
  `oauth-public.key` (keduanya di-ignore oleh `.gitignore` baris 19). Tanpa key, endpoint
  OAuth tidak dapat menandatangani token → harus di-generate via CLI.
- `CheckSsoEligible` terpasang di group middleware `web` dan hanya aktif untuk path
  `oauth/authorize`. User tanpa NIK/username diarahkan ke route `profile.index`.
- `GET /api/user` membungkus respons dalam `{ "status": "success", "data": { ... } }`.
- Client (PUM, supplychain) menyalin data user **hanya saat login**:
  cari user lokal berdasarkan NIK, lalu update `name`, `email`, `username` (atau buat user baru
  dengan password random). Tidak ada sinkronisasi di luar momen login.

### 2.4 Operasional

- `composer dev` menjalankan `php artisan serve`, `queue:listen`, dan `npm run dev`.
  Namun di produksi belum ada dokumentasi kebutuhan **queue worker** dan **scheduler**.
- `.gitignore` mengabaikan `/storage/*.key`, sehingga key tidak ikut repositori (benar),
  tetapi juga tidak ada mekanisme backup/restore/rotasi yang terdokumentasi.
- README masih berupa README starterpack Laravel generik dan belum menjelaskan SSO,
  Passport key, maupun arsitektur aplikasi.

---

## 3. Kekurangan, Masalah, dan Risiko

Klasifikasi: **K** = Kritis, **T** = Tinggi, **S** = Sedang, **R** = Rendah.

| ID | Temuan | Bukti | Dampak | Tingkat |
|---|---|---|---|---|
| G-01 | Registrasi publik menerima `role_id` bebas dari input user | `AuthController::register` (baris 56–81) + route guest `/register` (`routes/web.php` baris 30–35) | Siapa pun dapat mendaftar sebagai `admin` → eskalasi hak akses penuh | K |
| G-02 | Signing key Passport hanya bisa dibuat via CLI; tidak ada UI status/rotasi/pencabutan; key tidak ada di `storage/` saat analisis | `AppServiceProvider` baris 28–30; `KeysCommand.php`; isi `storage/` | Operator non-CLI tidak bisa menyiapkan/mengelola key; rotasi darurat lambat; tidak ada jejak audit | T |
| G-03 | Tidak ada audit log sama sekali | Tidak ada model/tabel/middleware audit di `app/` dan `database/migrations` | Aktivitas penting (login, CRUD, perubahan role/konfigurasi, key) tidak dapat ditelusuri | T |
| G-04 | Tidak ada riwayat perubahan data user (nilai sebelum/sesudah, pelaku, sumber) | `UserController::update`, `UserImportController::import` langsung update tanpa pencatatan | Tidak bisa audit perubahan identitas/role/unit; sulit investigasi insiden | T |
| G-05 | Tidak ada sinkronisasi user dua arah; data hanya disalin saat login | Callback SSO di PUM & supplychain; `routes/api.php` hanya `/api/login` dan `/api/user` | Perubahan di SSO tidak sampai ke client sampai user login ulang; perubahan di client tidak kembali ke SSO; hapus/nonaktifkan user tidak tersinkron | T |
| G-06 | Login web & API tanpa rate limiting dan tanpa pencatatan percobaan gagal | `AuthController::login`; `Api\AuthController::login`; tidak ada throttle | Rentan brute force/credential stuffing | T |
| G-07 | Import user memakai password default hardcoded `'rsazra'` untuk semua user baru | `UserImportController` baris 192 | Password diketahui umum; tidak ada paksaan ganti password | T |
| G-08 | `hasPermission()`/`hasRole()` mengasumsikan `role` tidak null; `role_id` nullable di DB | `User.php` baris 60–71; `Role::hasPermission`; migrasi `role_id` nullable | User tanpa role dapat memicu error 500 saat cek permission, bukan 403 | S |
| G-09 | Profil hanya bisa dilihat, tidak bisa diedit, padahal `CheckSsoEligible` mengarahkan user ke profil untuk melengkapi NIK/username | `ProfileController` hanya `index`; `profile/view.blade.php` baris 73–76; `CheckSsoEligible` baris 36–45 | User tanpa NIK/username buntu; harus minta admin | S |
| G-10 | CRUD user via dashboard belum bisa mengatur `organization_unit_id`; unit hanya diubah dari halaman unit organisasi | `UserController::store/update`; `OrganizationUnitController::addMember` | Perubahan data user tersebar di dua tempat; menyulitkan konsistensi riwayat/sync | S |
| G-11 | Manajemen SSO client belum lengkap: tidak ada edit redirect URI/nama, rotasi secret, atau revoke terpisah dari hard delete; secret ditampilkan dengan parsing regex flash message | `SsoClientController` baris 59–68; `sso/clients/index.blade.php` baris 28–35; `ClientRepository` | Operasional client bermasalah (ganti domain, secret bocor) tanpa jalur aman | S |
| G-12 | Kualitas data identitas belum terjamin: `nik` nullable dan tidak unique di DB walau dipakai client sebagai kunci pencocokan; validasi unique hanya di form | migrasi `add_nik_to_users_table`; `UserController` validasi; callback client | Duplikasi NIK dapat membuat sinkronisasi & login ambigu | S |
| G-13 | Dokumentasi integrasi tidak konsisten dengan implementasi | `SSO_INTEGRATION.md` baris 102–116 mengakses `$ssoUser['email']` langsung (padahal respons dibungkus `{status,data}`), memakai `Http::post` (bukan `asForm()` seperti di client), dan menulis email sebagai key lalu NIK sebagai identifier utama | Integrasi baru gagal/ambigu; memperbesar biaya support | S |
| G-14 | Tidak ada automated test fitur (hanya stub) | folder `tests` | Regresi tidak terdeteksi saat menambah audit/key/sync | S |
| G-15 | Hard delete user & SSO client; tidak ada soft delete/tombstone | `UserController::destroy`; `SsoClientController::destroy` | Sinkronisasi penghapusan tidak bisa dilacak; riwayat kehilangan referensi | S |
| G-16 | Perubahan password oleh admin tidak mencabut token/session user; tidak ada endpoint logout/revoke token API | `UserController::update`; `Api\AuthController` hanya `login` | Token lama tetap berlaku setelah reset password | S |
| G-17 | Postman collection berisi kredensial contoh (`superadmin`/`password`) | `API_SSO_Postman_Collection.json` baris 19–31 | Risiko kredensial nyata masuk repositori bila dipakai di lingkungan nyata | R |
| G-18 | Query N+1 pada daftar user (`with('role')` tetapi view mengakses `organizationUnit`) | `UserController::index` baris 15; `users/index.blade.php` baris 83 | Performa menurun seiring jumlah user | R |
| G-19 | `.env.example` belum mencantumkan konfigurasi Passport/SSO, `FORCE_HTTPS`; README belum mendokumentasikan SSO | `.env.example`, `README.md` | Setup environment baru rawan salah konfigurasi | R |

### 3.1 Yang sudah baik dan harus dipertahankan

- Pemisahan jelas antara IdP (`main-sso`) dan client; OAuth2 Authorization Code Grant standar.
- Tabel Passport 13 sudah mendukung `redirect_uris`/`grant_types` JSON dan secret ter-hash.
- RBAC kustom sederhana dan mudah diperluas dengan permission baru.
- `CheckSsoEligible` mencegah user tanpa identitas SSO masuk ke flow authorize.
- Pola UI konsisten (layout sidebar hijau, toast, komponen filter tabel) → fitur baru mengikuti pola yang sama.
- Sudah ada tabel `jobs`/`failed_jobs` dan queue driver database → siap dipakai untuk pekerjaan terjadwal/retry di sisi client.

### 3.2 Fitur yang terlihat "mirip" tetapi tidak boleh diduplikasi

| Kebutuhan | Status | Keputusan |
|---|---|---|
| Manajemen SSO client | Sudah ada (`SsoClientController`) | Perluas, jangan buat modul baru |
| Pengaturan role/permission | Sudah ada | Cukup tambah permission baru + audit |
| CRUD user | Sudah ada | Tambah riwayat, soft delete, kolom sinkronisasi |
| Generate key | Hanya CLI Passport | Buat modul baru khusus signing key OAuth2 |
| Audit/history | Belum ada | Satu fondasi `audit_logs` untuk keduanya |
| Sinkronisasi user | Belum ada | API + settings + dashboard baru |

---

## 4. Rancangan Arsitektur Pengembangan

### 4.1 Prinsip dan batasan

1. **Aditif & kompatibel** — bentuk respons `/api/user`, alur OAuth, dan route yang ada tidak diubah secara breaking. Client lama tetap berjalan tanpa sinkronisasi.
2. **Tidak menambah framework berat** — tetap Blade + Tailwind + Alpine, tidak menambah Spatie ActivityLog/Livewire/Inertia. `phpseclib/phpseclib` dijadikan dependency eksplisit di `composer.json` (saat ini transitif via Passport).
3. **Single source of truth untuk jejak** — satu tabel `audit_logs` dipakai untuk audit global dan riwayat perubahan user (tampilan terfilter), menghindari dual-write.
4. **Sederhana untuk operasional** — sinkronisasi client-initiated (pull/push periodik), tanpa broker pesan; retry di sisi client dengan outbox dan di sisi server dengan idempotency.
5. **Keamanan default** — permission baru di-seed ke `admin` saja, aksi sensitif butuh konfirmasi password, rahasia tidak pernah dicatat di audit/log, rate limit pada endpoint login & sync.
6. **Siap dikembangkan** — logika domain ditempatkan di Service/Action (`App\Services`) dan dicatat lewat satu `AuditLogger`, bukan tersebar di controller.

### 4.2 Arsitektur target

```
┌──────────────────────────── main-sso (IdP) ─────────────────────────────┐
│                                                                          │
│  Dashboard Web (Blade + Alpine)          API v1 (routes/api.php)          │
│  ┌────────────────────────────┐          ┌─────────────────────────────┐ │
│  │ Users (+ Riwayat User)     │          │ POST /api/login (existing)  │ │
│  │ Roles/Permissions, Org     │          │ GET  /api/user (existing +  │ │
│  │ SSO Clients                │          │      field aditif)          │ │
│  │ Signing Keys      [BARU]   │          │ Sync API (client token)     │ │
│  │ Audit Log         [BARU]   │          │  GET/POST/PATCH/DELETE      │ │
│  │ Sinkronisasi:             │          │  /api/sync/users            │ │
│  │  - Klien & izin   [BARU]   │          └──────────────┬──────────────┘ │
│  │  - Konflik        [BARU]   │                         │                │
│  └──────────────┬─────────────┘                         │                │
│                 │                                       │                │
│  ┌──────────────▼───────────────────────────────────────▼─────────────┐  │
│  │ Domain Services                                                    │  │
│  │  AuditLogger │ UserHistoryRecorder │ SigningKeyService             │  │
│  │  UserSyncService (pull, push, merge, resolve conflict)            │  │
│  └──────┬───────────────────┬──────────────────┬────────────────────┘  │
│         │                   │                  │                        │
│  ┌──────▼──────┐   ┌────────▼─────────┐  ┌─────▼──────────────────┐    │
│  │ audit_logs  │   │ signing_keys     │  │ users (+sync_version,  │    │
│  │ (append-only)│  │ + file key store │  │ deleted_at, uniq NIK)  │    │
│  └─────────────┘   │ storage/*.key    │  │ sso_client_settings    │    │
│                    └──────────────────┘  │ sync_operations        │    │
│  Passport (oauth_clients, tokens, ...)   │ sync_conflicts         │    │
│                                          └────────────────────────┘    │
└──────────────────────────────────────────────────────────────────────────┘
                                   ▲
                                   │ HTTPS: OAuth2 + Sync API (Bearer client token)
                     ┌─────────────┴─────────────┐
                     │ Client App (PUM, dll.)     │
                     │  - Login SSO (existing)    │
                     │  - user_sync_outbox [BARU] │
                     │  - sso:sync (push → pull)  │
                     │  - conflict state & retry  │
                     └────────────────────────────┘
```

### 4.3 Keputusan desain utama

| # | Keputusan | Alternatif yang ditolak | Alasan |
|---|---|---|---|
| D-01 | Signing key tetap berupa file di `storage/` (format Passport), metadata & riwayat di tabel `signing_keys`; private key tidak pernah masuk DB | Simpan private key terenkripsi di DB | Paling kompatibel dengan Passport 13 (single key path file). Tidak perlu binding container khusus. Cukup untuk deployment single-server saat ini. |
| D-02 | Rotasi = generate key baru, ganti file aktif secara atomik, key lama berstatus `retired`; pencabutan key aktif = emergency disable + revoke semua token OAuth | Multi-key overlap untuk zero-downtime | Passport 13 hanya membaca satu pasang key; multi-key butuh custom ResourceServer. Dicatat sebagai backlog P3. |
| D-03 | Satu tabel `audit_logs` untuk audit global dan riwayat user | Tabel `user_change_histories` terpisah | Menghindari penulisan ganda & data tidak konsisten; query riwayat user difilter via index `(subject_type, subject_id, created_at)`. |
| D-04 | Pencatatan audit di service layer + model observer, bukan package eksternal | `spatie/laravel-activitylog` | Kebutuhan spesifik (old/new values, source, actor client, sanitasi) dan menghindari dependency baru. |
| D-05 | Sinkronisasi **client-initiated** (client menjalankan `sso:sync`: push outbox lalu pull perubahan) | Webhook real-time dari SSO ke client | Tidak perlu mengekspos endpoint publik baru di setiap client, tahan terhadap client offline, lebih sederhana. Webhook dicatat backlog P3. |
| D-06 | Identitas global = `users.id` SSO (diekspos sebagai `sso_id`), identitas bisnis = NIK unik | Email/username sebagai key | Email/username dapat berubah; NIK sudah dipakai client untuk pencocokan login dan lebih stabil. |
| D-07 | Konkurensi memakai `sync_version` + optimistic locking + three-way merge per field; konflik nyata masuk antrean `sync_conflicts` | Last-write-wins berbasis timestamp | LWW berpotensi menimpa perubahan penting secara diam-diam. Merge per field menyelesaikan mayoritas kasus otomatis; konflik tersisa diputuskan admin. |
| D-08 | Penghapusan user di SSO dan client memakai soft delete (tombstone), bukan hard delete | Hard delete | Penghapusan dapat disinkronkan; riwayat/audit tetap punya referensi. |
| D-09 | Autentikasi Sync API memakai OAuth2 `client_credentials` token milik client + pengaturan izin per client (`sync_enabled`, `can_create_users`, `can_update_users`, `can_delete_users`) | API key statis / secret di query string | Standar Passport yang sudah terpasang, token dapat dicabut, tidak ada secret di URL. |
| D-10 | Password dan secret tidak pernah disinkronkan/dicatat | Ikut sinkron hash password | Client sudah membuat password random untuk user SSO; menghindari kebocoran dan konflik hashing. |

### 4.4 Rancangan Fokus 1 — Generate & Manajemen Key

#### 4.4.1 Lifecycle key

```
          generate (bila belum ada)
   ┌──────────────────────────────────► [active]
   │                                     │  rotate (key baru, key lama jadi retired)
   │                                     ├──────────────────────────► [retired]
   │                                     │                               │ revoke (metadata)
   │                                     │                               ▼
   │                                     │                           [revoked]
   │  generate baru                      │  revoke darurat (hapus file key, revoke semua token)
   │◄────────────────────────────────────┴──────────────────────────► [revoked] (key aktif)
   (state tanpa key aktif → endpoint OAuth mengembalikan 503)
```

#### 4.4.2 Kemampuan dashboard

| Aksi | Perilaku | Pengaman |
|---|---|---|
| **Lihat** | Status key aktif (atau peringatan "belum ada key"), fingerprint SHA-256 public key, algoritma (`RS256`), panjang key, dibuat oleh/kapan, jumlah access token & refresh token aktif yang terdampak, tabel riwayat key (metadata). Public key (PEM) dapat disalin/diunduh. **Private key tidak pernah ditampilkan** | Permission `manage_keys` |
| **Buat (Generate)** | Hanya tersedia bila belum ada key aktif. Membuat RSA 4096-bit (default; opsi minimal 2048), menulis `oauth-private.key` (0600) & `oauth-public.key` (0660) secara atomik, verifikasi pasangan key, simpan metadata `active` | Konfirmasi `current_password`; CSRF; audit |
| **Perbarui (Rotasi)** | Generate pasangan baru → tulis ke file sementara → verifikasi → ganti file aktif secara atomik → key lama `retired`, key baru `active`; tandai access token & auth code lama revoked (refresh token tetap dapat menukar token baru selama berlaku). Menampilkan peringatan dampak sebelum eksekusi | Konfirmasi `current_password` + ketik konfirmasi; lock untuk mencegah rotasi ganda; audit |
| **Cabut** | (a) Key `retired`: status jadi `revoked` + alasan (tidak ada file). (b) Key `active` (darurat): hapus/zeroize file key, revoke seluruh access token, refresh token, auth code, status `revoked`, SSO token signing nonaktif sampai key baru dibuat | Konfirmasi `current_password` + ketik `CABUT`; alasan wajib; audit |

#### 4.4.3 Detail teknis

- **Service**: `App\Services\SigningKeyService` + `KeyStore` (abstraksi path file agar mudah dites dengan direktori temporer).
- **Pembuatan key**: gunakan `phpseclib3\Crypt\RSA::createKey($bits)` (pola sama dengan `KeysCommand` Passport), bukan memanggil artisan dari web.
- **Atomic write**: tulis `*.key.tmp` → verifikasi public key cocok dengan private key (sign/verify challenge) → `rename()` ke path final; bila salah satu langkah gagal, key lama tidak berubah. Gunakan lock (`Cache::lock`) untuk mencegah operasi bersamaan.
- **Adopsi key CLI yang sudah ada**: saat halaman key dibuka atau via command `sso:keys:sync`, bila file key ada tetapi belum ada record aktif → hitung fingerprint, simpan record `source=cli`, `created_by=null`. Ini menjaga kompatibilitas instalasi yang sudah menjalankan `passport:keys`.
- **Metadata sensitif**: fingerprint dihitung dari public key (DER/PEM ternormalisasi, SHA-256). `kid` = ULID; tidak ada material privat di DB/log/audit.
- **Key tidak tersedia**: bila tidak ada key aktif, request ke `/oauth/authorize` dan `/oauth/token` ditangani dengan respons jelas (HTTP 503 + pesan `signing_key_unavailable`, bukan stack trace). Halaman dashboard web tetap berjalan karena memakai session guard, bukan Passport key.
- **Dampak rotasi**: access token lama tidak lagi valid (client akan mendapat 401 saat memanggil `/api/user`, lalu diarahkan login ulang atau memakai refresh token); refresh token tetap berlaku dan menghasilkan access token yang ditandatangani key baru. Karena itu rotasi dicatat sebagai perubahan berdampak operasional di audit log.
- **Batasan**: penyimpanan file bersifat lokal server. Untuk multi-node, file harus berada di shared storage atau ditingkatkan ke backend KMS/Vault (backlog P3). Backup `oauth-private.key` + DB harus ada; kehilangan private key membuat semua token tidak valid (dokumentasikan di runbook).

### 4.5 Rancangan Fokus 2 — Audit Log dan Riwayat Perubahan User

#### 4.5.1 Konsep

- Tabel **`audit_logs`** bersifat append-only (model melarang `update`/`delete`; tidak ada route hapus).
- **Audit Log global** = seluruh event.
- **Riwayat Perubahan User** = tampilan audit log dengan filter `subject_type = 'user'` dan event perubahan data user (`user.created`, `user.updated`, `user.deleted`, `user.restored`, `user.conflict_resolved`), dikelompokkan per user. Tidak ada tabel riwayat terpisah → satu kali tulis, konsisten.
- Setiap record menyimpan: pelaku (`actor_type`, `actor_id`, `actor_label`), aksi (`event`, `category`, `description`), waktu (`created_at`), subjek (`subject_type`, `subject_id`), detail perubahan (`old_values`, `new_values`, `changed_fields`), konteks (`source`, `client_id`, `ip_address`, `user_agent`, `metadata`).

#### 4.5.2 Matriks pencatatan event

| Kategori | Event | Data detail utama | Sumber |
|---|---|---|---|
| `auth` | `auth.login.succeeded`, `auth.login.failed`, `auth.logout`, `auth.register`, `auth.api.login.succeeded`, `auth.api.login.failed` | identifier yang dicoba (bukan password), IP, user agent, alasan gagal | web/api |
| `auth` / `oauth` | `oauth.token.issued`, `oauth.token.refreshed`, `oauth.token.revoked` (via event Passport `AccessTokenCreated`, `RefreshTokenCreated`, `AccessTokenRevoked`) | client_id, user_id, token_id (bukan nilai token) | api |
| `user` | `user.created`, `user.updated`, `user.deleted`, `user.restored`, `user.import.completed`, `user.password_changed` | old/new per field; password hanya flag `password_changed: true` | web/api/sync/import |
| `access_control` | `role.created/updated/deleted`, `permission.created/updated/deleted` | old/new nilai + daftar permission role | web |
| `organization` | `organization_type.*`, `organization_unit.*`, `organization_unit.member_added/removed`, `organization_unit.head_changed` | old/new, user & unit terkait | web |
| `sso_client` | `sso_client.created/updated/deleted`, `sso_client.secret_rotated` (bila task P2 dikerjakan) | nama, redirect URI, daftar grant type (**tanpa secret**) | web |
| `signing_key` | `signing_key.generated`, `signing_key.rotated`, `signing_key.revoked`, `signing_key.adoption` | kid, fingerprint, panjang, status lama/baru, alasan | web/cli |
| `sync` | `sync.user.created/updated/deleted`, `sync.conflict.created`, `sync.conflict.resolved`, `sync.settings.updated` | client_id, sso_id, perubahan field, resolusi | api/web |
| `config` | perubahan konfigurasi aplikasi lain (bila nanti ada tabel settings) | old/new | web |

Catatan: aktivitas **pull** (`GET /api/sync/users`) yang rutin tidak ditulis ke audit log agar tidak membanjiri tabel; cukup memperbarui `sso_client_settings.last_seen_at`. Kegagalan push dan konflik tetap dicatat.

#### 4.5.3 Pemetaan pelaku & sumber

| Situasi | actor_type | actor_id | actor_label | source | client_id |
|---|---|---|---|---|---|
| Admin/user via web | `user` | `users.id` | nama + email (snapshot) | `web` / `import` | – |
| Via Bearer token user (`/api/*`) | `user` | `users.id` | nama | `api` | token client (jika ada) |
| Via Sync API | `client` | UUID client | nama client | `sync` | UUID client |
| Proses sistem/queue/CLI | `system` | – | nama proses | `system`/`cli` | – |
| Login gagal | `guest` atau `user` | nullable | identifier yang dicoba | `web`/`api` | – |

#### 4.5.4 Sanitasi & keamanan

- Field yang tidak boleh masuk `old_values`/`new_values`/`metadata`: `password`, `remember_token`, `secret`, access/refresh token, `Authorization` header, isi private key, `current_password`.
- Untuk perubahan password: catat event/flag saja (`changed_fields: ["password"]`, `metadata.password_changed: true`).
- Nilai `old_values`/`new_values` untuk relasi dinormalisasi (mis. `role_id` + nama role, `organization_unit_id` + nama unit) agar mudah dibaca di UI.
- Ukuran nilai dipotong/dibatasi (mis. maks 2000 karakter per field) untuk mencegah log bloating.
- Akses baca: permission `view_audit_logs` (global) dan `view_user_history` (per user). Tidak ada akses tulis/hapus dari UI.

#### 4.5.5 Implementasi pencatatan

- `AuditLogger` service: `log(event, category, description, subject, old, new, metadata, actor, source)`; helper `fromRequest()` mengambil IP/user agent/request id.
- **Model observer** pada `User` (dan model konfigurasi) untuk menghitung diff otomatis (`getOriginal()` vs `getChanges()`), termasuk saat update dari import/sync.
- **Controller/service hooks** untuk aksi non-CRUD (login, logout, token, key, resolusi konflik, perubahan settings).
- **Konteks sinkronisasi**: saat perubahan diterapkan dari Sync API atau saat client menerapkan pull, set konteks actor/source agar tercatat benar dan tidak memicu outbox (khusus client).
- Penulisan audit untuk aksi admin dilakukan dalam transaksi yang sama dengan perubahan datanya (rollback bersama bila gagal); untuk login gagal ditulis langsung setelah percobaan gagal.
- Retensi: default simpan ≥ 12 bulan; command pembersihan opsional (`audit:prune`) masuk backlog P3.

#### 4.5.6 UI Riwayat Perubahan User

- Tombol **"Riwayat"** di daftar user (kolom Aksi) dan halaman edit user → route `users.history` (`GET /users/{user}/history`, dengan `withTrashed()` agar user terhapus tetap bisa dilihat).
- Halaman berisi: header identitas user (nama, NIK, username, status), filter (rentang tanggal, event, sumber), timeline/kartu atau tabel: waktu, pelaku, sumber (badge Web/API/Sync/Import/System), ringkasan, diff **sebelum → sesudah** per field (komponen Blade reusable `x-audit-diff`).
- Event `user.created` menampilkan nilai awal; `user.deleted` menampilkan status terhapus dan token yang dicabut.

### 4.6 Rancangan Fokus 3 — Sinkronisasi Data User Dua Arah

#### 4.6.1 Topologi & semantik

- SSO adalah **hub** dengan salinan master data identitas dan nomor versi per user (`sync_version`).
- Setiap client adalah **node** dengan salinan lokal user yang terhubung (`sso_id`).
- Sinkronisasi bersifat **eventual consistency**: client menjalankan command terjadwal `sso:sync` (via Laravel scheduler, mis. setiap 1–5 menit) dan bisa dipicu manual oleh admin client. Urutan satu siklus:
  1. **Push** perubahan lokal yang tertunda di `user_sync_outbox` (create/update/delete) ke SSO.
  2. **Pull** perubahan dari SSO sejak cursor terakhir (termasuk tombstone) dan terapkan ke user lokal.
  3. Pull juga dipakai untuk membawa hasil resolusi konflik ke client.
- Saat login SSO (callback), data user tetap diambil langsung dari `/api/user` dan diterapkan lewat applier yang sama; ini menjamin user yang baru login selalu mutakhir meski scheduler belum berjalan.
- Client lama yang belum mendukung sinkronisasi tidak terpengaruh karena fitur sync **opt-in per client** (`sync_enabled = false` default).

#### 4.6.2 Identitas, field, dan kepemilikan data

| Aspek | Ketentuan |
|---|---|
| ID global | `sso_id` = `users.id` di SSO; disimpan di client pada kolom `sso_id` (unique, nullable untuk user lokal murni) |
| Kunci bisnis | `nik` unik di SSO (setelah pembersihan data); dipakai untuk mencocokkan user lama saat first sync / login |
| Field tersinkron | `name`, `nik`, `username`, `email`, `role` (nama slug + display_name), `organization_unit` (id, code, name, type), `sync_version`, `updated_at`, `deleted_at` |
| Tidak disinkronkan | `password` (client membuat password random), token/session, field lokal khusus client (profil tambahan, hak akses lokal, preferensi) |
| Role & unit | Client memetakan `role.name` dan `organization_unit.code` ke data lokalnya; jika mapping tidak dikenal → gunakan fallback role default dan catat warning (tidak menggagalkan sync) |
| User lokal murni | User yang dibuat lokal di client dan tidak pernah di-enroll tidak disentuh sinkronisasi. Admin dapat meng-enroll dengan membuat outbox create untuk user tersebut |

#### 4.6.3 Autentikasi & hak akses

- **Client → SSO**: OAuth2 `client_credentials` grant melalui `POST /oauth/token` (client_id + client_secret yang sudah dimiliki client). Token Bearer dipakai ke `/api/sync/*`.
- Prasyarat: client confidential, `sync_enabled = true`, dan `client_credentials` ada di `grant_types` pada record `oauth_clients`. Menonaktifkan sync menghapus grant `client_credentials` (grant lain dipertahankan) dan middleware langsung menolak token sync yang masih beredar.
- Middleware khusus `AuthenticateSyncClient` memvalidasi Bearer token (ResourceServer Passport; referensi kelas `EnsureClientIsResourceOwner`), memastikan token adalah token client (bukan token user), client masih aktif, sync aktif, lalu memuat `sso_client_settings`.
- **Izin per client** (diatur admin di dashboard):
  - `sync_enabled` → boleh pull (baca).
  - `can_create_users`, `can_update_users`, `can_delete_users` → izin push sesuai operasi.
  - Request tanpa izin → HTTP 403 `sync_forbidden`.
- **Hak akses di sisi client**: CRUD lokal tetap mengikuti RBAC client masing-masing (mis. `manage_users`); scheduler memakai kredensial client dari `.env` client.
- **Hak akses di sisi SSO**: admin dengan `manage_sync` mengatur settings & menyelesaikan konflik; perubahan dari client tunduk pada validasi yang sama dengan perubahan admin (unik NIK/username/email, role & unit valid).
- Rate limit: mis. 60 request/menit per client untuk endpoint sync (konfigurasi `throttle`).

#### 4.6.4 Versi, optimistic locking, dan three-way merge

Setiap user SSO memiliki `sync_version` (bigint, mulai 1) yang **naik setiap perubahan field tersinkron** (create/update/delete/restore, termasuk perubahan dari web, import, API, dan sync). Client menyimpan `sso_sync_version` terakhir yang berhasil diterapkannya.

**Push update** dari client:

```json
PATCH /api/sync/users/12
Idempotency-Key: 0d5c2c7e-...
{
  "base_version": 7,
  "base": {
    "name": "Ahmad Rizki",
    "email": "ahmad@example.com"
  },
  "changes": {
    "name": "Ahmad Rizki Saputra",
    "email": "ahmad.rizki@example.com"
  }
}
```

Algoritma di server (dalam satu transaksi):

1. Cari user (`sso_id`), termasuk yang soft-deleted. Bila sudah terhapus → konflik (delete vs update) atau error terstruktur.
2. Bandingkan `base_version` dengan `sync_version` user saat ini:
   - **Sama** → terapkan seluruh `changes` (validasi unik/role/unit), `sync_version++`, simpan operasi idempotent, catat audit + riwayat user (`source=sync`, actor=client), kembalikan snapshot user terbaru.
   - **Lebih kecil** → lakukan *three-way merge per field*:
     - Untuk setiap field di `changes`: bila nilai baru sudah sama dengan nilai server → tidak ada perubahan; bila nilai server sama dengan `base[field]` → client satu-satunya yang mengubah, aman diterapkan; selain itu → **konflik field**.
     - Bila tidak ada konflik field → terapkan perubahan yang aman, `sync_version++`, kembalikan 200.
     - Bila ada konflik → **tidak ada perubahan yang diterapkan** (atomik); buat record `sync_conflicts` berisi `client_values` (seluruh `changes`), `server_values` (snapshot field terkait), `base_values`, `conflicting_fields`, `base_version`, `server_version`; kembalikan **409** dengan detail konflik.
   - **Lebih besar dari versi server** → 422 `invalid_base_version`.
3. Semua perubahan dari client dicatat di audit log & riwayat user (old/new, actor client, source `sync`).

**Resolusi konflik** di dashboard SSO (`manage_sync`):

| Pilihan admin | Efek |
|---|---|
| **Gunakan Data SSO** (`use_server`) | Perubahan client dibuang; kondisi server dipertahankan dan `sync_version` dinaikkan + `updated_at` diperbarui (re-assert) agar semua client menarik snapshot server dan menghapus perubahan lokal yang kalah |
| **Gunakan Data Client** (`use_client`) | Seluruh `client_values` diterapkan di atas kondisi server saat ini (validasi ulang unik/role/unit), `sync_version++`. Bila konflik adalah update vs delete, user di-restore dengan nilai client |

Kedua resolusi selalu menaikkan `sync_version` sehingga client tahu konflik selesai saat pull melihat `sync_version` lebih besar dari `server_version` yang tercatat pada konflik.

**Push create**:

- Validasi payload (name, username, email wajib; nik opsional tapi disarankan; role & organization_unit opsional).
- Deteksi identitas ganda: bila NIK (atau username/email) sudah dipakai user lain (termasuk yang terhapus) → **409 `identity_exists`** dengan `existing_sso_id`. Client tidak otomatis menimpa; admin client dapat menautkan/mengirim update dengan `base_version` yang benar.
- Bila sukses → 201 + snapshot user (termasuk `sso_id`, `sync_version=1`). Client menyimpan `sso_id` & versi.

**Push delete**:

- Wajib `base_version`; bila sama dengan `sync_version` → soft delete, revoke token OAuth user, `sync_version++`, kembalikan tombstone. Bila lebih kecil → 409 konflik (delete vs update). Bila sudah terhapus → 200 idempotent dengan tombstone.

**Pull** (`GET /api/sync/users`):

- Cursor `(updated_at, id)` opaque; urut naik; `limit` default 200, maks 500.
- Mengembalikan snapshot terbaru per user (bukan seluruh riwayat), termasuk user terhapus sebagai tombstone (`deleted_at` terisi).
- **Overlap window** 60 detik + `id` cursor digunakan untuk menghindari kehilangan update pada presisi timestamp; delivery bersifat *at-least-once* dan client wajib menerapkan secara idempotent: terapkan hanya bila `sso_id` belum ada atau `sync_version` masuk > `sso_sync_version` lokal.
- Respons menyertakan `next_cursor`, `has_more`, `server_time`.

#### 4.6.5 Penanganan konflik di sisi client

- Outbox menyimpan `base_version`, `base_values` (nilai field yang diubah saat terakhir sinkron), `changes`, `status`, `attempts`, `next_retry_at`, `idempotency_key`, dan metadata konflik (`conflict_id`, `conflict_server_version`).
- Saat pull membawa perubahan remote untuk user yang **masih punya outbox pending**: jangan menimpa field lokal yang belum terkirim. Simpan snapshot remote sebagai `remote_shadow` (versi + nilai) pada outbox; lokal tetap memegang perubahan user. Upaya push berikutnya tetap memakai `base_version` & `base` **asli** sehingga server dapat mendeteksi konflik same-field dan melakukan merge untuk field yang berbeda. (Rebase base tanpa merge akan menghilangkan perubahan remote — dihindari.)
- Saat push menerima **409**: outbox item → status `conflict`, simpan `conflict_id` + `server_version`; tidak di-retry otomatis. Item kembali selesai ketika pull berikutnya membawa snapshot dengan `sync_version > conflict_server_version` (hasil resolusi admin selalu menaikkan versi). Snapshot tersebut diterapkan dan menimpa nilai lokal yang kalah.
- Saat pull tanpa outbox pending: terapkan langsung snapshot (termasuk restore/tombstone) dan perbarui `sso_sync_version`, `sso_synced_at`.
- User lokal yang belum punya `sso_id` dicocokkan dengan NIK saat pull; bila bentrok dengan user lokal lain (username/email), jangan timpa — catat kegagalan sinkronisasi di log client untuk ditindaklanjuti admin.

#### 4.6.6 Kegagalan, retry, dan idempotency

| Sisi | Mekanisme |
|---|---|
| Client | Tabel `user_sync_outbox` ditulis dalam transaksi yang sama dengan perubahan user lokal (observer; ditekan saat menerapkan perubahan dari pull). Command `sso:sync` memproses outbox berurutan lalu pull. Setiap item membawa `Idempotency-Key` (UUID) yang tetap untuk retry item yang sama. |
| Retry client | Error jaringan/timeout, HTTP 5xx, 429 → retry dengan exponential backoff + jitter (mis. 1m, 5m, 15m, 1h, 6h; maks 10 percobaan) lalu status `failed` + pesan jelas di log/CLI. HTTP 401 → ambil token client baru lalu retry (tidak menambah hitungan signifikan). HTTP 409 → `conflict` (menunggu resolusi admin SSO, tidak retry). HTTP 403/422/409 `identity_exists` → `failed` non-retryable, perlu tindakan admin client. |
| Server SSO | Tabel `sync_operations` menyimpan `(client_id, idempotency_key)` unik, hash request, status, HTTP code, dan body respons. Retry dengan key & payload sama mengembalikan respons tersimpan tanpa menerapkan perubahan dua kali; key sama dengan payload berbeda → 422 `idempotency_key_reused`. Operasi yang sudah diproses disimpan minimal selama masa retry client (mis. 30 hari, dapat di-prune). |
| Multi-client | Setiap client punya cursor, token, izin, dan outbox sendiri. Perubahan dari client A yang mengubah SSO menaikkan `sync_version`; client B menerimanya pada pull berikutnya. Bila client B juga mengubah field sama berdasarkan versi lama → terdeteksi sebagai konflik oleh optimistic locking. |
| Observabilitas | Dashboard SSO menampilkan `last_seen_at`, konflik terbuka, dan riwayat operasi push terbaru per client. `sync_conflicts` + `sync_operations` + audit log menjadi sumber investigasi. |

#### 4.6.7 Ketentuan integrasi client (ringkas)

1. Tambah kolom user: `sso_id` (nullable, unique, index), `sso_sync_version` (nullable), `sso_synced_at` (nullable), dan `deleted_at` bila belum ada (SoftDeletes).
2. Tambah tabel `user_sync_outbox` dan `user_sync_cursors`.
3. Konfigurasi `.env` client: `SSO_BASE_URL`, `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET` (yang sudah ada), ditambah `SSO_SYNC_ENABLED=false` (default aman).
4. Daftarkan observer yang membuat outbox saat field tersinkron berubah secara lokal (kecuali saat flag `SyncApplyingRemote` aktif).
5. Implementasi `UserSyncApplier` (menerapkan snapshot/tombstone) dan command `sso:sync` (push → pull → apply → update cursor); daftarkan ke scheduler.
6. Login callback SSO memakai lookup `sso_id` → fallback NIK, lalu menerapkan data via applier yang sama (bukan `updateOrCreate` buta).
7. Panduan lengkap beserta template kode akan ditulis pada task `SYNC-01`/`SYNC-08`.

> **Catatan implementasi (18 Desember 2026):** rancangan di atas adalah target jangka
> panjang (push + pull dua arah). Implementasi yang dipakai saat ini di kit client
> (`docs/client-sync-kit/`) dan di PUM sengaja dibuat lebih sederhana: **Transactional
> Outbox satu arah (push saja)** dengan tabel bernama `sso_sync_outbox` (bukan
> `user_sync_outbox`), trait `App\Traits\SyncsSsoUser`, `App\Services\SsoSyncService`,
> dan Artisan Command `sso:sync` (`--limit`, `--status`). Tidak ada pull otomatis dan
> tidak ada tabel cursor. Kontrak Sync API di server SSO (termasuk `GET /api/sync/users`)
> tetap tersedia penuh bila nanti pull dibutuhkan.

---

## 5. Rancangan Database

Semua perubahan bersifat aditif dan menggunakan migration Laravel baru. Tipe `json` dipakai agar portabel (di PostgreSQL menjadi `jsonb`).

### 5.1 Tabel baru: `signing_keys`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigIncrements | PK |
| `kid` | string(64) unique | Key ID publik (ULID) |
| `type` | string(30) default `oauth_rsa` | Jenis key |
| `status` | string(20) index | `active`, `retired`, `revoked` |
| `algorithm` | string(10) default `RS256` | Algoritma tanda tangan |
| `key_length` | unsignedSmallInteger | 2048/3072/4096 |
| `public_key` | text | PEM public key (aman ditampilkan) |
| `public_key_fingerprint` | string(64) index | SHA-256 public key |
| `source` | string(20) | `dashboard`, `cli`, `sync` |
| `created_by` | foreignId nullable → `users.id` nullOnDelete | Pelaku generate |
| `activated_at` | timestamp nullable | |
| `retired_at` | timestamp nullable | |
| `revoked_at` | timestamp nullable | |
| `revoked_by` | foreignId nullable → `users.id` nullOnDelete | |
| `revoke_reason` | string(255) nullable | |
| `created_at`, `updated_at` | timestamps | |

- Hanya boleh ada satu baris `status = 'active'`; dijaga di service dalam transaksi + partial unique index PostgreSQL (`WHERE status = 'active'`).
- **Private key tidak disimpan di DB**; hanya file `storage/oauth-private.key`.
- Penghapusan baris tidak disediakan (riwayat key dipertahankan).

### 5.2 Tabel baru: `audit_logs`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigIncrements | PK |
| `event` | string(100) index | mis. `user.updated`, `auth.login.failed`, `signing_key.rotated` |
| `category` | string(50) index | `auth`, `user`, `access_control`, `organization`, `sso_client`, `signing_key`, `sync`, `config` |
| `actor_type` | string(20) | `user`, `client`, `system`, `guest` |
| `actor_id` | string(64) nullable | ID user (string agar bisa menampung UUID client) |
| `actor_label` | string(255) nullable | Snapshot nama/email/client |
| `client_id` | string(36) nullable index | OAuth client UUID bila aktivitas via client/API |
| `subject_type` | string(50) nullable | `user`, `role`, `permission`, `organization_unit`, `sso_client`, `signing_key`, `sync_conflict`, `sso_client_setting` |
| `subject_id` | string(64) nullable | ID subjek |
| `description` | string(500) | Ringkasan human-readable |
| `old_values` | json nullable | Nilai sebelum perubahan |
| `new_values` | json nullable | Nilai sesudah perubahan |
| `changed_fields` | json nullable | Daftar nama field yang berubah |
| `metadata` | json nullable | `{ip, user_agent, request_id, reason, password_changed, ...}` |
| `source` | string(20) index | `web`, `api`, `sync`, `import`, `cli`, `system` |
| `ip_address` | string(45) nullable | |
| `user_agent` | text nullable | |
| `created_at` | timestamp index | Tanpa `updated_at` (immutable) |

Index tambahan:

- `(subject_type, subject_id, created_at)` → riwayat per user/entitas.
- `(category, created_at)`, `(event, created_at)`, `(actor_type, actor_id, created_at)`, `(source, created_at)`.

Catatan: tidak ada tabel `user_change_histories` terpisah (lihat keputusan D-03).

### 5.3 Perubahan tabel `users`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `sync_version` | unsignedBigInteger default 1 | Dinaikkan setiap perubahan field tersinkron; dipakai untuk optimistic locking & idempotent apply |
| `deleted_at` | timestamp nullable (SoftDeletes) | Tombstone sinkronisasi |
| index `nik` | unique | Setelah normalisasi data (NIK kosong → NULL; duplikat diselesaikan) |
| index `(updated_at, id)` | index | Mempercepat query pull inkremental |

- Model `User` memakai `SoftDeletes`; `UserController::destroy` tetap melarang hapus akun sendiri, kini melakukan soft delete + revoke token user.
- Aturan validasi unik (`email`, `username`, `nik`) tetap menghitung baris terhapus sampai di-purge → disengaja agar identitas bekas user terhapus tidak dibajak; dokumentasikan.
- Pembengkakan `sync_version` dipusatkan di `UserSyncService`/observer agar semua jalur (form, import, org member, API, sync) tercakup.

### 5.4 Tabel baru: `sso_client_settings`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `client_id` | string(36) PK, FK → `oauth_clients.id` cascadeOnDelete | Relasi 1–1 ke client Passport |
| `sync_enabled` | boolean default false | Izinkan pull/sync (dan jadi syarat push) |
| `can_create_users` | boolean default false | Izin push create |
| `can_update_users` | boolean default false | Izin push update |
| `can_delete_users` | boolean default false | Izin push delete |
| `last_seen_at` | timestamp nullable | Diperbarui setiap request sync sukses |
| `updated_by` | foreignId nullable → `users.id` nullOnDelete | Admin terakhir yang mengubah |
| `created_at`, `updated_at` | timestamps | |

- Client tanpa baris settings dianggap sync nonaktif.
- Kolom `oauth_clients.grant_types` (sudah ada) diubah oleh service saat sync diaktifkan/dinonaktifkan.

### 5.5 Tabel baru: `sync_operations`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigIncrements | PK |
| `client_id` | string(36) index | OAuth client UUID |
| `idempotency_key` | string(64) | Dari header `Idempotency-Key` |
| `operation` | string(20) | `create`, `update`, `delete` |
| `user_id` | unsignedBigInteger nullable index | User SSO terkait (tanpa FK agar riwayat tetap ada bila user di-purge) |
| `request_hash` | string(64) | SHA-256 payload + target; deteksi reuse key dengan payload berbeda |
| `status` | string(20) | `succeeded`, `conflict`, `failed` |
| `http_status` | unsignedSmallInteger | |
| `response_body` | json nullable | Untuk replay respons identik |
| `created_at` | timestamp index | Dapat di-prune setelah masa retensi idempotency |

Constraint: `unique(client_id, idempotency_key)`.

### 5.6 Tabel baru: `sync_conflicts`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigIncrements | PK |
| `client_id` | string(36) index | Client asal perubahan |
| `user_id` | unsignedBigInteger nullable index → `users.id` nullOnDelete | User SSO |
| `operation` | string(20) | `create`, `update`, `delete` |
| `idempotency_key` | string(64) nullable | Operasi asal |
| `base_version` | unsignedBigInteger nullable | Versi dasar dari client |
| `server_version` | unsignedBigInteger | `sync_version` server saat konflik dibuat |
| `conflicting_fields` | json | Field yang bentrok (kosong untuk konflik identitas/delete) |
| `base_values` | json nullable | Nilai dasar client untuk field terkait |
| `client_values` | json | Seluruh usulan perubahan client |
| `server_values` | json | Snapshot nilai server saat konflik |
| `status` | string(20) index | `open`, `resolved_server`, `resolved_client`, `ignored` |
| `resolution_note` | string(500) nullable | |
| `resolved_by` | foreignId nullable → `users.id` nullOnDelete | |
| `resolved_at` | timestamp nullable | |
| `created_at`, `updated_at` | timestamps | |

Index: `(client_id, status)`, `(user_id, status)`.

### 5.7 Skema tambahan sisi client (referensi untuk task SYNC-08)

| Tabel / kolom | Keterangan |
|---|---|
| `users.sso_id` | unsignedBigInteger nullable, unique, index |
| `users.sso_sync_version` | unsignedBigInteger nullable |
| `users.sso_synced_at` | timestamp nullable |
| `users.deleted_at` | timestamp nullable (SoftDeletes), bila belum ada |
| `user_sync_outbox` | `id`, `operation` (`create/update/delete`), `local_user_id`, `sso_id` nullable, `payload` json, `base_version` nullable, `base_values` json nullable, `remote_shadow` json nullable, `idempotency_key` uuid unique, `status` (`pending/processing/conflict/failed/done`), `attempts`, `next_retry_at` nullable, `conflict_id` nullable, `conflict_server_version` nullable, `last_error` text nullable, `last_status_code` nullable, `timestamps`; index `(status, next_retry_at)` |
| `user_sync_cursors` | key-value/1 baris: `last_pulled_at`, `last_pulled_id`, `last_pull_success_at`, `last_push_success_at`, `last_error`, `updated_at` |

### 5.8 Urutan migration & pembersihan data

1. `DATA-01`: bersihkan data sebelum constraint: NIK kosong → `NULL`, NIK duplikat ditangani (manual/merge), pastikan email/username tidak null, user tanpa role ditangani.
2. Migration audit (`audit_logs`), signing key (`signing_keys`), perubahan `users` (sync_version, deleted_at, unique NIK, index), lalu tabel sync (`sso_client_settings`, `sync_operations`, `sync_conflicts`).
3. Semua migration dapat di-rollback (`down()`); data audit tidak di-seed; permission baru di-seed lewat seeder idempotent (`firstOrCreate` + attach ke role admin).

---

## 6. Rancangan API

### 6.1 Endpoint yang sudah ada (dipertahankan)

| Method | Endpoint | Status | Perubahan |
|---|---|---|---|
| `POST` | `/oauth/token` | Tetap | Ditambah rate limit/log; error 503 bila key tidak aktif |
| `GET` | `/oauth/authorize` | Tetap | Perilaku sama; 503 bila key tidak aktif |
| `POST` | `/api/login` | Tetap (deprecated bertahap) | Tambah rate limit, audit sukses/gagal |
| `GET` | `/api/user` | Tetap, **aditif** | Field `sync_version`, `updated_at` ditambahkan di dalam `data`; field lama tidak diubah |

### 6.2 Route web baru (session, CSRF, permission)

| Method | Path | Name | Middleware | Fungsi |
|---|---|---|---|---|
| `GET` | `/sso/keys` | `sso.keys.index` | `auth`, `permission:manage_keys` | Status key aktif, metadata, riwayat, public key, jumlah token terdampak |
| `POST` | `/sso/keys/generate` | `sso.keys.generate` | `+ current_password` | Generate key pertama (hanya bila belum ada key aktif) |
| `POST` | `/sso/keys/rotate` | `sso.keys.rotate` | `+ current_password` + konfirmasi | Rotasi key aktif |
| `POST` | `/sso/keys/{signingKey}/revoke` | `sso.keys.revoke` | `+ current_password` + alasan | Cabut key retired/revoked atau emergency revoke key aktif |
| `GET` | `/sso/keys/{signingKey}/public` | `sso.keys.public` | `permission:manage_keys` | Unduh/lihat public key (aman) |
| `GET` | `/audit-logs` | `audit-logs.index` | `auth`, `permission:view_audit_logs` | Daftar audit + filter (q, category, event, actor, source, date_from, date_to, subject) |
| `GET` | `/audit-logs/{auditLog}` | `audit-logs.show` | `permission:view_audit_logs` | Detail event + diff |
| `GET` | `/users/{user}/history` | `users.history` | `permission:view_user_history` | Riwayat perubahan user (mendukung user terhapus) |
| `GET` | `/sso/sync/clients` | `sso.sync.clients.index` | `permission:manage_sync` | Daftar client + status sync, last seen, jumlah konflik terbuka |
| `PUT` | `/sso/sync/clients/{client}` | `sso.sync.clients.update` | `permission:manage_sync` | Simpan `sync_enabled`, `can_create_users`, `can_update_users`, `can_delete_users` |
| `GET` | `/sso/sync/conflicts` | `sso.sync.conflicts.index` | `permission:manage_sync` | Daftar konflik + filter status/client |
| `GET` | `/sso/sync/conflicts/{conflict}` | `sso.sync.conflicts.show` | `permission:manage_sync` | Detail konflik (perbandingan field) |
| `POST` | `/sso/sync/conflicts/{conflict}/resolve` | `sso.sync.conflicts.resolve` | `permission:manage_sync` | Resolusi `use_server` / `use_client` + catatan |
| `GET` | `/sso/sync/operations` | `sso.sync.operations.index` | `permission:manage_sync` | (Opsional) Riwayat operasi push/failed terbaru |

Catatan keamanan route web: konfirmasi password untuk aksi key divalidasi server-side dengan `Hash::check($request->current_password, auth()->user()->password)` (tidak perlu menambah alur password confirmation Breeze/Fortify), ditambah field konfirmasi teks untuk revoke.

### 6.3 Sync API (stateless, Bearer token `client_credentials`)

Prefix `/api/sync`, middleware: `AuthenticateSyncClient` + `throttle:sync-client` (mis. 60/menit per client).

#### 6.3.1 Mendapatkan token

```
POST /oauth/token
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials&client_id=<uuid>&client_secret=<secret>
```

Respons standar Passport: `{ "token_type": "Bearer", "expires_in": ..., "access_token": "..." }`.

#### 6.3.2 `GET /api/sync/users` — Pull inkremental

Query: `cursor` (opaque, opsional), `limit` (default 200, maks 500).

```json
{
  "data": [
    {
      "sso_id": 12,
      "name": "Ahmad Rizki",
      "nik": "3201234567890001",
      "username": "ahmad.rizki",
      "email": "ahmad@example.com",
      "role": { "name": "staff", "display_name": "Staff" },
      "organization_unit": { "id": 3, "code": "IT", "name": "IT", "type": "department" },
      "sync_version": 7,
      "updated_at": "2026-12-18T03:10:00Z",
      "deleted_at": null
    }
  ],
  "meta": {
    "next_cursor": "eyJ1IjoiMjAyNi0xMi0xOCAwMzoxMDowMCIsImlkIjoxMn0",
    "has_more": false,
    "server_time": "2026-12-18T03:11:00Z"
  }
}
```

- User terhapus dikirim dengan `deleted_at` terisi sebagai tombstone.
- Cursor awal (tanpa `cursor`) mengembalikan seluruh user termasuk tombstone, urut `(updated_at, id)`.

#### 6.3.3 `POST /api/sync/users` — Create

Header wajib: `Idempotency-Key: <uuid>`.

```json
{
  "name": "Siti Aminah",
  "nik": "3201234567890002",
  "username": "siti.aminah",
  "email": "siti.aminah@example.com",
  "role": "staff",
  "organization_unit": "IT"
}
```

- `201` → `{ "data": { ...snapshot user, "sso_id": 13, "sync_version": 1 } }`
- `200` → replay idempotent (respons tersimpan dikembalikan)
- `409 identity_exists` → `{ "code": "identity_exists", "existing_sso_id": 12, "field": "nik" }`
- `403 sync_forbidden`, `422 validation_failed`, `422 idempotency_key_reused`

#### 6.3.4 `PATCH /api/sync/users/{sso_id}` — Update

Header wajib: `Idempotency-Key`. Body: `base_version`, `base` (map field→nilai dasar untuk field yang diubah), `changes` (map field→nilai baru). Field yang diizinkan: `name`, `nik`, `username`, `email`, `role`, `organization_unit`. `password` ditolak 422.

- `200` → snapshot terbaru (`sync_version` naik)
- `409 conflict` → `{ "code": "conflict", "conflict_id": 45, "server_version": 8, "conflicting_fields": ["email"], "server_values": {...}, "conflict": {...} }`
- `422 invalid_base_version` (base_version > versi server), `422 validation_failed`, `409 identity_exists`, `403 sync_forbidden`

#### 6.3.5 `DELETE /api/sync/users/{sso_id}` — Delete (soft)

Header wajib: `Idempotency-Key`. Body: `base_version`, `reason` (opsional).

- `200` → `{ "data": { "sso_id": 12, "sync_version": 9, "deleted_at": "2026-12-18T04:00:00Z" } }`
- `409 conflict` (delete vs update; dicatat ke `sync_conflicts`)
- `403 sync_forbidden`, `422 invalid_base_version`

#### 6.3.6 Format error terstruktur

```json
{
  "code": "conflict",
  "message": "Data user telah berubah di server SSO.",
  "details": { "...": "..." }
}
```

Kode error baku: `unauthenticated`, `sync_disabled`, `sync_forbidden`, `validation_failed`, `identity_exists`, `invalid_base_version`, `idempotency_key_reused`, `conflict`, `not_found`, `rate_limited`, `signing_key_unavailable`.

Catatan: `GET /api/sync/conflicts/{id}` **tidak wajib** karena resolusi selalu menaikkan `sync_version` dan hasilnya diterima client lewat pull. Bila nanti dibutuhkan untuk diagnosa, dapat ditambahkan tanpa mengubah kontrak (P3).

---

## 7. Rancangan UI

Semua halaman mengikuti layout `layouts/app.blade.php` (sidebar hijau, header putih, toast, komponen `table-filter`). Menu baru hanya tampil bila user memiliki permission terkait.

### 7.1 Navigasi sidebar & dashboard

- **Pengguna & Akses** (existing): Users, Roles, Permissions, ditambah akses "Riwayat" dari tabel user.
- **SSO Clients** (existing): tetap.
- **Grup menu baru "Keamanan & Sinkronisasi"**:
  - `Signing Keys` → `sso.keys.index` (permission `manage_keys`).
  - `Audit Log` → `audit-logs.index` (permission `view_audit_logs`).
  - `Sinkronisasi User` → `sso.sync.clients.index` (permission `manage_sync`), submenu: Klien Sinkronisasi, Konflik (dengan badge jumlah konflik `open`).
- **Dashboard**: kartu aksi cepat baru (Signing Keys, Audit Log, Sinkronisasi); banner peringatan bila (a) belum ada signing key aktif dan user punya `manage_keys`, atau (b) ada konflik sinkronisasi terbuka dan user punya `manage_sync`.

### 7.2 Halaman Signing Keys (`/sso/keys`)

1. **Kartu status**:
   - Kondisi A — belum ada key: ikon peringatan, teks "Belum ada signing key aktif — login SSO tidak dapat memproses token", tombol **Generate Key** (form POST + input password saat ini).
   - Kondisi B — ada key aktif: badge `Aktif`, `kid`, fingerprint (disalin), algoritma, panjang, dibuat oleh/tanggal, jumlah access token aktif & refresh token aktif, tombol **Rotasi Key** (modal peringatan dampak + centang konfirmasi + password saat ini) dan tombol **Cabut Key** (zona bahaya, ketik `CABUT` + alasan + password).
2. **Public key**: panel collapsible menampilkan PEM + tombol salin/unduh.
3. **Riwayat key**: tabel (kid, fingerprint singkat, status badge, panjang, sumber, dibuat, dirotasi/dicabut, oleh, alasan, aksi cabut untuk key `retired`).
4. Setelah generate/rotate sukses: toast sukses + halaman menampilkan key aktif baru. Kegagalan menulis file menampilkan pesan error tanpa mengubah key lama.

### 7.3 Halaman Audit Log (`/audit-logs`)

- Filter: pencarian teks (`description`, `actor_label`, `subject_id`), kategori, event, sumber, aktor, rentang tanggal (gaya `table-filter`).
- Tabel: Waktu, Pelaku, Aktivitas (event + badge kategori), Subjek, Deskripsi, Sumber, IP. Pagination 20–25 baris.
- Halaman detail (`/audit-logs/{id}`): kartu ringkasan (waktu, pelaku, event, subjek, IP/user agent, metadata) dan tabel diff per field: **Field | Sebelum | Sesudah**; nilai kosong ditandai `—`; tombol kembali. Bila subjek user dan user punya `view_user_history` → tautan ke riwayat user.

### 7.4 Halaman Riwayat User (`/users/{user}/history`)

- Header: identitas user (nama, NIK, username, email, role, unit, badge status Aktif/Terhapus), tombol kembali ke daftar user.
- Filter: rentang tanggal, event, sumber.
- Timeline vertikal/kartu per perubahan: waktu, pelaku + badge sumber, ringkasan event, tabel diff `sebelum → sesudah` (field sensitif ditampilkan sebagai "•••• (diubah)"), catatan metadata (mis. alasan, client sinkronisasi).
- Tautan "Riwayat" ditambahkan di kolom Aksi tabel Users dan di halaman edit user.

### 7.5 Halaman Sinkronisasi User

1. **Klien Sinkronisasi** (`/sso/sync/clients`):
   - Ringkasan status per client: nama, badge `Aktif`/`Nonaktif`, badge izin (`Baca`, `Buat`, `Ubah`, `Hapus`), terakhir terlihat (`last_seen_at`), jumlah konflik terbuka (tautan ke filter konflik), aksi **Atur**.
   - Form atur (modal/halaman): toggle `sync_enabled`, checkbox `can_create_users`, `can_update_users`, `can_delete_users`, catatan bahwa mengaktifkan akan menambahkan grant `client_credentials` pada client; simpan → validasi + audit. Bila client non-confidential → tampilkan error bahwa sync butuh client confidential.
   - Tautan "Panduan Sinkronisasi" (dokumen panduan dari SYNC-01).
2. **Konflik** (`/sso/sync/conflicts`): filter status (`open`, `resolved_server`, `resolved_client`) & client; tabel: Waktu, Client, User (tautan riwayat), Operasi, Field bentrok, Status.
3. **Detail konflik** (`/sso/sync/conflicts/{id}`): identitas client & user, versi dasar/server, tabel perbandingan per field: **Field | Nilai Dasar (Client) | Nilai Server Saat Ini | Usulan Client | Status (Bentrok/Sama)**; catatan resolusi; tombol **Gunakan Data SSO** dan **Gunakan Data Client** (dengan konfirmasi; alasan opsional). Setelah resolusi → redirect dengan toast.
4. **Operasi sinkron** (`/sso/sync/operations`, opsional): tabel waktu, client, operasi, user, status HTTP, ringkasan; filter client/status.

### 7.6 Komponen reusable

- `x-audit-diff` — menampilkan old/new per field (dipakai di detail audit, riwayat user, dan detail konflik).
- `x-badge-status` sederhana atau class Tailwind inline sesuai pola yang sudah ada.
- Modal konfirmasi menggunakan Alpine.js (pola `x-data` yang sudah dipakai di layout).

---

## 8. Tahapan Implementasi dan Dependensi

### 8.1 Fase

| Fase | Nama | Isi utama | Task | Estimasi indikatif* |
|---|---|---|---|---|
| 0 | Prasyarat & keamanan dasar | Registrasi aman, rate limit login, null-safe permission, audit data NIK, baseline test | `QA-01`, `SEC-01`, `DATA-01` | ± 5 hari |
| 1 | Audit Log & Riwayat User | Tabel & service audit, instrumentasi auth/user/config, UI audit & riwayat | `AUD-01`…`AUD-03`, `HIST-01`, `UI-01`, `UI-02`, `QA-02` | ± 14 hari |
| 2 | Manajemen Signing Key | Service key, generate/rotate/revoke, UI, audit, test, runbook (dapat paralel dengan Fase 1 akhir & Fase 3 awal setelah `AUD-01`) | `KEY-01`…`KEY-04` (+ `KEY-05` P2) | ± 8,5 hari |
| 3 | Sinkronisasi Data User | Kontrak, skema, auth client, pull/push, konflik, dashboard, penyesuaian login, kit client, E2E, pilot | `SYNC-01`…`SYNC-10` | ± 29 hari |
| 4 | Hardening & Rollout | Review keamanan, dokumentasi, UAT, rollout | `SEC-02`, `DOC-01`, `ROLL-01` | ± 6,5 hari |

\* Estimasi orang-hari untuk satu developer; dapat dipersingkat dengan paralelisasi dua developer. Rincian per task ada di [task-pengembangan-sso.md](task-pengembangan-sso.md).

### 8.2 Graf dependensi

```mermaid
flowchart TD
    QA01[QA-01 Baseline test] --> SEC01[SEC-01 Keamanan dasar]
    DATA01[DATA-01 Audit data user]
    QA01 --> AUD01[AUD-01 Fondasi audit log]
    SEC01 --> AUD02[AUD-02 Audit autentikasi & OAuth]
    AUD01 --> AUD02
    AUD01 --> AUD03[AUD-03 Audit CRUD & konfigurasi]
    AUD03 --> HIST01[HIST-01 Riwayat perubahan user]
    AUD02 --> UI01[UI-01 Halaman Audit Log]
    AUD03 --> UI01
    HIST01 --> UI01
    HIST01 --> UI02[UI-02 Halaman Riwayat User]
    UI01 --> QA02[QA-02 Test audit & riwayat]

    AUD01 --> KEY01[KEY-01 Fondasi signing key]
    QA01 --> KEY01
    KEY01 --> KEY02[KEY-02 Operasi generate/rotate/revoke]
    KEY02 --> KEY03[KEY-03 UI & route signing key]
    KEY03 --> KEY04[KEY-04 Audit, test, runbook key]
    AUD03 -. opsional .-> KEY05[KEY-05 Rotasi client secret P2]

    DATA01 --> SYNC02[SYNC-02 Skema & domain sync SSO]
    QA01 --> SYNC02
    HIST01 --> SYNC02
    SYNC01[SYNC-01 Kontrak sync] --> SYNC04[SYNC-04 API pull]
    SYNC02 --> SYNC03[SYNC-03 Auth & izin client sync]
    SEC01 --> SYNC03
    SYNC03 --> SYNC04
    SYNC04 --> SYNC05[SYNC-05 API push + merge + konflik]
    AUD03 --> SYNC05
    HIST01 --> SYNC05
    SYNC01 --> SYNC05
    SYNC05 --> SYNC06[SYNC-06 Dashboard sinkronisasi]
    UI01 --> SYNC06
    SYNC02 --> SYNC07[SYNC-07 Kompatibilitas /api/user & login]
    SYNC04 --> SYNC07
    SYNC01 --> SYNC08[SYNC-08 Kit referensi client]
    SYNC05 --> SYNC08
    SYNC05 --> SYNC09[SYNC-09 Test E2E & failure injection]
    SYNC06 --> SYNC09
    SYNC08 --> SYNC09
    SYNC09 --> SYNC10[SYNC-10 Pilot rollout 1 client]
    SYNC07 --> SYNC10

    KEY04 --> DOC01[DOC-01 Dokumentasi & runbook]
    SYNC07 --> DOC01
    SYNC08 --> DOC01
    SYNC05 --> SEC02[SEC-02 Hardening review]
    KEY04 --> SEC02
    SEC02 --> ROLL01[ROLL-01 Regression, UAT, rollout]
    SYNC10 --> ROLL01
    QA02 --> ROLL01
```

### 8.3 Jalur kritis

`QA-01 / DATA-01 → AUD-01 → AUD-03 → HIST-01 → SYNC-02 → SYNC-03 → SYNC-04 → SYNC-05 → SYNC-06/SYNC-08 → SYNC-09 → SYNC-10 → ROLL-01`

- `AUD-01` adalah gerbang utama: setelah selesai, jalur KEY dan AUD/HIST dapat berjalan paralel.
- `SYNC-01` (kontrak API) dapat dimulai sejak hari pertama dan tidak menunggu implementasi.
- `KEY-01…KEY-04` relatif independen dari sinkronisasi; dapat diselesaikan lebih awal oleh developer kedua.
- `SYNC-08` (kit client) mengerjakan repo aplikasi client (mis. PUM) dan perlu koordinasi dengan tim pemilik aplikasi tersebut.

### 8.4 Jadwal indikatif (2 developer)

| Minggu | Developer A | Developer B |
|---|---|---|
| 1 | QA-01, SEC-01, DATA-01 | SYNC-01 (kontrak), review |
| 2 | AUD-01, AUD-02 | KEY-01, KEY-02 |
| 3 | AUD-03, HIST-01 | KEY-03, KEY-04 |
| 4 | UI-01, UI-02, QA-02 | SYNC-02, SYNC-03 |
| 5 | SYNC-04, SYNC-05 | SYNC-07, mulai SYNC-08 (kerangka sesuai kontrak) |
| 6 | SYNC-05 lanjutan, SYNC-06 | SYNC-08 (penerapan di client), mulai SYNC-09 |
| 7 | SYNC-09, SYNC-10 (pilot) | DOC-01, SEC-02 |
| 8 | ROLL-01 (UAT & rollout) | ROLL-01 |

### 8.5 Risiko utama & mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Rotasi key membuat access token lama tidak valid | Client harus login ulang / refresh token | Peringatan dampak + jumlah token aktif di UI; rotasi direncanakan di luar jam sibuk; refresh token tetap berlaku |
| Kualitas data NIK buruk (duplikat/kosong) | Sinkronisasi & unique index gagal | Task `DATA-01` wajib selesai sebelum migrasi `SYNC-02`; laporan duplikat untuk dibersihkan manual |
| Perubahan user tidak tercatat karena ada jalur update langsung (query builder) | Riwayat/sync_version tidak konsisten | Pusatkan mutasi user lewat model/Service; test semua jalur (form, import, org member, sync) |
| Konflik/retry tidak teruji di kondisi nyata | Data client dan SSO berbeda | `SYNC-09` failure injection (timeout, 5xx, 409, replay) + pilot satu client dengan monitoring |
| Audit log membengkak / memuat data sensitif | Performa & keamanan | Sanitasi terpusat di `AuditLogger`, batas panjang nilai, index tepat, retensi via command (backlog), test kebocoran secret |
| Client belum siap (scheduler tidak berjalan) | Sync tidak berjalan periodik | Runbook operasional wajib (cron `schedule:run`), tombol/command manual sync, monitoring `last_seen_at` di dashboard SSO |
| File key hilang/rusak atau multi-server | SSO tidak bisa menerbitkan token | Runbook backup & restore; health check key; backlog P3 backend KMS/Vault |

---

## 9. Kriteria Keberhasilan & Strategi Pengujian

### 9.1 Kriteria keberhasilan per fokus

- **Generate Key**: admin dengan `manage_keys` dapat melihat status, membuat key pertama, merotasi, dan mencabut key sepenuhnya dari dashboard tanpa CLI; tidak ada private key yang bocor ke HTML/log/DB; setiap aksi tercatat di audit log; endpoint OAuth memberi 503 yang jelas saat key tidak aktif.
- **Audit Log**: seluruh aktivitas autentikasi, CRUD user, perubahan role/permission/organisasi/SSO client, manajemen key, dan sinkronisasi tercatat dengan pelaku, waktu, aksi, dan detail perubahan; password/token/secret tidak pernah muncul; halaman audit dapat difilter dan detail diff terbaca.
- **Riwayat User**: setiap create/update/delete/restore user dari jalur mana pun (web, import, API, sync) menampilkan nilai sebelum-sesudah, pelaku, waktu, dan sumber di halaman riwayat user.
- **Sinkronisasi**: user yang dibuat/diubah/dihapus di SSO maupun di client (dengan izin yang sesuai) tersinkron ke sisi lain dalam satu siklus sync; konflik same-field tidak menimpa data secara diam-diam dan dapat diselesaikan admin; kegagalan sementara di-retry tanpa duplikasi; client tanpa izin ditolak 403; client lama tanpa sync tetap berjalan normal.

### 9.2 Matriks pengujian (dijalankan bertahap sesuai fase)

| Jenis | Cakupan |
|---|---|
| Unit | `AuditLogger` sanitasi & diff; `SigningKeyService` (generate, fingerprint, rotate, revoke, atomic failure); merge engine sync (tanpa konflik, auto-merge, konflik per field, invalid version) |
| Feature (sqlite in-memory, key path temp) | Permission & route baru; generate/rotate/revoke key; audit tercatat untuk tiap aksi; riwayat user; pull/push/delete sync; idempotency replay & key reuse; otorisasi flags client; resolusi konflik; kompatibilitas `/api/user` |
| Integrasi | Simulasi client (HTTP fake) untuk siklus push→pull, retry setelah timeout, 409 → resolusi → pull, multi-client, tombstone |
| Manual/UAT | Alur OAuth end-to-end dengan client nyata, rotasi key berdampak ke token, tampilan diff & filter audit/riwayat/konflik, pilot sync di satu aplikasi client |

---

## 10. File yang Dianalisis

- `routes/web.php`, `routes/api.php`, `bootstrap/app.php`, `config/auth.php`, `config/passport.php`
- `app/Providers/AppServiceProvider.php`
- `app/Models/{User,Role,Permission,OrganizationUnit}.php`
- `app/Http/Controllers/{AuthController,UserController,UserImportController,SsoClientController,DashboardController,ProfileController,RoleController,PermissionController,OrganizationUnitController}.php`
- `app/Http/Controllers/Api/{AuthController,UserController}.php`
- `app/Http/Middleware/{CheckPermission,CheckSsoEligible}.php`
- `database/migrations/*` dan `database/seeders/{RolePermissionSeeder,SsoPermissionSeeder,OrganizationUsersSeeder,DatabaseSeeder}.php`
- `resources/views/layouts/app.blade.php`, `resources/views/sso/**`, `resources/views/users/index.blade.php`, `resources/views/dashboard.blade.php`, `resources/views/profile/view.blade.php`, `resources/views/auth/login.blade.php`
- `README.md`, `SSO_INTEGRATION.md`, `API_SSO_Postman_Collection.json`, `composer.json`, `package.json`, `.env.example`, `.gitignore`, `phpunit.xml`
- `vendor/laravel/passport/src/{Passport.php,Client.php,ClientRepository.php,Console/KeysCommand.php,Guards/TokenGuard.php,Http/Middleware/EnsureClientIsResourceOwner.php}` (untuk memahami mekanisme key & token)
- Referensi pola integrasi client: `C:\Programming\pum\routes\web.php`, `C:\Programming\pum\app\Http\Controllers\Api\SsoController.php`, `C:\Programming\supplychain\routes\web.php`
