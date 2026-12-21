# Panduan Integrasi Sinkronisasi User (SSO ↔ Aplikasi Client)

Dokumen kontrak **Sync API** `main-sso` (hub). Berlaku untuk aplikasi client yang perlu
menyinkronkan data user dua arah dengan SSO.

- Base URL: `https://sso.example` (ganti sesuai environment; selalu HTTPS di production)
- Semua respons JSON. Tidak ada field password/token user yang pernah dikirim.
- **Satu endpoint utama:** `POST /api/sync/reconcile` (push + pull dalam satu panggilan).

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
Cache token sampai mendekati `expires_in`, lalu minta baru.

Rate limit: **60 request/menit per client** (dapat diatur `SSO_SYNC_RATE_LIMIT`).
Lewat batas → `429` dengan header `Retry-After`.

## 2. Model data & versi

Setiap user SSO punya `sso_id` (= `users.id`) dan `sync_version` (integer, mulai 1).
`sync_version` **naik tepat satu** setiap perubahan efektif pada field tersinkron
(`name, nik, username, email, role, organization_unit`) termasuk soft delete & restore,
dari jalur mana pun (form admin, import, org member, reconcile sync). Perubahan password saja
**tidak** menaikkan versi. Password tidak pernah disinkronkan.

Snapshot user:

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

Catatan:
- Cocokkan berdasarkan **`sso_id`**; fallback aman ke `nik` lalu `username` lalu `email`.
- `deleted_at` terisi = **tombstone**: soft delete user lokal (jangan hard delete bila
  logika audit lokal bergantung padanya).
- `role` dikirim sebagai slug `name`; `organization_unit` sebagai **kode** (`code`). Petakan
  ke role/unit lokal; bila tidak ada padanan, pakai fallback dan catat log.
- Terapkan snapshot secara idempotent berdasarkan `sso_id + sync_version`: snapshot dengan
  versi ≤ yang sudah diterapkan boleh diabaikan.

## 3. Endpoint utama: `POST /api/sync/reconcile`

Satu panggilan = **push** perubahan lokal + **pull** perubahan SSO.

```http
POST /api/sync/reconcile
Authorization: Bearer <token>
Content-Type: application/json
Accept: application/json

{
  "cursor": "<cursor terakhir dari meta.next_cursor, atau null saat pertama>",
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
        "role": "user",
        "organization_unit": "KEU"
      }
    },
    {
      "sso_id": 99,
      "base_version": 1,
      "deleted": true,
      "data": {}
    }
  ]
}
```

Field request:
- `cursor` (nullable string): cursor terakhir yang disimpan client. Kosong/null = pull awal.
- `limit` (int, default 200, maks 500): jumlah maksimum item pull.
- `push` (array, maks 200): daftar snapshot user lokal yang berubah sejak siklus terakhir.
  - `sso_id` (nullable int): id user di SSO. `null` untuk user lokal baru yang belum punya sso_id.
  - `base_version` (nullable int): `sync_version` SSO terakhir yang diketahui client.
  - `deleted` (bool): `true` jika user dihapus secara lokal.
  - `data` (object): snapshot field tersinkron (`name, nik, username, email, role, organization_unit`).

Respons `200`:

```json
{
  "data": [
    { "sso_id": 7, "name": "Ani", "...": "...", "sync_version": 2, "deleted_at": null }
  ],
  "meta": {
    "next_cursor": "eyJ1Ijoi...In0",
    "has_more": false,
    "server_time": "2026-12-18T09:31:00+00:00"
  },
  "results": [
    {
      "index": 0,
      "operation": "update",
      "status": "succeeded",
      "code": "updated",
      "data": { "sso_id": 42, "sync_version": 4, "name": "Budi Santoso", "...": "..." }
    },
    {
      "index": 1,
      "operation": "delete",
      "status": "conflict",
      "code": "conflict",
      "details": { "conflict_id": 17, "server_version": 2, "conflicting_fields": [], "server_values": { "..." : "..." } }
    }
  ]
}
```

Arti `results[*]`:
- `succeeded` + `created|updated|deleted|unchanged`: simpan `sso_id` dan `sync_version` dari `data` ke user lokal.
- `failed` + `identity_exists`: NIK/username/email bentrok (`existing_sso_id`, `field`). Link user lokal ke `existing_sso_id`, lalu kirim lagi pada siklus berikutnya.
- `conflict`: versi/keadaan SSO bentrok. Selesaikan di dashboard SSO (**SSO → Sinkronisasi → Konflik**), lalu jalankan sync lagi. Tidak ada perubahan parsial.
- `failed` + `sync_forbidden`: flag izin operasi client tidak aktif.
- `failed` + `validation_failed|invalid_base_version|not_found`: perbaiki data lokal / kirim ulang dengan versi yang benar.

## 4. Perilaku penting

- **Idempotent alami.** Mengirim snapshot user yang sama berulang kali aman: server membandingkan
  nilai kanonik; bila sudah sama, hasil `unchanged` (tanpa kenaikan versi).
- **Resolusi identitas di server.** Server mencocokkan berdasarkan `sso_id` → `nik` → `username` → `email`.
  Client tidak perlu mengelola UUID idempotency.
- **Dua arah lewat satu endpoint.** `push` memproses perubahan lokal, `data/meta` membawa perubahan SSO.
- **Soft delete & restore.** `deleted=true` menghapus (soft delete) user di SSO; snapshot pull dengan
  `deleted_at` terisi berarti client harus soft delete user lokal. Restore dapat dikirim sebagai snapshot aktif (`deleted=false`).
- **Password tidak pernah disinkronkan.** Payload yang berisi field `password` ditolak.
- **Konflik.** Jika `base_version` lebih kecil dari versi server dan data bentrok, SSO membuat record konflik
  dan mengembalikan item `conflict` (tanpa perubahan parsial). Admin menyelesaikan di dashboard; setelah itu
  client menarik snapshot terbaru lewat reconcile berikutnya.
- **Token user dicabut** saat user dihapus/di-soft-delete lewat reconcile atau saat sync dinonaktifkan.

## 5. Kode error HTTP (level request)

| HTTP | `code` | Arti |
|---|---|---|
| 401 | `unauthenticated` | Token tidak ada/tidak valid, atau token user biasa |
| 403 | `sync_disabled` | Sinkronisasi nonaktif / grant client_credentials dicabut / client dicabut |
| 422 | `validation_failed` | Payload/cursor tidak valid |
| 429 | (rate limited) | Melewati batas request/menit (`Retry-After`) |
| 503 | `signing_key_unavailable` | Signing key OAuth2 belum tersedia di SSO |

Error per-item dikembalikan di `results[*]` (HTTP request tetap 200 selama autentikasi/validasi request lolos).

## 6. Integrasi di client (pola minimal)

1. Tambahkan kolom `sso_id`, `sso_sync_version`, `sso_synced_at`, `deleted_at` pada tabel user lokal.
2. Login SSO: lookup `sso_id` → `nik` → `email`, simpan `sso_id/sso_sync_version/sso_synced_at`.
3. Buat command `sso:sync`:
   - ambil token `client_credentials` (cache ~55 menit);
   - ambil user lokal yang berubah (`updated_at >= last_sync_window`);
   - kirim ke `POST /api/sync/reconcile` beserta `cursor` terakhir;
   - terapkan `results` (simpan `sso_id`/`sso_sync_version`) dan `data` (upsert/tombstone) secara idempotent;
   - simpan `meta.next_cursor`.
4. Jadwalkan command tiap menit. **Tidak perlu queue worker, tidak perlu tabel outbox.**

Contoh ambil token (PHP/Laravel):

```php
$token = Http::asForm()->post($ssoUrl.'/oauth/token', [
    'grant_type' => 'client_credentials',
    'client_id' => config('services.sso.client_id'),
    'client_secret' => config('services.sso.client_secret'),
    'scope' => '',
])->throw()->json('access_token');
```

## 7. Konfigurasi

SSO (`.env`): `SSO_KEY_PATH`, `SSO_KEY_BITS`, `SSO_SYNC_CURSOR_OVERLAP`, `SSO_SYNC_RATE_LIMIT`.

Client (`.env`): `SSO_SYNC_ENABLED`, `SSO_BASE_URL`, `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET`.

Keamanan: secret hanya di `.env`; HTTPS wajib; jangan log token; rotasi secret = cabut/terbitkan client baru di SSO.
