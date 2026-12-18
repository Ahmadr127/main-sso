# Client Sync Kit — Referensi Integrasi Aplikasi Client

Kit referensi untuk aplikasi Laravel client yang menyinkronkan user dengan `main-sso`.
Kontrak lengkap wajib dibaca dulu: [docs/sync-integration-guide.md](../sync-integration-guide.md).

> **Pola yang direkomendasikan: Transactional Outbox (§1).** Perubahan user ditulis ke
> tabel `sso_sync_outbox` di transaksi DB yang sama, lalu dikirim ke SSO oleh
> `php artisan sso:sync` (scheduler tiap menit). Tidak ada HTTP di request pengguna,
> perubahan tidak hilang saat SSO mati, dan kegagalan di-retry otomatis dengan
> `Idempotency-Key` yang sama.
>
> Sinkronisasi bersifat **satu arah (push)**. Perubahan dari SSO tidak ditarik otomatis;
> user dari SSO dikenali saat login lewat callback (`sso_id` → `nik` → `email`).

---

## 1. Transactional Outbox (direkomendasikan)

File siap salin (letakkan sesuai namespace di masing-masing file):

| File kit | Tujuan di repo client |
|---|---|
| [SyncsSsoUser.php](SyncsSsoUser.php) | `app/Traits/SyncsSsoUser.php` |
| [SsoSyncOutbox.php](SsoSyncOutbox.php) | `app/Models/SsoSyncOutbox.php` |
| [SsoSyncService.php](SsoSyncService.php) | `app/Services/SsoSyncService.php` |
| [SsoSyncCommand.php](SsoSyncCommand.php) | `app/Console/Commands/SsoSyncCommand.php` |
| [create_sso_sync_outbox_table.php](create_sso_sync_outbox_table.php) | `database/migrations/` |

### 1.1 `.env` client

```dotenv
SSO_SYNC_ENABLED=true
SSO_BASE_URL=https://sso.example
SSO_CLIENT_ID=
SSO_CLIENT_SECRET=
SSO_SYNC_CONNECT_TIMEOUT=3
SSO_SYNC_TIMEOUT=10
```

`SSO_SYNC_ENABLED` default `false` (mati) — bila mati, tidak ada baris outbox yang
ditulis dan command `sso:sync` menjadi no-op (tidak ada HTTP sama sekali).

Tambahkan juga di `config/services.php`:

```php
'sso_sync' => [
    'enabled' => (bool) env('SSO_SYNC_ENABLED', false),
    'url' => env('SSO_BASE_URL'),
    'client_id' => env('SSO_CLIENT_ID'),
    'client_secret' => env('SSO_CLIENT_SECRET'),
    'connect_timeout' => (int) env('SSO_SYNC_CONNECT_TIMEOUT', 3),
    'timeout' => (int) env('SSO_SYNC_TIMEOUT', 10),
],
```

### 1.2 Migration tambahan

1. Kolom di tabel user lokal (tanpa mengubah kolom lama):

   - `sso_id` (nullable, unique) — `users.id` di SSO
   - `sso_sync_version` (nullable int) — versi terakhir yang diketahui
   - `sso_synced_at` (nullable timestamp)
   - `deleted_at` (soft delete) — bila tabel user belum memakainya

2. Tabel antrean `sso_sync_outbox` — lihat
   [create_sso_sync_outbox_table.php](create_sso_sync_outbox_table.php).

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

Sesuaikan `ssoSyncMap()` dan `ssoCanonical()` di trait bila nama model `Role` /
`OrganizationUnit` atau kolomnya berbeda di aplikasi Anda.

### 1.4 Alur kerja

| Kejadian lokal | Yang ditulis ke `sso_sync_outbox` |
|---|---|
| `created` | 1 baris `create` berisi snapshot lengkap user |
| `updated` (field tersinkron berubah) | 1 baris `update` berisi `base_version` + `base` + `changes` |
| `deleted` (soft delete) | 1 baris `delete` berisi `base_version` |

Baris outbox ditulis **di transaksi database yang sama** dengan perubahan user: bila
transaksi di-rollback, outbox ikut batal. Trait membungkus `save()`/`delete()` dengan
transaksi hanya bila pemanggil belum membuka transaksi sendiri.

Field tersinkron: `name, nik, username, email, role (nama role), organization_unit (kode unit)`.
Password tidak pernah dikirim. Bila user lokal belum punya `sso_id` lalu diubah, trait
otomatis mengantrekan `create` (enroll).

### 1.5 Pengiriman: `sso:sync`

```bash
php artisan sso:sync              # proses maksimum 50 baris (bertahap)
php artisan sso:sync --limit=200  # ubah batas per eksekusi
php artisan sso:sync --status     # ringkasan antrean + 20 item conflict/failed terbaru
```

Jadwalkan di `routes/console.php` (Laravel 11/12):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('sso:sync')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();
```

**Queue worker tidak diperlukan.** Outbox ini tidak memakai Job/Queue; pengiriman hanya
lewat Artisan Command `sso:sync`. Yang wajib berjalan adalah **scheduler**:

| Lingkungan | Cara menjalankan |
|---|---|
| Development | `php artisan schedule:work` (satu proses di terminal terpisah) |
| Produksi (Linux) — cron | `* * * * * cd /path/to/aplikasi-klien && php artisan schedule:run >> /dev/null 2>&1` |
| Produksi (Linux) — alternatif | `* * * * * cd /path/to/aplikasi-klien && php artisan sso:sync >> /dev/null 2>&1` |
| Produksi (Windows) | Task Scheduler: `php.exe artisan schedule:run`, trigger tiap 1 menit, *Start in* = folder aplikasi |

Tanpa scheduler, CRUD user tetap normal tetapi baris outbox menumpuk sebagai `pending`
(tidak ada data hilang) dan baru terkirim saat `sso:sync` dijalankan manual. Verifikasi:

```bash
php artisan schedule:list     # harus muncul baris sso:sync + Next Due
php artisan schedule:run      # uji sekali jalan → Running ["artisan" sso:sync] ... DONE
php artisan sso:sync --status # ringkasan antrean
```

`withoutOverlapping()` memakai cache lock (default `CACHE_STORE=database`), jadi hanya satu
`sso:sync` berjalan pada saat bersamaan. `runInBackground()` opsional — tanpa itu pun
command selesai dalam hitungan detik karena dibatasi `--limit`.

Perilaku per baris outbox:

| Hasil SSO | Status baris | Tindakan berikutnya |
|---|---|---|
| `2xx` | `done` | `sso_id`/`sso_sync_version` disimpan ke user lokal; baris selesai |
| `409 conflict` / `409 identity_exists` | `conflict` | detail respons disimpan di `last_response`; tidak di-retry — selesaikan di dashboard SSO / rapikan data lokal |
| `0` (koneksi/timeout), `401`, `403`, `408`, `425`, `429`, `5xx` | kembali `pending` | `attempts+1`, `available_at = now + backoff` (30s·2^(n-1), maks 30 menit, atau `Retry-After`); **Idempotency-Key sama**; retry berlanjut sampai SSO kembali |
| `404`, `422`, lainnya | `failed` | tidak di-retry; perbaiki data lalu buat perubahan baru |

Detail penting:

- **Klaim atomik**: baris `pending` diubah ke `processing` (dengan `attempts+1` dan
  visibility timeout 5 menit) sebelum dikirim, sehingga dua worker tidak memproses baris
  yang sama. Bila worker mati di tengah jalan, baris otomatis diambil alih setelah
  5 menit — event tidak hilang.
- **Urutan per user**: baris lebih baru untuk user yang sama tidak dikirim selama masih
  ada baris lebih lama yang `pending`/`processing`.
- **Token** `client_credentials` di-cache 55 menit (`sso_user_sync_token`); kegagalan
  tidak di-cache. `401` memicu refresh token sekali lalu ulang dengan key yang sama.
- **Anti-duplikasi/koalesensi** (hanya untuk baris `pending` dengan `attempts = 0`):
  - create + update → payload `create` disegarkan (snapshot penuh)
  - create + delete → baris `create` dihapus (belum pernah terkirim)
  - update + update → `changes` digabung
  - update + delete → baris `update` diubah menjadi `delete`
  - baris yang sudah `processing`/pernah dicoba tidak pernah diubah; perubahan
    berikutnya menjadi baris baru agar Idempotency-Key tetap konsisten
- **Logging**: setiap hasil dicatat (`SSO sync sukses`, `SSO sync gagal, dijadwalkan ulang`,
  `SSO sync konflik`, `SSO sync gagal permanen`) beserta `outbox_id`, `user_id`,
  `operation`, `attempts`, dan status HTTP.

### 1.6 Callback login SSO di client

Saat callback OAuth / login token, lookup user lokal berurutan:
`sso_id` → fallback `nik` → fallback `email`. Tulis hasilnya di dalam
`User::withoutSsoSync(...)` agar data yang berasal dari SSO tidak memantul balik ke outbox:

```php
$localUser = User::withoutSsoSync(function () use ($ssoUser) {
    $user = ! empty($ssoUser['id']) ? User::where('sso_id', $ssoUser['id'])->first() : null;
    $user ??= User::where('nik', $ssoUser['nik'] ?? null)->first();
    $user ??= ! empty($ssoUser['email']) ? User::where('email', $ssoUser['email'])->first() : null;

    if ($user) {
        $user->update([
            'sso_id' => $ssoUser['id'] ?? $user->sso_id,
            'sso_sync_version' => $ssoUser['sync_version'] ?? $user->sso_sync_version,
            'sso_synced_at' => now(),
            'name' => $ssoUser['name'],
            'email' => $ssoUser['email'] ?? $user->email,
            'username' => $ssoUser['username'] ?? $user->username,
        ]);

        return $user;
    }

    return User::create([
        'sso_id' => $ssoUser['id'] ?? null,
        'sso_sync_version' => $ssoUser['sync_version'] ?? null,
        'sso_synced_at' => now(),
        'nik' => $ssoUser['nik'] ?? null,
        'name' => $ssoUser['name'],
        'email' => $ssoUser['email'] ?? null,
        'username' => $ssoUser['username'] ?? null,
        'password' => bcrypt(Str::random(32)),
    ]);
});
```

### 1.7 Konsekuensi yang perlu disepakati

- **Tidak ada HTTP di request pengguna**: perubahan user hanya menulis 1 baris outbox.
  Pengiriman terjadi di command terjadwal, jadi latensi CRUD lokal tidak terpengaruh SSO.
- **Eventual consistency**: user baru muncul di SSO paling lambat satu siklus scheduler
  (default tiap menit) setelah `sso:sync` berhasil.
- **Tahan gangguan**: bila SSO mati, event tetap tersimpan di outbox dan dicoba ulang
  otomatis hingga SSO kembali. Perubahan yang sama tidak dikirim berulang karena
  Idempotency-Key persisten per baris.
- **Tidak ada pull dua arah**: perubahan yang dibuat di SSO tidak otomatis masuk ke client.
  User SSO tetap dikenali saat login lewat callback (`sso_id` → `nik` → `email`).
- **Konflik (`409`)** tidak diselesaikan client: selesaikan di dashboard SSO
  (SSO → Sinkronisasi → Konflik) / rapikan data lokal, lalu jalankan `sso:sync` lagi.
- **Operasional**: pantau `php artisan sso:sync --status` atau tabel `sso_sync_outbox`;
  baris `conflict`/`failed` butuh tindakan, baris `pending` dengan `attempts` naik berarti
  SSO sedang bermasalah (cek `last_error` dan `storage/logs/laravel.log`).

---

## 2. Opsional: pull berkala (tidak dipakai secara default)

Bila client memang butuh menarik perubahan dari SSO (mis. laporan atau aplikasi read-only),
kontrak `GET /api/sync/users?cursor=...` tersedia di
[docs/sync-integration-guide.md](../sync-integration-guide.md). Aturan yang wajib dijaga:

- **Pull tidak boleh membuat outbox**: bungkus semua penulisan hasil pull dengan
  `User::withoutSsoSync(...)` (atau `saveQuietly()`).
- **Pencocokan user**: `sso_id` → fallback `nik` → fallback `email`; idempotent per
  `sso_sync_version`; tombstone → soft delete lokal.
- **Jangan menimpa field lokal yang outbox-nya masih pending**: biarkan server mendeteksi
  bentrok lewat `409 conflict` — itulah jalur amannya.
- Password lokal user hasil SSO: isi password acak (tidak bisa login password lokal).
  Password dari kedua sisi **tidak pernah** ikut payload sync.

---

## 3. Troubleshooting

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| Perubahan lokal tidak terkirim | `SSO_SYNC_ENABLED` belum `true`, trait belum dipakai, scheduler/cron belum terpasang | Cek `.env`, `use SyncsSsoUser`, jalankan `php artisan schedule:work` (dev) atau pasang cron `schedule:run` (prod), lalu `php artisan sso:sync` |
| Antrean `pending` tidak berkurang sendiri | Cron/scheduler belum jalan (queue worker tidak diperlukan) | `php artisan schedule:list`, lalu `php artisan schedule:run` untuk uji sekali jalan |
| Baris outbox `pending` dengan `attempts` naik | SSO mati / kredensial salah / flag belum aktif | Lihat `last_error`; perbaiki penyebab; event akan terkirim otomatis |
| `401 unauthenticated` terus | Secret salah / token user biasa | Pastikan `client_credentials` form-encoded, secret dari `.env` tanpa spasi |
| `403 sync_disabled` | Admin belum mengaktifkan sync / baru menonaktifkan | Cek menu Klien Sinkronisasi di SSO |
| `403 sync_forbidden` | Flag operasi belum diberikan | Aktifkan `can_create_users`/`can_update_users`/`can_delete_users` sesuai kebutuhan |
| `409 identity_exists` | NIK/username/email sudah dipakai user lain di SSO | Petakan/rapikan data lokal, lalu edit ulang user (baris baru akan dibuat) |
| `409 conflict` | Field yang sama diubah di SSO dan client | Selesaikan di SSO → Sinkronisasi → Konflik, lalu edit ulang user di client |
| `422 validation_failed` | Role/unit belum ada di SSO atau payload tidak valid | Perbaiki data lokal (mis. buat role/unit yang sama di SSO) lalu edit ulang user |
| Baris `processing` lama | Worker mati di tengah pengiriman | Otomatis dikembalikan ke `pending` setelah 5 menit; jalankan `sso:sync` lagi |
| User dari SSO memantul ke outbox | Callback/login menulis user tanpa menekan outbox | Bungkus penulisan dengan `User::withoutSsoSync(...)` |
| `php artisan sso:sync` bilang "Antrean SSO kosong" padahal ada user baru | `SSO_SYNC_ENABLED=false` saat user dibuat (trait tidak menulis outbox) | Set `true` lalu buat perubahan kecil pada user untuk meng-enroll |
