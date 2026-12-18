# Task Pengembangan SSO

Dokumen ini adalah backlog task terstruktur berdasarkan prioritas untuk pengembangan `main-sso`.
Rancangan teknis lengkap ada di [analisis-dan-rancangan-sso.md](analisis-dan-rancangan-sso.md).

- Basis analisis: branch `refactor-sso`, commit `eafda3b`
- Tanggal: 18 Desember 2026
- Status: **Implementasi berjalan (18 Desember 2026)** — P0, Fase 1 (Audit/Riwayat), dan Fase 2 (Signing Key) selesai & teruji (25 test lulus). Fase 3 (Sync) kode + `SyncApiTest` (9 test) + panduan integrasi selesai; client kit referensi tersedia sebagai template — pilot di aplikasi client, runbook, dan hardening masih pending. Belum di-commit.

## Cara Pakai

- **Prioritas**
  - **P0** — prasyarat wajib; kerjakan lebih dulu karena memblokir kualitas/keamanan task lain.
  - **P1** — fokus pengembangan utama (Audit Log, Riwayat User, Signing Key, Sinkronisasi User).
  - **P2** — pendukung rilis: hardening, dokumentasi, rollout, dan pelengkap opsional.
  - **P3** — backlog pengembangan lanjutan; tidak dikerjakan pada iterasi ini.
- **Estimasi** dalam orang-hari (indikatif, perlu dikalibrasi tim).
- **Definisi Selesai (DoD) umum** untuk setiap task: kode sesuai pola proyek, migration dapat di-rollback, test relevan lulus, tidak ada secret di log/audit, audit event tercatat bila task menghasilkan aktivitas penting, dan dokumen terkait diperbarui.
- Urutan pengerjaan mengikuti dependensi; task tanpa dependensi boleh dikerjakan paralel.

## Ringkasan Prioritas

| Prioritas | Fase | Task | Jumlah | Estimasi |
|---|---|---|---|---|
| P0 | 0 — Prasyarat & keamanan dasar | `QA-01`, `SEC-01`, `DATA-01` | 3 | 5 hari |
| P1 | 1 — Audit Log & Riwayat User | `AUD-01`…`AUD-03`, `HIST-01`, `UI-01`, `UI-02`, `QA-02` | 7 | 14 hari |
| P1 | 2 — Manajemen Signing Key | `KEY-01`…`KEY-04` | 4 | 8,5 hari |
| P1 | 3 — Sinkronisasi Data User | `SYNC-01`…`SYNC-10` | 10 | 29 hari |
| P2 | 4 — Hardening, dokumentasi, rollout | `SEC-02`, `DOC-01`, `ROLL-01` | 3 | 6,5 hari |
| P2 | Pendukung opsional | `KEY-05` | 1 | 2 hari |
| **Total inti (P0–P2 tanpa opsional)** | | **27 task** | | **63 orang-hari** |

## Progres Implementasi (18 Desember 2026)

| Task | Status | Bukti |
|---|---|---|
| `QA-01` | ✅ Selesai | `composer test`; 25 test lulus; key path temp di `tests/TestCase.php` |
| `SEC-01` | 🔶 4/5 | Registrasi abaikan `role_id`, rate limit web+API, 403 tanpa role, password import acak (`SecurityTest`). Sisa: catatan changelog/README |
| `DATA-01` | 🔶 Command siap | `sso:normalize-users` tersedia; belum dijalankan di staging/produksi, keputusan duplikat belum tertulis |
| `AUD-01`…`AUD-03`, `HIST-01`, `UI-01`, `UI-02` | ✅ Selesai (audit failure-isolation & test 50 record belum) | `AuditLogTest` (6 test) lulus |
| `QA-02` | 🔶 2/4 | Sanitasi & 403 teruji; test jalur import/org-member + CI Fase 1 menunggu `SyncApiTest` |
| `KEY-01`…`KEY-04` | ✅ Selesai kecuali runbook & uji konkurensi | `SigningKeyTest` (8 test) lulus |
| `SYNC-01` | ✅ Selesai (review pemilik client belum) | `docs/sync-integration-guide.md` |
| `SYNC-02`…`SYNC-06` | ✅ Selesai & teruji | `SyncApiTest` (9 test, 329 assertions) lulus; migration PostgreSQL & uji konkurensi bersamaan belum |
| `SYNC-07` | ✅ Selesai & teruji | Field aditif `/api/user`; test kontrak `/api/login` + `/api/user` di `SyncApiTest` |
| `SYNC-08` | 🔶 Diterapkan di PUM (Transactional Outbox) | `docs/client-sync-kit/` (README + trait `SyncsSsoUser` + `SsoSyncOutbox` + `SsoSyncService` + `SsoSyncCommand` + migration outbox + skeleton `SsoSyncClient`); PUM memakai outbox + `sso:sync` — create/update/delete terbukti terkirim ke SSO, retry saat SSO mati terbukti |
| `SYNC-09` | 🔶 Sebagian | Skenario inti teruji di `SyncApiTest`; failure injection penuh (timeout-ber-commit, 5xx berulang, konkurensi) belum |
| `SYNC-10`, `KEY-05`, `SEC-02`, `DOC-01`, `ROLL-01` | ⏳ Pending | Pilot satu client & runbook, hardening, rollout bertahap |

> Checkbox hanya dicentang bila terbukti dari kode dan/atau test yang lulus pada 18 Desember 2026.
| P3 | Backlog lanjutan | `OPT-01`…`OPT-05` | 5 | belum diestimasi |

## Matriks Ketertelusuran Fokus → Task

| Fokus pengguna | Task utama | Task pendukung |
|---|---|---|
| 1. Generate Key | `KEY-01`, `KEY-02`, `KEY-03`, `KEY-04` | `AUD-01`, `SEC-02`, `DOC-01`, `KEY-05` (P2), `OPT-03` (P3) |
| 2. Audit Log | `AUD-01`, `AUD-02`, `AUD-03`, `UI-01`, `QA-02` | `SEC-01`, `SEC-02`, `DOC-01`, `OPT-01` (P3) |
| 3. Sinkronisasi Data User | `SYNC-01`…`SYNC-10` | `DATA-01`, `SYNC-07`, `SEC-02`, `ROLL-01`, `OPT-02`/`OPT-05` (P3) |
| 4. Riwayat Perubahan User | `HIST-01`, `UI-02` | `AUD-01`, `AUD-03`, `UI-01`, `QA-02` |
| Prasyarat & keamanan | `QA-01`, `SEC-01`, `DATA-01` | `SEC-02` |

## Hal yang Tidak Diduplikasi

- Tidak membuat modul baru untuk manajemen SSO client; cukup perluas `SsoClientController` (`KEY-05`).
- Tidak membuat tabel riwayat user terpisah; riwayat user adalah tampilan terfilter dari `audit_logs`.
- Tidak mengganti RBAC, layout, komponen filter, atau menambah framework frontend/package audit baru.
- Tidak mengubah alur OAuth2 Authorization Code Grant maupun bentuk respons `/api/user` secara breaking.

---

## Fase 0 — Prasyarat & Keamanan Dasar (P0)

| ID | Task | Prioritas | Dependensi | Estimasi |
|---|---|---|---|---|
| `QA-01` | Baseline test & kesiapan CI | P0 | – | 1,5 hari |
| `SEC-01` | Tutup eskalasi role registrasi, rate limit login, null-safe permission | P0 | `QA-01` | 2 hari |
| `DATA-01` | Audit & normalisasi data user untuk unique NIK | P0 | – | 1,5 hari |

### `QA-01` — Baseline Test & Kesiapan CI
- **Prioritas:** P0 · **Fase:** 0 · **Estimasi:** 1,5 hari · **Dependensi:** –
- **Ruang lingkup:** Pastikan test suite dapat berjalan (SQLite in-memory sesuai `phpunit.xml`), buat helper test untuk Passport key path sementara (`Passport::loadKeysFrom()` ke direktori temp test), tambahkan feature test dasar untuk login, akses route ber-permission, dan pembuatan client. Tambahkan script CI (atau minimal perintah `composer test` terdokumentasi) dan cek kompatibilitas migration di SQLite vs PostgreSQL.
- **Kriteria selesai:**
  - [x] `php artisan test` berjalan dan lulus dengan test fitur dasar (bukan hanya ExampleTest).
  - [x] Test tidak menyentuh `storage/oauth-*.key` nyata.
  - [x] Diketahui dan terdokumentasi bagian migration/query yang spesifik PostgreSQL (mis. `ilike`, `CONCAT`) yang perlu diperhatikan saat menulis test.
  - [x] CI atau perintah verifikasi standar tersedia di dokumentasi.

### `SEC-01` — Keamanan Dasar Autentikasi & Otorisasi
- **Prioritas:** P0 · **Fase:** 0 · **Estimasi:** 2 hari · **Dependensi:** `QA-01`
- **Ruang lingkup:**
  - Registrasi publik tidak boleh menerima `role_id` bebas: keputusan produk — tutup route `/register` publik **atau** paksa role default non-privileged dan wajib aktivasi admin (pilihan default yang disarankan: tutup registrasi publik karena SSO dikelola admin).
  - Rate limit login web (`POST /login`) dan API (`POST /api/login`) — mis. 5 percobaan/menit per kombinasi login+IP — dengan respons 429 yang benar.
  - `User::hasPermission()`/`hasRole()` dan `CheckPermission` aman terhadap user tanpa role (403, bukan error 500).
  - Hapus/ubah password default `'rsazra'` pada import user menjadi password acak + rekomendasi reset/invite (minimal tidak lagi hardcoded); catat perubahan ini di dokumentasi import.
- **Kriteria selesai:**
  - [x] Request registrasi dengan `role_id` admin tidak dapat menghasilkan akun admin (route ditutup atau role diabaikan).
  - [x] Percobaan login berulang melewati batas mendapat HTTP 429 (web redirect dengan error / API JSON 429).
  - [x] User tanpa role mendapat 403 pada route ber-permission, bukan 500; ada test-nya.
  - [x] Tidak ada lagi password default hardcoded di `UserImportController`.
  - [x] Perubahan perilaku login/registrasi dicatat di changelog/README.

### `DATA-01` — Audit & Normalisasi Data User
- **Prioritas:** P0 · **Fase:** 0 · **Estimasi:** 1,5 hari · **Dependensi:** –
- **Ruang lingkup:** Buat command/laporan read-only untuk mendeteksi: NIK kosong/string kosong, NIK duplikat, email/username duplikat atau kosong, user dengan `role_id` tidak valid/null, `organization_unit_id` menggantung. Sepakati aturan pembersihan dengan pemilik data; normalisasi NIK kosong → `NULL`; siapkan skrip perbaikan data duplikat (bukan otomatis menimpa tanpa persetujuan).
- **Kriteria selesai:**
  - [ ] Laporan hasil audit data tersedia dan dijalankan pada data staging/produksi (hasil disimpan sebagai lampiran rilis, tidak berisi password).
  - [ ] NIK kosong sudah dinormalisasi menjadi `NULL`; duplikat NIK memiliki keputusan penyelesaian tertulis.
  - [ ] Disepakati bahwa migration unique index NIK (`SYNC-02`) aman dijalankan setelah pembersihan.

---

## Fase 1 — Audit Log & Riwayat Perubahan User (P1)

| ID | Task | Prioritas | Dependensi | Estimasi |
|---|---|---|---|---|
| `AUD-01` | Fondasi audit log (`audit_logs`, `AuditLogger`, permission) | P1 | `QA-01` | 2 hari |
| `AUD-02` | Instrumentasi autentikasi & OAuth | P1 | `AUD-01`, `SEC-01` | 2 hari |
| `AUD-03` | Instrumentasi CRUD user, import, role/permission, organisasi, SSO client | P1 | `AUD-01` | 3 hari |
| `HIST-01` | Pencatatan riwayat perubahan user (old/new, pelaku, sumber) | P1 | `AUD-01`, `AUD-03` | 2 hari |
| `UI-01` | Halaman Audit Log (filter, detail, diff) | P1 | `AUD-02`, `AUD-03`, `HIST-01` | 2 hari |
| `UI-02` | Halaman Riwayat Perubahan User | P1 | `HIST-01`, `UI-01` | 1,5 hari |
| `QA-02` | Test audit log & riwayat user | P1 | `UI-01`, `UI-02` | 1,5 hari |

### `AUD-01` — Fondasi Audit Log
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 2 hari · **Dependensi:** `QA-01`
- **Ruang lingkup:** Migration tabel `audit_logs` sesuai §5.2 rancangan; model `AuditLog` append-only (melarang update/delete); service `AuditLogger` dengan konteks actor/source/request (IP, user agent, request id), sanitasi field sensitif, pembatasan panjang nilai, helper untuk before/after; permission baru `view_audit_logs` dan `view_user_history` serta seeder idempotent yang memberikannya ke role `admin`.
- **Kriteria selesai:**
  - [x] Migration & model tersedia, rollback berjalan, index sesuai rancangan.
  - [x] `AuditLog::update()`/`delete()` ditolak (atau dicegah di level model) dan tidak ada route hapus.
  - [x] `AuditLogger` menyaring `password`, `remember_token`, `secret`, token, `Authorization`, `current_password`, private key — dibuktikan test.
  - [x] Permission baru ter-seed ke role admin tanpa duplikasi saat seeder dijalankan ulang.
  - [ ] Format metadata/konteks terdokumentasi di docblock service.

### `AUD-02` — Instrumentasi Autentikasi & OAuth
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 2 hari · **Dependensi:** `AUD-01`, `SEC-01`
- **Ruang lingkup:** Catat event login web sukses/gagal, login API sukses/gagal, logout, register (bila masih ada), serta event Passport `AccessTokenCreated`, `RefreshTokenCreated`, `AccessTokenRevoked` (verifikasi cakupan untuk authorization code, refresh, client credentials, personal access). Jangan pernah mencatat password atau nilai token. Pastikan login gagal tetap tercatat tanpa mengganggu respons/throttle.
- **Kriteria selesai:**
  - [x] Login web sukses/gagal, login API sukses/gagal, logout menghasilkan record audit dengan aktor/source/IP yang benar.
  - [x] Penerbitan/refresh/revoke token OAuth tercatat dengan `client_id` dan `user_id` (bukan nilai token).
  - [x] Password yang dicoba tidak tersimpan di kolom mana pun.
  - [ ] Kegagalan menulis audit tidak membocorkan stack trace ke user; tercatat di log aplikasi.

### `AUD-03` — Instrumentasi CRUD & Perubahan Konfigurasi
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 3 hari · **Dependensi:** `AUD-01`
- **Ruang lingkup:** Catat audit untuk CRUD user (create/update/delete), import user (ringkasan batch + perubahan per user), CRUD role & sinkronisasi permission role, CRUD permission, CRUD organization type/unit, tambah/hapus anggota & ganti kepala unit, serta pembuatan/penghapusan SSO client. `old_values`/`new_values` berisi nilai yang berubah saja (plus nama relasi bila relevan). Bungkus aksi + audit dalam transaksi bila memungkinkan.
- **Kriteria selesai:**
  - [x] Seluruh aksi pada ruang lingkup menghasilkan event audit dengan kategori, subjek, pelaku, dan diff yang benar.
  - [x] Perubahan role-permission tercatat lengkap (permission ditambah/dihapus).
  - [x] Import user tercatat sebagai event ringkasan (jumlah berhasil/gagal) dan perubahan tiap user tercatat sebagai `user.created`/`user.updated` dengan `source=import`.
  - [x] Secret client tidak pernah masuk audit (test).
  - [ ] Event yang gagal tersimpan bersama rollback perubahan datanya.

### `HIST-01` — Pencatatan Riwayat Perubahan User
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 2 hari · **Dependensi:** `AUD-01`, `AUD-03`
- **Ruang lingkup:** Pastikan **setiap** perubahan data user dari jalur mana pun (form admin, import, perubahan unit organisasi, API, dan nanti sync) tercatat sebagai event `user.created`/`user.updated`/`user.deleted` dengan `subject_type=user`, `subject_id=user.id`, `old_values`/`new_values` per field, `changed_fields`, pelaku, waktu, dan `source` (`web`, `import`, `api`, `sync`, `system`). Normalisasi tampilan relasi (`role` → `{id, name}`, `organization_unit` → `{id, name, code}`). Password hanya ditandai `password_changed: true`. Pusatkan perhitungan diff di satu tempat (observer/service) agar tidak ada jalur yang terlewat.
- **Kriteria selesai:**
  - [x] Create/update/delete user via form, import, dan perubahan keanggotaan unit semuanya menghasilkan riwayat dengan old/new yang benar.
  - [x] Perubahan password tidak menyimpan hash/password lama/baru; hanya flag.
  - [x] User tanpa perubahan nyata (save tanpa dirty) tidak menghasilkan record palsu.
  - [x] Sumber perubahan terisi benar untuk setiap jalur.
  - [ ] Query riwayat per user memakai index dan teruji untuk data kecil (≥ 50 record).

### `UI-01` — Halaman Audit Log
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 2 hari · **Dependensi:** `AUD-02`, `AUD-03`, `HIST-01`
- **Ruang lingkup:** Menu sidebar "Audit Log" (permission `view_audit_logs`), route `audit-logs.index` & `audit-logs.show`, filter pencarian/kategori/event/sumber/aktor/rentang tanggal, tabel paginasi, halaman detail dengan ringkasan + tabel diff sebelum-sesudah (komponen `x-audit-diff`), tautan ke riwayat user bila subjek user.
- **Kriteria selesai:**
  - [x] Menu hanya tampil untuk user dengan `view_audit_logs`; akses langsung tanpa permission → 403.
  - [x] Filter bekerja dan mempertahankan query string saat paginasi.
  - [x] Detail menampilkan old/new dengan jelas (nilai kosong `—`, perubahan password disamarkan).
  - [x] Tidak ada tombol/route untuk mengubah/menghapus audit log.
  - [ ] Tampilan konsisten dengan layout & komponen filter yang ada; responsif di layar kecil.

### `UI-02` — Halaman Riwayat Perubahan User
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 1,5 hari · **Dependensi:** `HIST-01`, `UI-01`
- **Ruang lingkup:** Route `users.history` (mendukung user terhapus), tombol "Riwayat" di tabel Users dan halaman edit, header identitas user + status, filter tanggal/event/sumber, timeline perubahan dengan diff, permission `view_user_history`.
- **Kriteria selesai:**
  - [x] Tombol dan halaman hanya dapat diakses dengan permission `view_user_history` (atau admin).
  - [x] Riwayat menampilkan create, update (diff per field), delete, beserta pelaku, waktu, dan badge sumber.
  - [x] User yang sudah dihapus tetap dapat dibuka riwayatnya (setelah soft delete tersedia di `SYNC-02`; sebelum itu minimal untuk user aktif).
  - [x] Tautan dari detail audit log ke riwayat user bekerja.

### `QA-02` — Test Audit Log & Riwayat User
- **Prioritas:** P1 · **Fase:** 1 · **Estimasi:** 1,5 hari · **Dependensi:** `UI-01`, `UI-02`
- **Ruang lingkup:** Feature test untuk otorisasi halaman, isi audit tiap event utama, sanitasi data sensitif, diff riwayat user, dan filter pencarian.
- **Kriteria selesai:**
  - [x] Test membuktikan tidak ada password/secret/token/private key pada record audit yang dihasilkan seluruh event terinstrumentasi.
  - [x] Test akses 403 untuk user tanpa permission audit/history.
  - [ ] Test jalur update user dari form dan import (serta org member) tercatat di riwayat.
  - [ ] Seluruh test Fase 1 lulus di CI.

---

## Fase 2 — Manajemen Signing Key (P1, dapat paralel)

| ID | Task | Prioritas | Dependensi | Estimasi |
|---|---|---|---|---|
| `KEY-01` | Fondasi manajemen signing key (tabel, service, adopsi key CLI) | P1 | `QA-01`, `AUD-01` | 2 hari |
| `KEY-02` | Operasi generate, rotate, revoke & penanganan key tidak tersedia | P1 | `KEY-01`, `AUD-01` | 3 hari |
| `KEY-03` | UI & route dashboard Signing Keys | P1 | `KEY-02` | 2 hari |
| `KEY-04` | Audit, test, dan runbook operasional key | P1 | `KEY-03`, `AUD-01`, `QA-01` | 1,5 hari |
| `KEY-05` | *(Opsional)* Rotasi client secret & edit/revoke SSO client | P2 | `AUD-03`, `KEY-03` | 2 hari |

### `KEY-01` — Fondasi Manajemen Signing Key
- **Prioritas:** P1 · **Fase:** 2 · **Estimasi:** 2 hari · **Dependensi:** `QA-01`, `AUD-01`
- **Ruang lingkup:** Tambah `phpseclib/phpseclib` sebagai dependency eksplisit; migration & model `SigningKey` (§5.1); `KeyStore` + `SigningKeyService` untuk membaca/menulis key pada path Passport (`Passport::keyPath()`), menghitung fingerprint SHA-256 dan `kid`, mendeteksi key yang sudah ada di filesystem (hasil CLI) lalu mengadopsinya sebagai record `active` `source=cli` (juga command `sso:keys:sync`); konfigurasi agar path key dapat diarahkan ke direktori temp saat test.
- **Kriteria selesai:**
  - [x] Migration, model, dan service tersedia dengan test unit untuk fingerprint, adopsi key, dan deteksi key tidak lengkap/tidak cocok.
  - [x] Key hasil `passport:keys` yang sudah ada sebelum fitur ini otomatis tercatat di tabel tanpa menimpa file.
  - [x] Hanya ada satu record `active` (dijaga service + constraint).
  - [x] Tidak ada private key yang disimpan di DB atau dikembalikan oleh method publik untuk tampilan.

### `KEY-02` — Operasi Generate, Rotate, Revoke & Penanganan Key Tidak Tersedia
- **Prioritas:** P1 · **Fase:** 2 · **Estimasi:** 3 hari · **Dependensi:** `KEY-01`, `AUD-01`
- **Ruang lingkup:**
  - `generate` (hanya jika belum ada key aktif): RSA 4096 default, tulis file sementara, verifikasi pasangan key, rename atomik, permission file 0600/0660 (non-Windows), update DB dalam transaksi, lock untuk mencegah operasi ganda.
  - `rotate`: key baru aktif, key lama `retired`; tandai access token & auth code lama revoked (refresh token dibiarkan berlaku); rollback aman bila penulisan gagal (key lama tetap berfungsi).
  - `revoke` key `retired` (metadata + alasan) dan `revoke` darurat key aktif (hapus/zeroize file key, revoke semua access token, refresh token, auth code, status `revoked`).
  - Penanganan kondisi tanpa key aktif pada endpoint OAuth (`/oauth/authorize`, `/oauth/token`): respons HTTP 503 JSON/HTML yang jelas (`signing_key_unavailable`) tanpa stack trace; health check.
  - Hitung jumlah token aktif yang terdampak untuk ditampilkan sebelum rotasi/pencabutan.
- **Kriteria selesai:**
  - [x] Generate dari kondisi kosong menghasilkan file key valid yang dapat dipakai Passport untuk menerbitkan & memverifikasi token (test dengan direktori temp).
  - [ ] Rotasi: token yang ditandatangani key lama ditolak, token baru dari key baru valid; kegagalan simulasi penulisan tidak merusak key lama.
  - [x] Revoke key aktif: file key terhapus, seluruh token OAuth user ditandai revoked, endpoint OAuth mengembalikan 503 yang jelas; setelah generate ulang, SSO kembali berfungsi.
  - [ ] Operasi bersamaan tidak menghasilkan dua key aktif (test lock/idempotensi).
  - [x] Tidak ada material private key pada pesan error/log.

### `KEY-03` — UI & Route Dashboard Signing Keys
- **Prioritas:** P1 · **Fase:** 2 · **Estimasi:** 2 hari · **Dependensi:** `KEY-02`
- **Ruang lingkup:** Route & controller `sso.keys.*` (`index`, `generate`, `rotate`, `revoke`, `public`), permission `manage_keys` + seeder ke admin, menu sidebar & kartu dashboard, banner peringatan bila belum ada key aktif. Halaman mengikuti §7.2: kartu status, kondisi belum ada key vs aktif, modal konfirmasi dengan password saat ini + teks konfirmasi untuk revoke, tampilan riwayat key, panel public key (salin/unduh). Validasi `current_password` server-side.
- **Kriteria selesai:**
  - [x] Admin dengan `manage_keys` dapat melihat status, generate, rotate, dan revoke sepenuhnya dari UI; user tanpa permission mendapat 403 dan menu tidak tampil.
  - [x] Aksi tanpa password saat ini / konfirmasi salah ditolak dengan pesan validasi.
  - [x] Private key tidak pernah ada di HTML, JSON, maupun session/flash.
  - [x] Public key dapat disalin/diunduh; riwayat key menampilkan status dan alasan pencabutan.
  - [x] Tampilan konsisten dengan layout yang ada.

### `KEY-04` — Audit, Test & Runbook Operasional Key
- **Prioritas:** P1 · **Fase:** 2 · **Estimasi:** 1,5 hari · **Dependensi:** `KEY-03`, `AUD-01`, `QA-01`
- **Ruang lingkup:** Instrumentasi audit `signing_key.generated/rotated/revoked/adoption` (kid, fingerprint, status lama/baru, alasan, pelaku; tanpa private key); feature test route + service; dokumentasi operasional: lokasi & permission file, backup/restore key, prosedur rotasi terjadwal & darurat, dampak terhadap token, penanganan multi-server, peringatan kehilangan key; pembaruan `.env.example` (variabel Passport yang relevan) dan catatan bahwa `APP_KEY` tetap CLI.
- **Kriteria selesai:**
  - [x] Setiap aksi key menghasilkan audit log yang benar dan tidak memuat private key.
  - [x] Test generate/rotate/revoke/permission/password-confirm lulus.
  - [ ] Runbook backup/restore & rotasi key ditambahkan ke dokumentasi proyek dan direview.
  - [x] Tidak ada perubahan pada `storage/oauth-*.key` nyata selama test.

### `KEY-05` — *(Opsional, P2)* Rotasi Client Secret & Edit/Revoke SSO Client
- **Prioritas:** P2 · **Fase:** 2 · **Estimasi:** 2 hari · **Dependensi:** `AUD-03`, `KEY-03`
- **Ruang lingkup:** Lengkapi `SsoClientController`: edit nama/redirect URI (validasi URL), rotasi client secret (secret baru ditampilkan sekali via flash/response terstruktur, bukan parsing regex di view), nonaktifkan/revoke client tanpa harus menghapus permanen; bila sync aktif, jaga konsistensi `grant_types` & `sso_client_settings`. Semua aksi tercatat di audit.
- **Kriteria selesai:**
  - [ ] Perubahan redirect URI/nama dan rotasi secret tersedia dengan konfirmasi password serta audit; secret lama tidak berlaku.
  - [ ] Menampilkan secret baru tidak lagi bergantung pada parsing teks flash message.
  - [ ] Revoke client mencabut token dan menonaktifkan akses sync tanpa kehilangan jejak audit.

---

## Fase 3 — Sinkronisasi Data User Dua Arah (P1)

| ID | Task | Prioritas | Dependensi | Estimasi |
|---|---|---|---|---|
| `SYNC-01` | Spesifikasi kontrak API & panduan sinkronisasi | P1 | – | 2 hari |
| `SYNC-02` | Skema & domain sinkronisasi di SSO | P1 | `DATA-01`, `QA-01`, `AUD-01`, `HIST-01` | 2,5 hari |
| `SYNC-03` | Autentikasi & otorisasi client sinkronisasi | P1 | `SYNC-02`, `SEC-01` | 2 hari |
| `SYNC-04` | API pull inkremental | P1 | `SYNC-01`, `SYNC-02`, `SYNC-03` | 2,5 hari |
| `SYNC-05` | API push (create/update/delete), idempotency, three-way merge, konflik | P1 | `SYNC-01`, `SYNC-04`, `AUD-03`, `HIST-01` | 4,5 hari |
| `SYNC-06` | Dashboard sinkronisasi & resolusi konflik | P1 | `SYNC-05`, `UI-01` | 3 hari |
| `SYNC-07` | Kompatibilitas login SSO & `/api/user` | P1 | `SYNC-02`, `SYNC-04` | 1,5 hari |
| `SYNC-08` | Referensi kit sinkronisasi untuk aplikasi client | P1 | `SYNC-01`, `SYNC-05` | 5 hari |
| `SYNC-09` | Test end-to-end & failure injection | P1 | `SYNC-04`…`SYNC-08` | 3 hari |
| `SYNC-10` | Pilot rollout satu aplikasi client & runbook | P1 | `SYNC-07`, `SYNC-09` | 3 hari |

### `SYNC-01` — Spesifikasi Kontrak API & Panduan Sinkronisasi
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 2 hari · **Dependensi:** –
- **Ruang lingkup:** Tulis `docs/sync-integration-guide.md` berdasarkan §4.6 & §6.3: contoh request/response lengkap, definisi field & tipe, semantik `sync_version`, `base`/`changes`, kode error, idempotency, aturan konflik & resolusi, aturan tombstone, mapping role/unit, retry/backoff, langkah integrasi client, dan checklist verifikasi. Sertakan contoh alur (create, update normal, update bentrok, delete, retry setelah timeout).
- **Kriteria selesai:**
  - [ ] Dokumen kontrak direview bersama minimal satu pemilik aplikasi client (mis. PUM/supplychain).
  - [x] Seluruh kode error dan struktur payload konsisten dengan rancangan database/API.
  - [x] Tidak ada ambiguitas soal siapa yang menang saat konflik, kapan versi naik, dan cara client membersihkan status konflik.

### `SYNC-02` — Skema & Domain Sinkronisasi di SSO
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 2,5 hari · **Dependensi:** `DATA-01`, `QA-01`, `AUD-01`, `HIST-01`
- **Ruang lingkup:** Migration: kolom `users.sync_version` (default 1), `users.deleted_at` (SoftDeletes), unique index `nik`, index `(updated_at, id)`; tabel `sso_client_settings`, `sync_operations`, `sync_conflicts` (§5.4–5.6). Update model `User` (SoftDeletes, fillable/casts), service/observer yang menaikkan `sync_version` pada setiap perubahan field tersinkron (termasuk restore/delete, import, org member, update via sync), pengecualian field non-sync agar tidak menaikkan versi tanpa alasan, soft delete di `UserController::destroy` + revoke token OAuth user. Pastikan validasi unique di controller/import tetap benar untuk user terhapus.
- **Kriteria selesai:**
  - [ ] Migration berjalan di PostgreSQL setelah pembersihan data dan rollback berjalan.
  - [x] Semua jalur perubahan user (form, import, org member, sync) menaikkan `sync_version` tepat satu kali per perubahan efektif dan tercatat di riwayat.
  - [x] Menghapus user melakukan soft delete, mencabut token OAuth user, dan tidak menghapus riwayat/audit.
  - [x] Unique NIK mencegah duplikasi di level database; NIK `NULL` boleh lebih dari satu (atau sesuai keputusan `DATA-01`).
  - [x] Serializer user konsisten (dipakai pull, push, `/api/user`).

### `SYNC-03` — Autentikasi & Otorisasi Client Sinkronisasi
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 2 hari · **Dependensi:** `SYNC-02`, `SEC-01`
- **Ruang lingkup:** Service pengelolaan settings sync per client (mengaktifkan/menonaktifkan `client_credentials` di `oauth_clients.grant_types` tanpa menghapus grant lain; menolak client non-confidential), middleware `AuthenticateSyncClient` (validasi Bearer token Passport, pastikan token milik client & client aktif, `sync_enabled`), rate limiter `sync-client`, helper otorisasi operasi (`can_create_users`, `can_update_users`, `can_delete_users`), endpoint/route settings admin bisa menyusul di `SYNC-06` namun service-nya selesai di sini. Perbarui `sso_client_settings.last_seen_at` di middleware.
- **Kriteria selesai:**
  - [x] Client dengan sync aktif dapat memperoleh token `client_credentials` dan mengakses endpoint sync; token user biasa ditolak di endpoint sync.
  - [x] Client dengan `sync_enabled=false` ditolak 403 `sync_disabled`; operasi tanpa flag izin ditolak 403 `sync_forbidden`.
  - [x] Client non-confidential tidak dapat diaktifkan untuk sync.
  - [x] Menonaktifkan sync menghapus grant `client_credentials`, mempertahankan grant authorization code/refresh, dan langsung memblokir akses sync.
  - [x] Rate limit bekerja per client.

### `SYNC-04` — API Pull Inkremental
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 2,5 hari · **Dependensi:** `SYNC-01`, `SYNC-02`, `SYNC-03`
- **Ruang lingkup:** Endpoint `GET /api/sync/users` sesuai §6.3.2: serializer user (termasuk role, organization unit, `sync_version`, `updated_at`, `deleted_at`), query user termasuk yang terhapus, urutan `(updated_at, id)`, cursor opaque dengan jendela overlap 60 detik, paginasi `limit` (default 200, maks 500), `has_more`, `next_cursor`, `server_time`. Tidak menulis audit log per pull.
- **Kriteria selesai:**
  - [x] Pull awal mengembalikan seluruh user (termasuk tombstone) dan pull berikutnya hanya perubahan sejak cursor.
  - [ ] Update yang terjadi saat pull berlangsung tidak hilang (overlap + idempotent apply di client) — dibuktikan test.
  - [x] Cursor tidak valid → 422; limit di atas batas dipotong/ditolak dengan jelas.
  - [x] User terhapus muncul dengan `deleted_at` terisi dan `sync_version` terbaru.
  - [x] Respons tidak memuat password/token; `last_seen_at` client diperbarui.

### `SYNC-05` — API Push: Create, Update, Delete, Merge & Konflik
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 4,5 hari · **Dependensi:** `SYNC-01`, `SYNC-04`, `AUD-03`, `HIST-01`
- **Ruang lingkup:** Service `UserSyncService` + endpoint `POST /api/sync/users`, `PATCH /api/sync/users/{sso_id}`, `DELETE /api/sync/users/{sso_id}` sesuai §4.6.4 & §6.3.3–6.3.5:
  - Validasi & otorisasi flag per operasi; field yang diizinkan; penolakan `password`.
  - Idempotency-Key: simpan `sync_operations`, replay respons identik, tolak reuse key dengan payload berbeda (`request_hash`).
  - Create: cek identitas ganda (NIK/username/email, termasuk user terhapus) → `identity_exists`.
  - Update: optimistic locking dengan `base_version`; fast-path bila versi sama; three-way merge per field bila versi lebih kecil; konflik atomik → `sync_conflicts` + 409; auto-merge non-overlap; `invalid_base_version` bila versi lebih besar.
  - Delete: soft delete + revoke token + konflik delete-vs-update.
  - Semua perubahan sukses/konflik tercatat di audit log & riwayat user (actor client, source sync). Gunakan transaksi & row lock (`lockForUpdate`) untuk mencegah race dua push bersamaan.
- **Kriteria selesai:**
  - [x] Create/update/delete sukses menaikkan `sync_version`, mengembalikan snapshot/tombstone benar, tercatat di audit & riwayat dengan actor client.
  - [x] Retry dengan `Idempotency-Key` sama tidak membuat user/versi ganda dan mengembalikan respons tersimpan; payload berbeda dengan key sama → 422.
  - [ ] Dua push bersamaan untuk user yang sama tidak menghasilkan versi/duplikasi yang korup (test lock).
  - [x] Merge non-overlap berhasil otomatis; same-field berbeda → 409 + satu record `sync_conflicts` tanpa perubahan parsial.
  - [x] Konflik create identitas & delete-vs-update tertangani sesuai kontrak.
  - [x] Tidak ada password/hash yang tersinkron atau tercatat.

### `SYNC-06` — Dashboard Sinkronisasi & Resolusi Konflik
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 3 hari · **Dependensi:** `SYNC-05`, `UI-01`
- **Ruang lingkup:** Permission `manage_sync` + seeder ke admin; route & halaman §6.2/§7.5: daftar client + form settings (enabled, can_create/update/delete), daftar & detail konflik dengan perbandingan field, aksi resolusi `use_server`/`use_client` + catatan, daftar operasi sinkron terbaru (opsional), badge jumlah konflik di sidebar, tautan panduan sinkronisasi. Implementasi resolusi memakai service: kedua pilihan menaikkan `sync_version` (re-assert untuk `use_server`; terapkan `client_values` untuk `use_client`, restore bila konflik delete-vs-update), mencatat audit `sync.conflict.resolved` + riwayat user, mengubah status konflik, dalam transaksi + row lock.
- **Kriteria selesai:**
  - [x] Admin dengan `manage_sync` dapat mengaktifkan sync untuk client confidential dan mengatur 4 flag izin; perubahan tercatat di audit.
  - [x] Daftar konflik dapat difilter status/client; detail menampilkan dasar/client/server per field dengan jelas.
  - [x] Resolusi `use_server` dan `use_client` mengubah data/versi sesuai aturan; konflik tidak dapat diresolusi dua kali (409/redirect aman).
  - [x] Konflik open tidak dapat diabaikan tanpa status yang jelas; semua resolusi tercatat di audit & riwayat user.
  - [x] Menu/halaman hanya dapat diakses dengan `manage_sync`.

### `SYNC-07` — Kompatibilitas Login SSO & `/api/user`
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 1,5 hari · **Dependensi:** `SYNC-02`, `SYNC-04`
- **Ruang lingkup:** Tambahkan field aditif (`sync_version`, `updated_at`) pada respons `data` di `GET /api/user` tanpa mengubah field lama; pastikan `role` dan `organization_unit` tetap kompatibel. Perbarui `SSO_INTEGRATION.md` dan halaman panduan integrasi agar sesuai implementasi nyata (pembungkus `{status, data}`, `Http::asForm()`, identifier NIK + `sso_id`), jelaskan opsi sinkronisasi. (Perubahan kode di aplikasi client untuk memakai applier bersama dilakukan di `SYNC-08`.)
- **Kriteria selesai:**
  - [x] Test kontrak memastikan seluruh field lama `/api/user` tetap ada dengan tipe yang sama; field baru hanya tambahan.
  - [ ] Client lama (PUM/supplychain yang belum diubah) tetap dapat login dan mengambil profil.
  - [x] `SSO_INTEGRATION.md` dan halaman panduan tidak lagi berisi contoh yang gagal/ambigu.

### `SYNC-08` — Referensi Kit Sinkronisasi untuk Aplikasi Client
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 5 hari · **Dependensi:** `SYNC-01`, `SYNC-05`
- **Keputusan desain (revisi 2):** sinkronisasi client memakai **Transactional Outbox**
  agar perubahan lokal tidak hilang saat SSO tidak tersedia, tanpa mengubah alur CRUD
  yang sudah ada. Trait `App\Traits\SyncsSsoUser` hanya menulis baris ke tabel
  `sso_sync_outbox` di transaksi database yang sama (tanpa HTTP); pengiriman dilakukan
  Artisan Command `sso:sync` yang dijadwalkan tiap menit. Sinkronisasi **satu arah
  (push)** — perubahan dari SSO tidak ditarik otomatis.
- **Ruang lingkup:** Buat template referensi (dokumen + kode siap salin di `docs/client-sync-kit/`) dan terapkan pada satu client percobaan (PUM):
  - Migration aditif kolom `sso_id`, `sso_sync_version`, `sso_synced_at`, `deleted_at` (soft delete) + tabel `sso_sync_outbox` (`user_id`, `operation`, `sso_id`, `payload`, `base_version`, `idempotency_key` unique, `status`, `attempts`, `last_error`, `last_response`, `available_at`, `processed_at`).
  - Trait `SyncsSsoUser` pada model User: `created`/`updated`/`deleted` → tulis/koalesce 1 baris outbox dalam transaksi yang sama (create+update → segarkan snapshot; update+update → gabung `changes`; update+delete → jadi delete; create+delete → batal); `User::withoutSsoSync()` untuk menekan outbox saat data berasal dari SSO; field `base_version`/`base`/`changes` untuk three-way merge.
  - `App\Services\SsoSyncService`: cache token `client_credentials` (`sso_user_sync_token`, 55 menit), kirim per baris dengan `Idempotency-Key` persisten, klaim atomik `pending` → `processing` (`attempts+1`, visibility timeout 5 menit), urutan per user, retry ber-backoff untuk `0/401/403/408/425/429/5xx` (maks 30 menit atau `Retry-After`), semua `409` → `conflict` dengan detail tersimpan, 4xx lain → `failed`; logging tiap hasil.
  - `App\Console\Commands\SsoSyncCommand`: `sso:sync {--limit=50} {--status}`, dijadwalkan tiap menit (`withoutOverlapping()->runInBackground()`), no-op bila `SSO_SYNC_ENABLED=false`.
  - Integrasi callback/login SSO client: lookup `sso_id` → fallback NIK → fallback email, penulisan dibungkus `User::withoutSsoSync()`.
- **Kriteria selesai:**
  - [x] Perubahan lokal di client percobaan (PUM) masuk outbox dalam transaksi yang sama dan terkirim ke SSO lewat `sso:sync`: create/update/delete terbukti (user uji muncul, versi naik, tombstone di SSO).
  - [x] Tidak ada HTTP di request pengguna dan tidak ada echo loop saat user hasil SSO disimpan lokal (`withoutSsoSync`).
  - [x] Panduan integrasi client memuat langkah instalasi, konfigurasi `.env`, alur outbox + `sso:sync`, konsekuensi eventual consistency, dan cara membaca kegagalan/konflik.
  - [x] Retry 5xx/timeout memakai key idempotency yang sama; 409 menandai `conflict` dengan detail tersimpan untuk diselesaikan di dashboard SSO (tidak di-retry otomatis).
  - [x] Kegagalan worker tidak menghilangkan event (baris `processing` macet dikembalikan ke `pending`); perubahan saat SSO mati terbukti terkirim ulang setelah SSO kembali (uji end-to-end PUM: attempts 1 → 2, `sso_id` tersimpan).
  - [ ] Perubahan pada repo client dilakukan di branch terpisah dan tidak mengubah client lain yang belum siap.

### `SYNC-09` — Test End-to-End & Failure Injection
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 3 hari · **Dependensi:** `SYNC-04`, `SYNC-05`, `SYNC-06`, `SYNC-07`, `SYNC-08`
- **Ruang lingkup:** Test otomatis (feature/integration dengan HTTP fake) untuk seluruh skenario: create/update/delete dua arah; auto-merge field berbeda; konflik same-field → resolusi `use_server`/`use_client` → pull konvergensi; delete-vs-update; create identitas ganda; replay idempotency; push bersamaan; multi-client (perubahan client A terlihat di client B); tombstone & restore; otorisasi flag/disabled; token kadaluarsa; timeout di tengah jalan (respons hilang setelah commit) lalu retry; 5xx berulang hingga `failed`; pull berulang/overlap tanpa duplikasi; user lokal murni tidak berubah; mutasi dari import/org unit menaikkan versi.
- **Kriteria selesai:**
  - [ ] Seluruh skenario memiliki test otomatis yang lulus dan deterministik.
  - [ ] Tidak ditemukan kehilangan data diam-diam pada skenario konflik (data yang kalah selalu dapat dipulihkan/dijelaskan).
  - [ ] Bug yang ditemukan selama test diperbaiki di task terkait dan dicatat pada ringkasan rilis.

### `SYNC-10` — Pilot Rollout Satu Client & Runbook
- **Prioritas:** P1 · **Fase:** 3 · **Estimasi:** 3 hari · **Dependensi:** `SYNC-07`, `SYNC-09`
- **Ruang lingkup:** Aktifkan sync untuk satu aplikasi client (mis. PUM) di environment staging lalu produksi terbatas: siapkan kredensial, jalankan `sso:sync` berkala (cron), pantau `last_seen_at`, konflik, dan log; dokumentasikan runbook operasional (cara mengaktifkan/menonaktifkan sync client, menangani konflik, menangani item `failed`, rotasi kredensial, mematikan sync darurat, rollback). Kumpulkan masukan untuk perbaikan sebelum client lain menyusul.
- **Kriteria selesai:**
  - [ ] Satu client berjalan stabil minimal beberapa hari dengan sinkronisasi berkala sukses dan tanpa kehilangan data.
  - [ ] Runbook operasional sync tersedia dan diuji minimal satu skenario kegagalan (matikan sync/HTTP error → retry).
  - [ ] Rekomendasi perbaikan / daftar risiko tersisa dicatat.

---

## Fase 4 — Hardening, Dokumentasi & Rollout (P2)

| ID | Task | Prioritas | Dependensi | Estimasi |
|---|---|---|---|---|
| `SEC-02` | Hardening & review keamanan lanjutan | P2 | `KEY-04`, `SYNC-05`, `SYNC-06` | 2 hari |
| `DOC-01` | Dokumentasi & runbook operasional | P2 | `KEY-04`, `SYNC-07`, `SYNC-08` | 2 hari |
| `ROLL-01` | Regression, UAT, dan rollout bertahap | P2 | seluruh task inti | 2,5 hari |

### `SEC-02` — Hardening & Review Keamanan Lanjutan
- **Prioritas:** P2 · **Fase:** 4 · **Estimasi:** 2 hari · **Dependensi:** `KEY-04`, `SYNC-05`, `SYNC-06`
- **Ruang lingkup:** Review keamanan menyeluruh: checklist otorisasi semua route baru, CSRF/rate limit, sanitasi log/audit, penanganan error yang tidak membocorkan detail internal, konfirmasi password aksi sensitif, pencabutan token saat user dihapus/di-reset password (dan pertimbangan saat role/status berubah), revoke token sync saat sync dinonaktifkan, pengujian header/HTTPS (`FORCE_HTTPS`), pengecekan kredensial contoh di Postman collection (hapus/rotasi bila nyata), dependency audit (`composer audit`, `npm audit`).
- **Kriteria selesai:**
  - [ ] Tidak ada temuan kritis/tinggi terbuka dari review; temuan sedang memiliki tiket tindak lanjut.
  - [ ] Test kebocoran secret (audit, log, respons key/sync) lulus.
  - [ ] Kredensial contoh di Postman collection dibersihkan atau dikonfirmasi bukan kredensial nyata.

### `DOC-01` — Dokumentasi & Runbook Operasional
- **Prioritas:** P2 · **Fase:** 4 · **Estimasi:** 2 hari · **Dependensi:** `KEY-04`, `SYNC-07`, `SYNC-08`
- **Ruang lingkup:** Perbarui `README.md` agar menjelaskan arsitektur SSO, fitur, cara setup (termasuk `php artisan passport:keys` / generate via dashboard, queue worker, scheduler), daftar permission baru. Perbaiki `SSO_INTEGRATION.md` (kontrak `/api/user` aktual, `Http::asForm()`, identifier NIK/`sso_id`), tambahkan tautan ke `docs/` dan panduan sinkronisasi. Pastikan `.env.example` memuat variabel yang relevan (tanpa nilai rahasia). Perbarui `docs/README.md` dengan status implementasi.
- **Kriteria selesai:**
  - [ ] Developer baru dapat mengikuti README untuk menjalankan SSO dari nol (termasuk key) tanpa membaca kode.
  - [ ] Panduan integrasi client (login & sync) konsisten dengan implementasi dan diuji minimal satu kali oleh orang yang belum terlibat.
  - [ ] Runbook rotasi/pencabutan key, backup, queue worker, scheduler, dan penanganan konflik tersedia.

### `ROLL-01` — Regression, UAT, dan Rollout Bertahap
- **Prioritas:** P2 · **Fase:** 4 · **Estimasi:** 2,5 hari · **Dependensi:** seluruh task inti P0–P1
- **Ruang lingkup:** Jalankan seluruh test otomatis + regression manual alur OAuth lama dengan client yang sudah ada; UAT bersama admin (key, audit, riwayat, konflik sync); siapkan rencana rollout (backup DB + key, urutan deploy, feature aktif bertahap: audit → key → sync opt-in per client) dan rencana rollback; latih admin menggunakan fitur baru.
- **Kriteria selesai:**
  - [ ] Checklist regression & UAT ditandatangani pemilik produk/admin.
  - [ ] Backup DB dan signing key terverifikasi sebelum & sesudah rilis; prosedur restore diuji.
  - [ ] Fitur aktif di produksi sesuai rencana; tidak ada client lama yang terganggu.
  - [ ] Catatan rilis dan Known Issues dipublikasikan.

---

## Backlog Lanjutan (P3 — tidak dikerjakan pada iterasi ini)

| ID | Task | Nilai | Ketergantungan |
|---|---|---|---|
| `OPT-01` | Retensi otomatis & ekspor CSV audit log (command `audit:prune`, kebijakan retensi) | Menjaga ukuran tabel & kebutuhan kepatuhan | `AUD-01`, `UI-01` |
| `OPT-02` | Notifikasi kegagalan sync/konflik (email/WA) & webhook near-real-time `user.changed` ke client | Respons lebih cepat, sinkronisasi mendekati real-time | `SYNC-05`, `SYNC-08` |
| `OPT-03` | Backend key multi-server (KMS/Vault/envelope encryption) & dukungan overlap key untuk rotasi tanpa downtime | Kesiapan HA/scale-out | `KEY-02` |
| `OPT-04` | Self-service edit profil, undangan/aktivasi untuk user yang dibuat dari client, manajemen Personal Access Token per user | Melengkapi pengalaman user & keamanan token API | `SYNC-05` |
| `OPT-05` | Pengaturan sinkronisasi lanjutan per client (batasan field, mapping role/organisasi dari dashboard, filter unit organisasi) | Fleksibilitas kebijakan data per aplikasi | `SYNC-06` |

---

## Ringkasan Dependensi Kritis

```
QA-01 ─┬─ SEC-01 ─┬─ AUD-02 ─┐
       │          └─ SYNC-03 │
       ├─ AUD-01 ─┬─ AUD-02 ─┼─ UI-01 ─┐
       │          ├─ AUD-03 ─┼─ HIST-01 ┼─ UI-02 ─ QA-02
       │          │          └─ SYNC-02 ─ SYNC-03 ─ SYNC-04 ─ SYNC-05 ─┬─ SYNC-06 ─┐
       │          └─ KEY-01 ─ KEY-02 ─ KEY-03 ─ KEY-04                   ├─ SYNC-08 ─┼─ SYNC-09 ─ SYNC-10 ─ ROLL-01
       └─ KEY-01                                                         └─ (SYNC-07) ─┘
DATA-01 ─ SYNC-02
SYNC-01 ─ SYNC-04, SYNC-05, SYNC-08
```

Urutan aman untuk mulai bekerja: `QA-01`, `DATA-01`, `SYNC-01` (dokumen kontrak) → `SEC-01`, `AUD-01` → cabang audit/riwayat, key, dan sync sesuai graf di atas.
