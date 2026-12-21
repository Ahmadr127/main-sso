# Dokumentasi Pengembangan SSO

Dokumen pada folder ini berisi hasil **analisis dan perencanaan** pengembangan proyek `main-sso`.

- Basis analisis: branch `refactor-sso`, commit `eafda3b`
- Tanggal: 18 Desember 2026
- Status: **implementasi berjalan** (P0, Audit/Riwayat, Signing Key, dan Sync API dasar selesai & teruji). Arsitektur sinkronisasi client disederhanakan menjadi **reconcile batch** (`POST /api/sync/reconcile`, push+pull dalam satu panggilan) agar client tidak perlu trait/outbox/Idempotency-Key.

## Daftar Dokumen

| Dokumen | Isi |
|---|---|
| [analisis-dan-rancangan-sso.md](analisis-dan-rancangan-sso.md) | Analisis kondisi sistem, kekurangan/masalah, rancangan arsitektur, rancangan database/API/UI, tahapan implementasi & dependensi |
| [task-pengembangan-sso.md](task-pengembangan-sso.md) | Backlog task terstruktur berdasarkan prioritas, dependensi, estimasi, dan kriteria selesai |
| [sync-integration-guide.md](sync-integration-guide.md) | Kontrak integrasi sinkronisasi user (reconcile, dua arah, sederhana untuk client) |

## Ringkasan Singkat

Empat fokus pengembangan:

1. **Prasyarat keamanan & kualitas data** — tutup celah registrasi role, rate limit login, audit data NIK, baseline test.
2. **Audit Log & Riwayat Perubahan User** — satu fondasi `audit_logs` (single source of truth) dengan tampilan audit global dan riwayat per user.
3. **Manajemen Signing Key di dashboard** — generate, lihat, rotasi, dan cabut OAuth2/Passport key tanpa CLI, lengkap dengan audit dan pengaman.
4. **Sinkronisasi Data User dua arah** — endpoint `POST /api/sync/reconcile` (push snapshot + pull perubahan SSO, termasuk tombstone), optimistic version check, konflik, audit/riwayat. Client cukup 1 command + scheduler; tanpa outbox/trait.

## Urutan Task per Prioritas

| Urutan | Prioritas | Fase | Task (berurutan) |
|---|---|---|---|
| 1 | P0 | Prasyarat & keamanan dasar | `QA-01` → `SEC-01` → `DATA-01` |
| 2 | P1 | Audit Log & Riwayat Perubahan User | `AUD-01` → `AUD-02` → `AUD-03` → `HIST-01` → `UI-01` → `UI-02` → `QA-02` |
| 3 | P1 | Manajemen Signing Key (dapat paralel dengan Fase 2) | `KEY-01` → `KEY-02` → `KEY-03` → `KEY-04` |
| 4 | P1 | Sinkronisasi Data User Dua Arah | `SYNC-01` → `SYNC-02` → `SYNC-03` → `SYNC-04` → `SYNC-05` → `SYNC-06` → `SYNC-07` → `SYNC-08` → `SYNC-09` → `SYNC-10` |
| 5 | P2 | Pendukung opsional | `KEY-05` |
| 6 | P2 | Hardening, dokumentasi & rollout | `SEC-02` → `DOC-01` → `ROLL-01` |
| — | P3 | Backlog lanjutan (di luar iterasi ini) | `OPT-01` … `OPT-05` |

Detail dependensi, estimasi, dan kriteria selesai setiap task ada di [task-pengembangan-sso.md](task-pengembangan-sso.md).

## Interpretasi Istilah "Generate Key"

Key yang saat ini dibuat melalui CLI dan dipakai SSO adalah pasangan kunci RSA Passport/OAuth
(`php artisan passport:keys` → `storage/oauth-private.key` dan `storage/oauth-public.key`).
Rancangan ini memfokuskan fitur **Generate Key** pada manajemen **OAuth2 signing key** tersebut.

`APP_KEY` Laravel tidak dikelola dari dashboard karena perubahan `APP_KEY` memutus sesi dan
merusak data terenkripsi aplikasi. Rotasi *client secret* SSO Clients dibahas sebagai task
pendukung (P2), sedangkan manajemen Personal Access Token user masuk backlog (P3).
