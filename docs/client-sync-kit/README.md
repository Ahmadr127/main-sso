# Client Sync Kit — Referensi Integrasi Aplikasi Client

Kit referensi untuk aplikasi Laravel client yang menyinkronkan user dua arah dengan
`main-sso`. Kontrak lengkap wajib dibaca dulu:
[docs/sync-integration-guide.md](../sync-integration-guide.md).

> Kit ini adalah template siap salin, bukan package. Salin kelas ke `app/Sync` di repo
> client, sesuaikan nama tabel/kolom lokal, lalu uji di branch terpisah sebelum rollout.

## Langkah integrasi

### 1. Konfigurasi `.env` client

```dotenv
SSO_SYNC_ENABLED=false
SSO_SYNC_URL=https://sso.example
SSO_SYNC_CLIENT_ID=
SSO_SYNC_CLIENT_SECRET=
```

`SSO_SYNC_ENABLED` default `false`: perintah `sso:sync` tidak melakukan apa pun.

### 2. Migration tambahan di client

Kolom pada tabel user lokal bila belum ada: `sso_id` (nullable, unique),
`sso_sync_version` (nullable int), `sso_synced_at` (nullable timestamp), `deleted_at`
(soft delete). Tabel bantu:

- `user_sync_outbox` — `id, user_id (sso_id lokal), operation (create|update|delete),
  idempotency_key (unique), payload (json: base_version/base/changes), status
  (pending|processing|conflict|failed), attempts, last_error, created_at, updated_at`
- `user_sync_cursors` — `id, name (unique), cursor (text nullable), updated_at`

Pencocokan user lokal–SSO berdasarkan `sso_id`, fallback `nik`.

### 3. Komponen

| Komponen | Tanggung jawab |
|---|---|
| `SyncContext` | Flag statis `disableOutbox()` untuk menekan observer saat menerapkan hasil pull (cegah echo loop) |
| `UserSyncObserver` (register di model User lokal) | Perubahan user lokal pada field tersinkron (`name, nik, username, email`, role/unit lokal yang termetaka) menulis outbox **dalam transaksi lokal yang sama**; tidak menulis bila diterapkan dari pull |
| `SsoSyncClient` | Cache token `client_credentials` (form-encoded ke `/oauth/token`), `pull`, `push` dengan `Idempotency-Key` persisten per baris outbox |
| `UserSyncApplier` | Terapkan snapshot pull: cari by `sso_id` (fallback `nik`), idempotent per `sso_sync_version`, tombstone → soft delete lokal, mapping role/unit dengan fallback + log; user lokal murni (tidak pernah dari SSO) tidak disentuh |
| `sso:sync` (command) | Push outbox berurutan → pull semua halaman → simpan cursor; matikan total bila `SSO_SYNC_ENABLED=false` |

Sketsa HTTP client (Laravel) ada di [SsoSyncClient.example.php](SsoSyncClient.example.php).

### 4. Aturan yang wajib dijaga

- **Tidak ada perubahan parsial saat konflik.** Respons `409` menandai baris outbox
  `conflict`; jangan retry sampai admin resolver konflik di SSO, lalu pull berikutnya
  akan menimpa lokal dengan snapshot final.
- **Retry hanya untuk yang aman**: timeout, `5xx`, `429` (hormati `Retry-After`) — selalu
  key yang sama (key tersimpan di baris outbox, dibuat sekali saat baris dibuat).
  `401/403/404/409/422` tidak di-retry otomatis.
- **Pull tidak membuat outbox**: semua penulisan oleh `UserSyncApplier` dibungkus
  `SyncContext::disableOutbox()` / `User::withoutEvents` setara.
- **Jangan menimpa perubahan lokal yang outbox-nya masih pending** secara diam-diam bila
  keduanya menyentuh field sama: pull menyimpan nilai terbaru SSO apa adanya akan
  tertimpa push berikutnya; bila bentrok, server menjawab `409` — itulah jalur amannya.
- Password lokal user hasil SSO: isi password acak (tidak bisa login password lokal),
  kecuali kebijakan aplikasi menentukan lain. Password dari kedua sisi **tidak pernah**
  ikut payload sync.

### 5. Scheduler

```php
// routes/console.php (Laravel 11/12)
Schedule::command('sso:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping();
```

Command harus memeriksa `config('services.sso_sync.enabled')` lebih dulu dan keluar
dengan sukses tanpa HTTP bila mati.

### 6. Callback login SSO di client

Gunakan `UserSyncApplier` yang sama pada callback: lookup by `sso_id` → fallback `nik`,
terapkan snapshot `/api/user`, baru buat sesi lokal. Dengan begitu user yang dibuat dari
client lain tetap ditemukan tanpa klik login kedua.

### 7. Troubleshooting

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| `401 unauthenticated` terus | Secret salah / token user biasa | Pastikan `client_credentials` form-encoded, secret dari `.env` tanpa spasi |
| `403 sync_disabled` | Admin belum mengaktifkan sync / baru menonaktifkan | Cek menu Klien Sinkronisasi di SSO |
| `403 sync_forbidden` | Flag operasi belum diberikan | Aktifkan `can_create_users`/`can_update_users`/`can_delete_users` sesuai kebutuhan |
| Outbox stuck `conflict` | Menunggu resolusi admin SSO | Admin selesaikan di SSO → Konflik, jalankan `sso:sync` (pull) |
| Perubahan lokal tidak terkirim | Observer tidak terdaftar / di dalam `disableOutbox` | Periksa registrasi observer & jalur penulisan |
| Perubahan pull memantul balik | Applier tidak menekan outbox | Bungkus applier dengan `SyncContext` |
