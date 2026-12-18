# Laravel Starterpack: Auth, Role & Permission

Starterpack Laravel ini menyediakan fitur otentikasi (login/register/logout) serta manajemen role dan permission berbasis middleware. Cocok untuk memulai project Laravel yang membutuhkan sistem user management dan kontrol akses.

## Fitur

- **Authentication**: Login, Register, Logout
- **Manajemen User**: CRUD user, filter & pencarian
- **Role & Permission**: CRUD role & permission, assign ke user
- **Proteksi Route**: Middleware berbasis permission
- **OAuth2 Signing Keys**: generate/view/rotate/revoke RSA key Passport dari dashboard (tanpa CLI)
- **Audit Log**: append-only, dengan sanitasi secret & tampilan diff
- **Riwayat Perubahan User**: timeline perubahan per user dari `audit_logs`
- **Sinkronisasi User dua arah**: Sync API (pull/push, optimistic locking, konflik, idempotency) — lihat [docs/sync-integration-guide.md](docs/sync-integration-guide.md)
- **UI Sederhana**: Blade + Tailwind, siap dikembangkan

## Catatan Perilaku (terbaru)

- Registrasi publik **mengabaikan `role_id` dari request** dan selalu mendapat role default `user` (non-privileged).
- Login web & API dibatasi **5 percobaan/menit** per kombinasi login+IP (HTTP 429).
- User tanpa role mendapat **403** pada route ber-permission (bukan error 500).
- Import user tidak lagi memakai password default hardcoded: pakai `SSO_IMPORT_PASSWORD`, atau password acak per user bila kosong.
- **Sebelum menjalankan migration unique NIK di data existing**, jalankan `php artisan sso:normalize-users` (dan `--fix` / `--clear-duplicates` bila perlu) — lihat [docs/task-pengembangan-sso.md](docs/task-pengembangan-sso.md) `DATA-01`.

## Instalasi

1. **Clone repository**
    ```
    git clone <repo-url>
    cd <nama-folder>
    ```

2. **Install dependency**
    ```
    composer install
    npm install && npm run dev
    ```

3. **Copy file environment**
    ```
    cp .env.example .env
    ```

4. **Generate key**
    ```
    php artisan key:generate
    ```

5. **Atur koneksi database**  
    Edit `.env` dan sesuaikan DB_DATABASE, DB_USERNAME, DB_PASSWORD.

6. **Migrasi & seeder**
    ```
    php artisan migrate --seed
    ```
    Pada data existing, normalisasi NIK dulu: `php artisan sso:normalize-users --fix --clear-duplicates`.

7. **Signing key OAuth2** — buat dari dashboard (**SSO → Signing Keys → Generate**), atau via CLI lalu adopsi:
    ```
    php artisan passport:keys
    php artisan sso:keys:sync
    ```
    Tanpa file key, endpoint `/oauth/*` mengembalikan **503** sampai key tersedia. `APP_KEY` Laravel tetap dikelola via `key:generate` (CLI), bukan dashboard.

8. **Jalankan server**
    ```
    php artisan serve
    ```

## Akun Default

Setelah seeding, tersedia akun admin:
- **Email**: `admin@example.com`
- **Password**: `password` (ubah di database jika perlu)

## Struktur Fitur

- **routes/web.php**  
  Routing otentikasi, dashboard, user, role, permission, dengan proteksi middleware.
- **database/seeders/DatabaseSeeder.php**  
  Seeder untuk role, permission, dan user admin.
- **resources/views/users/index.blade.php**  
  Halaman kelola user, filter, dan aksi.
- **resources/views/components/table-filter.blade.php**  
  Komponen filter tabel (search, date, reset, dsb).

## Permission Baru

Permission berikut ter-seed idempotent ke role `admin` (dapat dijalankan ulang tanpa duplikasi):

| Permission | Kegunaan |
|---|---|
| `manage_keys` | Kelola OAuth2 signing keys (generate/rotate/revoke) |
| `view_audit_logs` | Melihat Audit Log global |
| `view_user_history` | Melihat riwayat perubahan per user |
| `manage_sync` | Mengatur sinkronisasi client & menyelesaikan konflik |

## Verifikasi

```
composer test
```

Test memakai SQLite in-memory dan direktori key sementara — tidak menyentuh `storage/oauth-*.key` nyata.

## Dokumentasi

- [docs/README.md](docs/README.md) — indeks dokumen pengembangan
- [docs/analisis-dan-rancangan-sso.md](docs/analisis-dan-rancangan-sso.md) — rancangan teknis
- [docs/task-pengembangan-sso.md](docs/task-pengembangan-sso.md) — backlog, dependensi, dan progres implementasi
- [docs/sync-integration-guide.md](docs/sync-integration-guide.md) — kontrak Sync API untuk aplikasi client
- [SSO_INTEGRATION.md](SSO_INTEGRATION.md) — panduan integrasi login SSO untuk client

## Manajemen Role & Permission

- Tambahkan/ubah role & permission di menu Role dan Permission.
- Assign role ke user saat create/edit user.
- Middleware:  
  - `permission:manage_users`  
  - `permission:manage_roles`  
  - `permission:manage_permissions`

## Kustomisasi

- Tambahkan field user, role, atau permission sesuai kebutuhan.
- Modifikasi tampilan di folder `resources/views/`.
- Tambahkan fitur lain sesuai kebutuhan project.

## Kontribusi

Pull request & issue sangat terbuka untuk pengembangan starterpack ini.

---

**Happy Coding!**
