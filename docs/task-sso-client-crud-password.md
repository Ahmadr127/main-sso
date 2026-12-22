# Task â€” Paritas Client SSO: CRUD User/Departemen + Password Terpusat

> Dibuat: 2026-12-22
> Acuan kontrak: `main-sso/resources/views/sso/integration-guide.blade.php` (K1â€“K12, Â§3.1, Â§3.2, Â§5.9, Â§5.10, Â§8)
> dan `main-sso/docs/sync-integration-guide.md`.
> Status hub: `POST /api/sync/password` (Cara 1) + `POST /api/sync/password/reset` (admin,
> flag `can_reset_passwords`) sudah ada + teruji (`tests/Feature/PasswordSyncTest.php`, 11 test lulus).

## Ringkasan Kondisi Saat Ini

| App | CRUD User | CRUD Departemen/Unit | Password (Cara 1) | Catatan |
|---|---|---|---|---|
| `main-sso` (hub) | âœ… | âœ… | âœ… | `PasswordController::update` + `reset`, route `POST /api/sync/password` & `/password/reset`, panduan Â§3.1 + Â§3.2 + Â§5.9 + Â§5.10 |
| `asset_it` | âœ… resource penuh | âœ… resource penuh | âœ… `ProfileController::updatePassword` â†’ SSO | Referensi implementasi |
| `helpdesk_api` | âœ… | âœ… | âœ… `SsoPasswordService` (API + web settings) | â€” |
| `agenda-rapat-rs` | âœ… | âœ… | âœ… `Auth\PasswordController` â†’ SSO; admin reset via `SsoPasswordService::reset()` | Create tanpa password (hash acak), form create + halaman ganti password sudah SSO |
| `serah-terima-asset` | âœ… CRUD penuh (`UserController` + `UserService`) | âœ… CRUD penuh (`DepartmentController` + permission `manage_departments`) | âœ… `ProfileController::updatePassword` + reset admin (`SsoPasswordService::reset`) | Client terdaftar di hub + `.env` terisi + E2E lulus |
| `pum` | âœ… CRUD ada, tanpa password lokal | âœ… `organization-units` CRUD (hierarki, tidak diubah) | âœ… `ProfileController` + `SsoPasswordService` (`change` + `reset`) | Halaman profil baru + tautan dropdown |
| `supplychain` | âœ… CRUD ada, tanpa password lokal | âœ… `departments` + `units` CRUD (tidak diubah) | âœ… `ProfileController::updatePassword` + `SsoPasswordService` (`change` + `reset`) | Form password di `profile/index.blade.php` |

## Ketetapan yang Dipakai (tidak boleh dilanggar)

- **K1** Role lokal tidak pernah disinkronkan.
- **K2** Password hanya SSO â†’ client. Client **tidak pernah** `Hash::make` untuk
  perubahan password self-service. Perubahan password lewat
  `POST /api/sync/password` (butuh `current_password`), lalu simpan
  `data.password` + `data.sync_version` dari respons.
- **K11** Soft delete = tombstone; pencocokan user pakai `withTrashed()`.
- Â§8: user terhapus yang dibuat ulang harus `restore()`, bukan ganti username.

---

## Task A â€” `serah-terima-asset`

### A1. CRUD Departemen (tabel `departments` sudah ada, belum ada UI)
- [x] Permission baru `manage_departments` (seeder + migration idempoten untuk DB existing),
      diberikan ke role `admin`.
- [x] `DepartmentController` resource: `index` (search + filter `is_active` + `withCount('users')`),
      `create`, `store`, `edit`, `update`, `destroy` (tolak hapus bila masih dipakai user).
- [x] Route `Route::resource('departments', ...)` di dalam `permission:manage_departments`.
- [x] View `departments/index|create|edit` memakai komponen yang sudah ada
      (`x-card`, `x-table`, `x-input`) + konfirmasi hapus.
- [x] Menu sidebar `config/menu.php`: item "Departemen" (grup Data Master) â†’ `departments.index`.
- [x] Validasi: `code` unik nullable, `name` wajib, `is_active` boolean.

### A2. CRUD User penuh
- [x] Tambah route `users.create|store|destroy` (saat ini hanya `index|edit|update`).
- [x] `UserController`: `create`, `store`, `destroy`; `edit`/`update` ikut menyunting
      `department_id` (sekarang hanya role + status).
- [x] `app/Http/Requests/User/Update.php`: tambah `department_id` (nullable, exists),
      tetap **tanpa** field identitas/password (identitas milik SSO).
- [x] `users/index.blade.php`: tombol "Tambah User" + aksi "Hapus" (kecuali diri sendiri),
      kolom unit ambil dari `department`.
- [x] `users/edit.blade.php`: dropdown Departemen (opsional) di samping Role & Status.
- [x] `UserService`: `createUser`, `destroyUser` (tolak hapus diri sendiri), catat activity log.
- [x] Hapus teks sisa `db_user` di view (`users/index`, `users/edit`) â†’ ganti "main-sso".
- [x] Password pada form admin: **jangan** diisi manual. User baru dibuat tanpa password
      lokal (acak) dan kredensial mengikuti SSO saat sync/login. (Lihat Keputusan Terbuka #1.)
- [x] Tambahan: kartu "Reset Password" di `users/edit` â†’ `POST users/{user}/reset-password`
      â†’ `SsoPasswordService::reset()` (butuh flag `can_reset_passwords`).

### A3. Verifikasi
- [x] `php artisan route:list --path=departments` dan `--path=users` lengkap (6 + 7 route).
- [x] `php artisan migrate` + seeder permission di DB dev.
- [x] CRUD departemen & user berjalan; hapus user/departemen yang masih terpakai ditolak
      (smoke test DB dev dalam transaksi rollback: store/update/delete/guard + render 6 view).
- [x] E2E password ke hub (setelah client terdaftar di Main SSO + `.env` terisi):
      `change()` password lama salah â†’ `invalid_current_password` (data lokal tetap);
      password benar â†’ hash lokal cocok, `sso_sync_version` 1â†’2;
      `reset()` (flag `can_reset_passwords` aktif) â†’ sukses, `sso_sync_version` 3, hash cocok.

---

## Task B â€” `pum`

### B1. Halaman Profil + Ubah Password (Cara 1)
- [x] `SsoPasswordService` (sama seperti `helpdesk_api` / `asset_it`): ambil token
      `client_credentials` (cache `sso_sync_token`), `POST /api/sync/password`,
      simpan `password` + `sso_sync_version`. Termasuk `reset()` (admin).
- [x] `ProfileController` + route `GET /profile` dan `PUT /profile/password`
      (saat ini PUM belum punya halaman profil sama sekali).
- [x] View `profile/index.blade.php`: identitas read-only (dari SSO) + form
      password lama / baru / konfirmasi + catatan "dikelola di Main SSO".
- [x] Tautan "Profil" di dropdown user pada `layouts/app.blade.php`.
- [x] Validasi `password` min 6 + `confirmed` (selaras SSO).

### B2. CRUD User â€” lepas password lokal
- [x] `UserController::store` / `update`: hapus `Hash::make`; kolom password di
      form create/edit diganti info "password dikelola di SSO".
      (Create memakai hash acak `Str::random(48)` agar kolom NOT NULL terisi tapi tak bisa login.)
- [x] Pastikan user baru hasil create tetap bisa login (lihat Keputusan Terbuka #1):
      reset password admin dari `users/edit` â†’ `POST users/{user}/reset-password`.
- [x] `organization_unit` tetap memakai `organization-units` yang ada; tidak perlu tabel baru.
- [x] Tambahan: `UserImportController` tidak lagi memakai password default `rsazra`
      (pakai hash acak).

### B3. Verifikasi
- [x] Ubah password dari profil â†’ sukses di SSO, hash lokal ikut terbarui, `sso_sync_version` naik
      (E2E ke hub berjalan: `sync_version` 1â†’2, hash cocok).
- [x] Password lama salah â†’ 422 dari SSO ditampilkan di form, data lokal tidak berubah.
- [x] CRUD user tanpa password tetap jalan (smoke test transaksi rollback + render view).
- [x] Reset password admin lewat SSO sukses (`sync_version` naik, hash lokal cocok).

---

## Task C â€” `supplychain`

### C1. Halaman Profil + Ubah Password (Cara 1)
- [x] `SsoPasswordService` (pola sama). Termasuk `reset()` (admin).
- [x] `ProfileController::updatePassword` + route `PUT /profile/password`
      (route `GET /profile` sudah ada, view `profile/index.blade.php` sudah ada).
- [x] Form password di `profile/index.blade.php` (lama / baru / konfirmasi) + catatan SSO.

### C2. CRUD User â€” lepas password lokal
- [x] `UserController::store` / `update`: hapus `Hash::make`; field password di
      `users/_form.blade.php` diganti info "dikelola di SSO".
- [x] Departemen tetap lewat pivot `department_user` (primary) â€” tidak diubah.
      (Nama tabel pivot aktual: `user_departments`.)
- [x] Tambahan: kartu "Reset Password" di `users/edit` + route `users.password.reset`;
      `UserImportController` tidak lagi memakai password default `rsazra`.

### C3. Verifikasi
- [x] Sama dengan B3 (E2E ke hub: `sync_version` naik, hash lokal cocok; password salah ditolak;
      reset admin sukses; render 4 view OK).

---

## Task D â€” Konsistensi lintas client (opsional, setelah Aâ€“C)

- [x] `agenda-rapat-rs`: admin reset password (`UserController::updatePassword`)
      dialihkan ke SSO lewat `SsoPasswordService::reset()` (tanpa `Hash::make`),
      validasi min 6, pesan error Indonesia, tanpa `sso_id` â†’ error jelas.
- [x] `agenda-rapat-rs`: create user tanpa field password (`Str::random(48)` hash acak,
      bukan default `rsazra2026`); form create + halaman ganti password + catatan
      form update-password profil sudah SSO.
- [x] `agenda-rapat-rs` verifikasi: `UserAccountTest` (10 lulus; 1 gagal pre-existing
      `manager can delete account but employee remains` â€” juga gagal di kode asli),
      `PasswordUpdateTest` ditulis ulang pakai `Http::fake` â†’ 2 lulus (11 assertions).
      Total suite: tidak ada kegagalan baru vs baseline (hanya 25â†’29 pre-existing yang
      sama, beda satu test `AttendanceRemovalTest` flaky).
- [x] `asset_it`: `SsoPasswordService` baru (`change` + `reset`, set
      `must_change_password=false`, `password_changed_at`); `ProfileController`
      direfactor memakai service; `UserController` tanpa password lokal
      (`Hash::make(Str::random(48))`) + `resetPassword` + route
      `POST users/{user}/reset-password` (`users.password.reset`); view
      `users/create` + `users/edit` (kartu Reset Password + status SSO).
- [x] `asset_it`: `.env` diisi `SSO_BASE_URL/CLIENT_ID/CLIENT_SECRET/REDIRECT_URI/SYNC_ENABLED/DEFAULT_ROLE`
      + `.env.example` ditambah blok SSO (kredensial kosong, sync off);
      client `asset_it` terdaftar di hub (redirect `http://127.0.0.1:8007/auth/sso-callback`).
- [x] `asset_it` verifikasi: smoke test rollback (store tanpa password, update abaikan
      password kosong, reset tanpa `sso_id` â†’ error, render 4 view) **ALL OK**;
      E2E change (hash cocok, `sync_version` 1â†’2), reset flag off â†’ `sync_forbidden`,
      reset flag on â†’ ok `sync_version` 3.
- [x] Update `main-sso/docs/sync-integration-guide.md` Â§7 (pemetaan per client) untuk
      client baru yang ikut pola ini (`serah-terima-asset`, `asset_it`).

---

## Catatan Sisa (di luar scope Task D, perlu keputusan lanjutan)

- **Route scaffolding register / forgot-password / reset-password masih aktif** di
  `agenda-rapat-rs` (`routes/auth.php`), `pum`, dan `supplychain`
  (`routes/web.php`) dan masih memakai `Hash::make` lokal â€” bertentangan dengan K2
  secara teknis. Tautan ke halaman tersebut sudah dikomentari di
  `resources/views/auth/login.blade.php` sehingga tidak dapat diakses dari UI,
  dan tes bawaan (`RegistrationTest`, `PasswordResetTest` di agenda-rapat-rs) masih
  lulus. Perlu keputusan: hapus route + view + tesnya, atau arahkan ke SSO.
- `asset_it` scheduler sudah menjalankan `sso:sync` tiap menit (`routes/console.php`),
  jadi tidak perlu perubahan tambahan saat deploy.
- `helpdesk_api` belum diaudit untuk Task D (masih di luar scope permintaan).

---

## Keputusan Terbuka

1. **Password awal untuk user yang dibuat admin (create user).** â€” **DIPUTUSKAN: (b)**
   Ditambahkan endpoint SSO khusus admin `POST /api/sync/password/reset` dengan flag
   terpisah `can_reset_passwords` (tanpa `current_password`, teraudit sebagai
   `user.password_reset`). Client memakai `SsoPasswordService::reset()` setelah akun
   tertaut (`sso_id` terisi). Flag default **off** â€” admin SSO harus mengaktifkannya per
   client di menu Klien Sinkronisasi.
2. **Cakupan "departemen" di `pum` dan `supplychain`.** â€” **DIPUTUSKAN: dibiarkan
   apa adanya.** Keduanya sudah punya CRUD unit/departemen sendiri (PUM:
   `organization_units` hierarki; supplychain: `departments` + `units` + pivot
   `user_departments`). Implementasi hanya menambah halaman profil + password +
   melepas password lokal; struktur unit/departemen tidak disederhanakan.
3. **`serah-terima-asset` belum terdaftar sebagai client di Main SSO.** â€”
   **DIPUTUSKAN: didaftarkan sekarang.** Client terdaftar di hub
   (redirect URI `http://127.0.0.1:8006/auth/sso-callback`, `sync/create/update/delete`
   aktif, `can_reset_passwords` default off), `.env` diisi `SSO_*`, E2E lulus.
   `asset_it` juga didaftarkan (redirect `http://127.0.0.1:8007/auth/sso-callback`)
   dan `.env`/`.env.example` diisi.
