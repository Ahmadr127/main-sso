# Client Sync Kit — Referensi Integrasi Aplikasi Client

Kit referensi untuk aplikasi Laravel client yang menyinkronkan user dengan `main-sso`.
Kontrak lengkap wajib dibaca dulu: [docs/sync-integration-guide.md](../sync-integration-guide.md).

> **Rekomendasi: pakai cara minimal (§1).** Cukup satu trait + 1 migration + 3 baris `.env`.
> Cara outbox/scheduler (§2) hanya perlu bila client harus tahan offline (perubahan lokal
> tidak boleh hilang saat SSO sedang tidak bisa dihubungi).

---

## 1. Cara minimal (realtime, tanpa tabel tambahan) — direkomendasikan

Perubahan user di client langsung dikirim ke SSO saat dibuat/diubah/dihapus. Tidak ada
tabel outbox, tidak ada command, tidak ada scheduler.

File siap salin: [SyncsSsoUser.php](SyncsSsoUser.php) → letakkan di `app/Traits/SyncsSsoUser.php`.

### 1.1 `.env` client

```dotenv
SSO_SYNC_ENABLED=true
SSO_BASE_URL=https://sso.example
SSO_CLIENT_ID=
SSO_CLIENT_SECRET=
```

`SSO_SYNC_ENABLED` default `false` (mati) — tidak ada request HTTP sama sekali bila mati.

Tambahkan juga di `config/services.php`:

```php
'sso_sync' => [
    'enabled' => (bool) env('SSO_SYNC_ENABLED', false),
    'url' => env('SSO_BASE_URL'),
    'client_id' => env('SSO_CLIENT_ID'),
    'client_secret' => env('SSO_CLIENT_SECRET'),
],
```

### 1.2 Migration tambahan

Hanya kolom di tabel user lokal (tanpa tabel bantu):

- `sso_id` (nullable, unique) — `users.id` di SSO
- `sso_sync_version` (nullable int) — versi terakhir yang diketahui
- `sso_synced_at` (nullable timestamp)
- `deleted_at` (soft delete) — bila tabel user belum memakainya

### 1.3 Model User

```php
use App\Traits\SyncsSsoUser;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes, SyncsSsoUser;
    // tambahkan 'sso_id', 'sso_sync_version', 'sso_synced_at' ke $fillable
}
```

Selesai. Trait otomatis:

| Kejadian lokal | Aksi ke SSO |
|---|---|
| `created` | `POST /api/sync/users` → simpan `sso_id` + `sso_sync_version` |
| `updated` (field tersinkron berubah) | `PATCH /api/sync/users/{sso_id}` dengan `base_version` + `base` + `changes` (three-way merge) |
| `deleted` (soft delete) | `DELETE /api/sync/users/{sso_id}` (tombstone di SSO) |

Field tersinkron: `name, nik, username, email, role (nama role), organization_unit (kode unit)`.
Password tidak pernah dikirim. Bila user lokal belum punya `sso_id` lalu diubah, trait
otomatis melakukan `create` (enroll) lebih dulu.

### 1.4 Konsekuensi yang perlu disepakati

- **Fire-and-forget**: bila SSO tidak terjangkau / menolak (5xx, 409, 403), perubahan tetap
  tersimpan lokal dan kegagalan hanya dicatat di `storage/logs/laravel.log`. Tidak ada retry.
- Perubahan dari SSO (dibuat/diubah di SSO) **tidak** otomatis masuk ke client pada cara ini —
  user dari SSO tetap dikenali saat login SSO (callback memetakan `sso_id`/NIK), atau
  tambahkan pull manual bila perlu (lihat §2).
- Karena pengiriman terjadi di dalam request user, HTTP dibuat pendek (`connectTimeout 3s`,
  `timeout 10s`) dan token di-cache 55 menit agar tidak menambah latensi berarti.
- Konflik (`409 conflict`) tidak diselesaikan client: selesaikan di dashboard SSO
  (SSO → Sinkronisasi → Konflik), lalu tarik snapshot terbaru bila perlu.

### 1.5 Callback login SSO di client

Saat callback OAuth, lookup user lokal: `sso_id` → fallback `nik` → fallback `email`.
Bila belum ada, buat user lokal dari snapshot `/api/user`, lalu isi `sso_id` &
`sso_sync_version` **tanpa memicu create ke SSO** (pakai `saveQuietly()`).

---

## 2. Cara lengkap (outbox + command + scheduler) — opsional untuk tahan offline

Diperlukan hanya bila client harus mengantrekan perubahan saat SSO mati dan menyinkronkan
dua arah secara berkala. Kontrak penuh: [docs/sync-integration-guide.md](../sync-integration-guide.md).

### 2.1 Tabel bantu

- `user_sync_outbox` — `id, user_id (sso_id lokal), operation (create|update|delete),
  idempotency_key (unique), payload (json: base_version/base/changes), status
  (pending|processing|conflict|failed), attempts, last_error, created_at, updated_at`
- `user_sync_cursors` — `id, name (unique), cursor (text nullable), updated_at`

Pencocokan user lokal–SSO berdasarkan `sso_id`, fallback `nik`.

### 2.2 Komponen

| Komponen | Tanggung jawab |
|---|---|
| `SyncContext` | Flag statis `disableOutbox()` untuk menekan observer saat menerapkan hasil pull (cegah echo loop) |
| `UserSyncObserver` (register di model User lokal) | Perubahan user lokal pada field tersinkron menulis outbox **dalam transaksi lokal yang sama**; tidak menulis bila diterapkan dari pull |
| `SsoSyncClient` | Cache token `client_credentials` (form-encoded ke `/oauth/token`), `pull`, `push` dengan `Idempotency-Key` persisten per baris outbox |
| `UserSyncApplier` | Terapkan snapshot pull: cari by `sso_id` (fallback `nik`), idempotent per `sso_sync_version`, tombstone → soft delete lokal, mapping role/unit dengan fallback + log; user lokal murni (tidak pernah dari SSO) tidak disentuh |
| `sso:sync` (command) | Push outbox berurutan → pull semua halaman → simpan cursor; matikan total bila `SSO_SYNC_ENABLED=false` |

Sketsa HTTP client (Laravel) ada di [SsoSyncClient.example.php](SsoSyncClient.example.php).

### 2.3 Aturan yang wajib dijaga

- **Tidak ada perubahan parsial saat konflik.** Respons `409` menandai baris outbox
  `conflict`; jangan retry sampai admin menyelesaikan konflik di SSO, lalu pull berikutnya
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

### 2.4 Scheduler

```php
// routes/console.php (Laravel 11/12)
Schedule::command('sso:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping();
```

Command harus memeriksa `config('services.sso_sync.enabled')` lebih dulu dan keluar
dengan sukses tanpa HTTP bila mati.

---

## 3. Troubleshooting

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| `401 unauthenticated` terus | Secret salah / token user biasa | Pastikan `client_credentials` form-encoded, secret dari `.env` tanpa spasi |
| `403 sync_disabled` | Admin belum mengaktifkan sync / baru menonaktifkan | Cek menu Klien Sinkronisasi di SSO |
| `403 sync_forbidden` | Flag operasi belum diberikan | Aktifkan `can_create_users`/`can_update_users`/`can_delete_users` sesuai kebutuhan |
| `409 identity_exists` | NIK/username/email sudah dipakai user lain di SSO | Petakan/rapikan data lokal, lalu edit ulang user |
| `409 conflict` | Field yang sama diubah di SSO dan client | Selesaikan di SSO → Sinkronisasi → Konflik, lalu tarik snapshot terbaru |
| Perubahan lokal tidak terkirim | `SSO_SYNC_ENABLED` belum `true`, trait belum dipakai, atau SSO mati | Cek `.env`, `use SyncsSsoUser`, dan `storage/logs/laravel.log` |
| Perubahan pull memantul balik (cara §2) | Applier tidak menekan outbox | Bungkus applier dengan `SyncContext` |
