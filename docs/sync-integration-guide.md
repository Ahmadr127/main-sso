# Panduan Integrasi Sinkronisasi User (SSO ↔ Aplikasi Client)

Dokumen kontrak **Sync API** `main-sso` (hub). Berlaku untuk aplikasi client yang perlu
menyinkronkan data user dua arah dengan SSO. Rancangan lengkap:
[analisis-dan-rancangan-sso.md](analisis-dan-rancangan-sso.md) §4.6 & §6.3.
Kit referensi client: [client-sync-kit/](client-sync-kit/README.md).

- Base URL: `https://sso.example` (ganti sesuai environment; selalu HTTPS di production)
- Semua respons JSON. Tidak ada field password/token user yang pernah dikirim.

---

## 1. Autentikasi: token `client_credentials`

Sync API **hanya** menerima Bearer token OAuth2 hasil grant `client_credentials`
(token user/personal access ditolak `401 unauthenticated`).

Prasyarat (dilakukan admin SSO di dashboard):

1. Client terdaftar sebagai **confidential client** (punya client secret) di menu SSO Clients.
2. Admin membuka **SSO → Sinkronisasi → Klien Sinkronisasi**, mengaktifkan *Aktifkan Sinkronisasi*
   dan flag izin yang dibutuhkan. Mengaktifkan menambahkan grant `client_credentials`
   (grant authorization code/refresh tetap). Menonaktifkan mencabut token yang beredar.

Ambil token (form-encoded, bukan JSON):

```http
POST /oauth/token
Content-Type: application/x-www-form-urlencoded
Accept: application/json

grant_type=client_credentials&
client_id=<CLIENT_ID>&
client_secret=<CLIENT_SECRET>&
scope=
```

Respons `200`: `{ "access_token": "...", "token_type": "Bearer", "expires_in": 86400 }`.
Cache token sampai mendekati `expires_in`, lalu minta baru. Penerbitan token tercatat di
audit log (`oauth.token.issued`, actor client) — nilai token tidak pernah dicatat.

Rate limit: **60 request/menit per client** (dapat diatur `SSO_SYNC_RATE_LIMIT`).
Lewat batas → `429` dengan header `Retry-After`.

## 2. Model data & versi

Setiap user SSO punya `sso_id` (= `users.id`) dan `sync_version` (integer, mulai 1).
`sync_version` **naik tepat satu** setiap perubahan efektif pada field tersinkron
(`name, nik, username, email, role, organization_unit`) termasuk soft delete & restore,
dari jalur mana pun (form admin, import, org member, sync). Perubahan password saja
**tidak** menaikkan versi. Password tidak pernah disinkronkan.

Snapshot user (dipakai pull, respons push, dan sebagian besar `/api/user`):

```json
{
  "sso_id": 42,
  "name": "Budi Santoso",
  "nik": "3201010101010001",
  "username": "budi",
  "email": "budi@example.test",
  "role": { "name": "user", "display_name": "User" },
  "organization_unit": { "id": 3, "code": "KEU", "name": "Keuangan", "type": "Departemen" },
  "sync_version": 4,
  "updated_at": "2026-12-18T09:30:00+00:00",
  "deleted_at": null
}
```

Catatan pencocokan di sisi client:

- Cocokkan berdasarkan **`sso_id`**; fallback aman ke `nik` bila `sso_id` belum diketahui.
- `deleted_at` terisi = **tombstone**: soft delete user lokal (jangan hard delete bila
  logika audit lokal bergantung padanya).
- `role` dikirim sebagai slug `name` (mis. `user`, `admin`); `organization_unit` sebagai
  **kode** (`KEU`). Petakan ke role/unit lokal; bila tidak ada padanan, pakai fallback
  yang ditentukan tim dan catat log — jangan gagalkan seluruh siklus sync.
- Terapkan snapshot secara idempotent berdasarkan `sso_id + sync_version`: snapshot dengan
  versi ≤ yang sudah diterapkan boleh diabaikan.

## 3. Pull (tarik perubahan dari SSO)

```http
GET /api/sync/users?limit=200&cursor=<opaque dari respons sebelumnya>
Authorization: Bearer <token>
Accept: application/json
```

- Urutan `(updated_at, id)`; termasuk user terhapus (tombstone).
- `limit`: default 200, maksimum 500 (nilai lebih besar dipotong).
- Respons:

```json
{
  "data": [ /* snapshot, terurut */ ],
  "meta": {
    "next_cursor": "eyJ1IjoiMjAyNi0xMi0xOCAwOTozMDowMCIsImlkIjo0MiwibW9yZSI6MX0",
    "has_more": true,
    "server_time": "2026-12-18T09:31:00+00:00"
  }
}
```

- Ikuti `next_cursor` selama `has_more=true`. Simpan cursor terakhir **hanya setelah**
  seluruh halaman berhasil diterapkan. Pull berikutnya cukup mengirim cursor terakhir.
- Cursor antar-siklus memakai jendela overlap 60 detik (`SSO_SYNC_CURSOR_OVERLAP`),
  sehingga update yang terjadi saat pull berjalan tidak hilang; duplikat akibat overlap
  aman karena penerapan idempotent per `sso_id + sync_version`.
- Pull pertama (tanpa cursor) mengembalikan seluruh user.
- Cursor tidak valid → `422 validation_failed` (`errors.cursor`).
- Pull tidak menulis audit log; `last_seen_at` client diperbarui server pada respons sukses.

## 4. Push: create

Butuh flag `can_create_users`. Wajib header `Idempotency-Key` (maks 64 karakter).

```http
POST /api/sync/users
Authorization: Bearer <token>
Idempotency-Key: <uuid unik per operasi>
Content-Type: application/json

{
  "name": "Budi Santoso",
  "nik": "3201010101010001",
  "username": "budi",
  "email": "budi@example.test",
  "role": "user",
  "organization_unit": "KEU"
}
```

- `name`, `username`, `email` wajib; `nik`, `role`, `organization_unit` opsional
  (`role` kosong → role default `user`).
- Sukses → `201 { "data": <snapshot> }`. Simpan `sso_id` & `sync_version` di lokal.
- NIK/username/email sudah dipakai user lain (termasuk yang terhapus) →
  `409 identity_exists` dengan `existing_sso_id` dan `field`. Client harus menyelesaikan
  pemetaan lokal; jangan retry membabi buta.
- Field `password` atau field asing apa pun → `422 validation_failed`.
- Role/unit tidak ditemukan → `422 validation_failed` (`errors.role` / `errors.organization_unit`).

## 5. Push: update (optimistic locking + three-way merge)

Butuh flag `can_update_users`, header `Idempotency-Key` wajib.

```http
PATCH /api/sync/users/{sso_id}
Authorization: Bearer <token>
Idempotency-Key: <uuid unik per operasi>
Content-Type: application/json

{
  "base_version": 3,
  "base":    { "name": "Nama Lama", "email": "lama@example.test" },
  "changes": { "name": "Nama Baru" }
}
```

- `base_version`: `sync_version` terakhir yang diketahui client.
- `base`: nilai field yang client ketahui pada `base_version` (cukup field yang diubah).
- `changes`: perubahan yang diinginkan client (minimal 1 field; hanya field tersinkron).
- Fast-path (`base_version` sama dengan versi server): perubahan diterapkan → `200 <snapshot>`.
- Merge (`base_version` lebih kecil): per field — bila hanya client yang mengubah field
  sejak `base`, perubahan diterapkan otomatis. Bila **client dan server mengubah field
  yang sama ke nilai berbeda** → konflik (lihat §7), **tidak ada perubahan parsial**.
- Nilai client yang sudah sama dengan server bukan konflik.
- `base_version > server_version` → `422 invalid_base_version`.
- Update pada user yang sudah dihapus di server → `409 conflict` (delete-vs-update).
- User tidak ditemukan / `sso_id` non-numerik → `404 not_found`.

## 6. Push: delete

Butuh flag `can_delete_users`, header `Idempotency-Key` wajib.

```http
DELETE /api/sync/users/{sso_id}
Authorization: Bearer <token>
Idempotency-Key: <uuid unik per operasi>
Content-Type: application/json

{ "base_version": 4, "reason": "tidak aktif" }
```

- Sukses → `200 { "data": { "sso_id": 42, "sync_version": 5, "deleted_at": "..." } }`;
  token OAuth milik user dicabut server.
- Sudah terhapus → `200` idempotent dengan tombstone yang sama.
- `base_version < server_version` → `409 conflict` delete-vs-update (§7).
- `base_version > server_version` → `422 invalid_base_version`.

## 7. Konflik & resolusi

Respons konflik (`409`):

```json
{
  "code": "conflict",
  "message": "Data user telah berubah di server SSO.",
  "conflict_id": 17,
  "server_version": 5,
  "conflicting_fields": ["name"],
  "server_values": { "name": "Nama Server" },
  "details": { "conflict_id": 17, "server_version": 5, "conflicting_fields": ["name"], "server_values": { "name": "Nama Server" } }
}
```

Aturan main:

- Client **tidak** dapat menyelesaikan konflik lewat API. Konflik hanya selesai oleh
  admin di dashboard SSO (**SSO → Sinkronisasi → Konflik**): *Gunakan Data SSO* atau
  *Gunakan Data Client* (keduanya menaikkan `sync_version`).
- Client menandai item outbox terkait sebagai `conflict` dan berhenti me-retry item itu.
- Setelah admin menyelesaikan, jalankan pull: snapshot terbaru (versi naik) menimpa lokal,
  termasuk hasil *Gunakan Data Client* maupun *Gunakan Data SSO*, dan untuk konflik
  update-vs-delete hasil `use_client` mengembalikan user yang aktif kembali.
- Data yang kalah tidak hilang diam-diam: perbandingan base/client/server dan catatan
  resolusi tersimpan di record konflik + audit log + riwayat user.

## 8. Idempotency & retry

- Setiap push `POST/PATCH/DELETE` wajib `Idempotency-Key` unik per operasi bisnis
  (disarankan UUIDv4). Key yang sama + payload sama → respons tersimpan diulang persis
  (dengan header `X-Idempotent-Replay: true`), tanpa efek ganda — termasuk replay `409`.
- Key sama + payload berbeda → `422 idempotency_key_reused`. Payload dibandingkan secara
  kanonik (urutan key JSON tidak berpengaruh).
- Retry aman dilakukan untuk: timeout/koneksi putus, `5xx`, dan `429` (hormati `Retry-After`)
  — **selalu dengan Idempotency-Key yang sama**. Respons hilang setelah commit server
  ditangani replay ini.
- Jangan retry otomatis untuk `401/403/404/409/422`: selesaikan penyebabnya
  (kredensial/izin, data tidak ada, konflik → tunggu resolusi admin, validasi → perbaiki payload).
- Tanpa/terlalu panjang (>64) key → `422 validation_failed` (`errors.idempotency_key`).

## 9. Kode error

Semua error Sync API berbentuk `{ "code": "...", "message": "...", ... }`:

| HTTP | `code` | Arti | Tindakan client |
|---|---|---|---|
| 401 | `unauthenticated` | Token tidak ada/tidak valid, atau token user biasa | Ambil token `client_credentials` baru; pastikan Bearer benar |
| 403 | `sync_disabled` | Sync nonaktif untuk client (settings mati / grant dicabut / client dicabut) | Hubungi admin SSO |
| 403 | `sync_forbidden` | Flag izin operasi tidak diberikan | Minta admin aktifkan flag terkait |
| 404 | `not_found` | User/`sso_id` tidak ditemukan | Tandai item gagal; cek mapping lokal |
| 409 | `identity_exists` | NIK/username/email dipakai user lain (+`existing_sso_id`, `field`) | Selesaikan pemetaan identitas lokal |
| 409 | `conflict` | Bentrok pengubahan (+`conflict_id`, `server_version`, `conflicting_fields`, `server_values`) | Tandai `conflict`, tunggu resolusi admin, lalu pull |
| 422 | `validation_failed` | Payload/cursor/key tidak valid (+`errors`) | Perbaiki payload sesuai `errors` |
| 422 | `invalid_base_version` | `base_version` melebihi versi server | Pull dulu, ambil versi terbaru, kirim ulang |
| 422 | `idempotency_key_reused` | Key dipakai untuk payload berbeda | Pakai key baru untuk operasi baru |
| 429 | `rate_limited` | Melewati batas request/menit (+`Retry-After`) | Backoff, retry key sama |
| 503 | `signing_key_unavailable` | Signing key OAuth2 belum tersedia di SSO | Tunggu admin membuat key; retry dengan backoff |

## 10. Integrasi di client

Detail + kode siap salin di [client-sync-kit/README.md](client-sync-kit/README.md).

### 10.1 Pola utama — Transactional Outbox (direkomendasikan)

Perubahan user di client ditulis ke tabel `sso_sync_outbox` **di transaksi database yang
sama** dengan perubahan user, lalu dikirim ke SSO oleh Artisan Command `sso:sync` yang
dijadwalkan (default tiap menit). Tidak ada request HTTP di request pengguna.

Komponen (semua tersedia siap salin di kit):

| File | Peran |
|---|---|
| `app/Traits/SyncsSsoUser.php` | Menulis 1 baris outbox pada `created`/`updated`/`deleted` (tanpa HTTP); koalesensi anti-duplikasi; `User::withoutSsoSync()` untuk menekan outbox |
| `app/Models/SsoSyncOutbox.php` | Model + konstanta status (`pending`, `processing`, `conflict`, `failed`, `done`) |
| `app/Services/SsoSyncService.php` | Cache token `client_credentials`, kirim per baris dengan `Idempotency-Key` persisten, klaim atomik + visibility timeout, retry/backoff, konflik |
| `app/Console/Commands/SsoSyncCommand.php` | `sso:sync {--limit=50} {--status}` |

Alur per baris: `pending` → klaim atomik `processing` (`attempts+1`, visibility timeout
5 menit) → kirim ke Sync API → `done` (simpan `sso_id`/`sso_sync_version` ke user lokal) /
`pending` lagi dengan backoff (`0`, `401`, `403`, `408`, `425`, `429`, `5xx`) / `conflict`
(semua `409`, detail di `last_response`) / `failed` (4xx lain).

Yang perlu disepakati:

- **Tidak ada pull dua arah**: perubahan dari SSO tidak ditarik otomatis. User dari SSO
  dikenali saat login lewat callback (`sso_id` → fallback `nik` → `email`), dan penulisan
  di callback dibungkus `User::withoutSsoSync()` agar tidak memantul ke outbox.
- **Tahan gangguan**: bila SSO mati, event tetap tersimpan dan dicoba ulang otomatis
  sampai SSO kembali — retry berlanjut tanpa batas (backoff maksimum 30 menit) dengan
  `Idempotency-Key` yang sama sehingga tidak ada pengiriman ganda.
- **Kegagalan worker tidak menghilangkan event**: baris yang macet di `processing`
  dikembalikan ke `pending` setelah visibility timeout.
- **Urutan per user** dijaga: baris lebih baru menunggu baris lebih lama selesai.
- `php artisan sso:sync --status` menampilkan ringkasan antrean dan item
  `conflict`/`failed` terbaru.

### 10.2 Opsional — pull berkala

Hanya bila client memang perlu menarik perubahan dari SSO. Kontrak
`GET /api/sync/users?cursor=...` tetap tersedia (lihat §5). Aturan: semua penulisan hasil
pull wajib dibungkus `User::withoutSsoSync(...)` / `saveQuietly()` agar tidak memicu
outbox, pencocokan user `sso_id` → `nik` → `email`, dan jangan menimpa field lokal yang
outbox-nya masih `pending` (biarkan server menjawab `409 conflict`).

Contoh mini (PHP/Laravel, bentuk form untuk token):

```php
$token = Http::asForm()->post("$ssoUrl/oauth/token", [
    'grant_type' => 'client_credentials',
    'client_id' => config('services.sso_sync.client_id'),
    'client_secret' => config('services.sso_sync.client_secret'),
    'scope' => '',
])->json('access_token');

$push = Http::withToken($token)
    ->withHeader('Idempotency-Key', $operationUuid)
    ->patch("$ssoUrl/api/sync/users/{$ssoId}", [
        'base_version' => $localVersion,
        'base' => ['name' => $baseName],
        'changes' => ['name' => $newName],
    ]);
```

Implementasi referensi lengkap (Laravel): [client-sync-kit/README.md](client-sync-kit/README.md).

## 11. Konfigurasi & operasional

Variabel `.env` di SSO (lihat `.env.example`): `SSO_KEY_PATH`, `SSO_KEY_BITS`,
`SSO_IMPORT_PASSWORD`, `SSO_SYNC_CURSOR_OVERLAP`, `SSO_SYNC_RATE_LIMIT`.

Di client: `SSO_SYNC_ENABLED=false` (default mati — tidak ada outbox yang ditulis dan
tidak ada request HTTP bila mati), `SSO_BASE_URL`, `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET`,
`SSO_SYNC_CONNECT_TIMEOUT` (default 3), `SSO_SYNC_TIMEOUT` (default 10).
Jadwalkan `php artisan sso:sync` lewat scheduler Laravel (default tiap menit,
`withoutOverlapping()`), atau jalankan manual saat dibutuhkan.
Pantau di dashboard SSO: *Terakhir Terlihat* per client, daftar konflik terbuka, dan
riwayat operasi. Matikan sync client untuk keadaan darurat dari halaman Klien
Sinkronisasi — token client_credentials yang beredar langsung dicabut.

Keamanan: secret hanya di `.env` client; HTTPS wajib; jangan log token/sverifikasi
payload berisi secret; rotasi secret = cabut client lama & terbitkan client baru di SSO.
