<?php

namespace App\Traits;

use App\Models\OrganizationUnit;
use App\Models\Role;
use App\Models\SsoSyncOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Transactional Outbox untuk sinkronisasi user ke SSO.
 *
 * Cara pakai di sistem client mana pun:
 * 1) Tambahkan trait ini di model User: `use SyncsSsoUser;`
 * 2) Kolom: sso_id, sso_sync_version, sso_synced_at (nullable) + soft deletes.
 * 3) Tabel: sso_sync_outbox (lihat migration di kit ini).
 * 4) .env: SSO_SYNC_ENABLED=true, SSO_BASE_URL, SSO_CLIENT_ID, SSO_CLIENT_SECRET
 * 5) Jadwalkan `php artisan sso:sync` (routes/console.php, tiap menit).
 *
 * Trait ini TIDAK melakukan HTTP. Setiap create/update/delete user hanya menulis
 * satu baris outbox di transaksi database yang sama dengan perubahan user.
 * Pengiriman ke SSO dilakukan oleh `php artisan sso:sync` (App\Services\SsoSyncService),
 * sehingga request pengguna tidak pernah menunggu SSO dan kegagalan bisa di-retry.
 *
 * Sesuaikan ssoSyncMap()/ssoCanonical() bila nama model Role/OrganizationUnit
 * atau kolomnya berbeda di aplikasi Anda.
 */
trait SyncsSsoUser
{
    /**
     * Field lokal yang ikut disinkronkan → nama field di Sync API SSO.
     */
    protected static function ssoSyncMap(): array
    {
        return [
            'name' => 'name',
            'nik' => 'nik',
            'username' => 'username',
            'email' => 'email',
            'role_id' => 'role',
            'organization_unit_id' => 'organization_unit',
        ];
    }

    protected static function bootSyncsSsoUser(): void
    {
        static::created(fn ($user) => static::ssoOutboxCreate($user));
        static::updated(fn ($user) => static::ssoOutboxUpdate($user));
        static::deleted(fn ($user) => static::ssoOutboxDelete($user));
    }

    /**
     * Jalankan callback tanpa menulis outbox. Dipakai saat data user berasal
     * dari SSO (mis. callback login) agar tidak memantul balik ke SSO.
     */
    public static function withoutSsoSync(callable $callback)
    {
        $previous = static::$ssoSyncSuppressed;
        static::$ssoSyncSuppressed = true;

        try {
            return $callback();
        } finally {
            static::$ssoSyncSuppressed = $previous;
        }
    }

    protected static bool $ssoSyncSuppressed = false;

    /**
     * Bungkus save() dengan transaksi agar perubahan user dan baris outbox
     * selalu atomik (satu transaksi DB yang sama), termasuk saat pemanggil
     * tidak membuka transaksi sendiri.
     */
    public function save(array $options = []): bool
    {
        if (! static::ssoOutboxEnabled() || DB::transactionLevel() > 0) {
            return parent::save($options);
        }

        return DB::transaction(fn () => parent::save($options));
    }

    /**
     * Bungkus delete() (soft delete) dengan transaksi agar user + outbox atomik.
     */
    public function delete(): ?bool
    {
        if (! static::ssoOutboxEnabled() || DB::transactionLevel() > 0) {
            return parent::delete();
        }

        return DB::transaction(fn () => parent::delete());
    }

    protected static function ssoOutboxEnabled(): bool
    {
        return ! static::$ssoSyncSuppressed
            && (bool) config('services.sso_sync.enabled')
            && (bool) config('services.sso_sync.url');
    }

    /**
     * User dibuat lokal → antrekan create (snapshot lengkap).
     */
    protected static function ssoOutboxCreate($user): void
    {
        if (! static::ssoOutboxEnabled()) {
            return;
        }

        static::ssoOutboxEnqueue($user, 'create', [
            'payload' => static::ssoPayload($user),
            'base_version' => null,
        ]);
    }

    /**
     * User diubah lokal → antrekan update (hanya field tersinkron yang berubah).
     * Bila user belum punya sso_id (akun lokal lama), antrekan create (enroll).
     */
    protected static function ssoOutboxUpdate($user): void
    {
        if (! static::ssoOutboxEnabled()) {
            return;
        }

        $map = static::ssoSyncMap();
        $changed = array_intersect_key($user->getChanges(), $map);

        if ($changed === []) {
            return;
        }

        $baseVersion = (int) ($user->sso_sync_version ?? 1);

        // Akun lokal yang belum pernah terdaftar di SSO: kirim create.
        if (empty($user->sso_id)) {
            static::ssoOutboxEnqueue($user, 'create', [
                'payload' => static::ssoPayload($user),
                'base_version' => null,
            ]);

            return;
        }

        $base = [];
        $changes = [];

        foreach ($changed as $column => $value) {
            $field = $map[$column];
            $base[$field] = static::ssoCanonical($field, $user->getOriginal($column));
            $changes[$field] = static::ssoCanonical($field, $value);
        }

        static::ssoOutboxEnqueue($user, 'update', [
            'payload' => [
                'base_version' => $baseVersion,
                'base' => $base,
                'changes' => $changes,
            ],
            'base_version' => $baseVersion,
        ]);
    }

    /**
     * User dihapus lokal (soft delete) → antrekan delete (tombstone di SSO).
     */
    protected static function ssoOutboxDelete($user): void
    {
        if (! static::ssoOutboxEnabled() || $user->isForceDeleting()) {
            return;
        }

        $baseVersion = (int) ($user->sso_sync_version ?? 1);

        static::ssoOutboxEnqueue($user, 'delete', [
            'payload' => ['base_version' => $baseVersion],
            'base_version' => $baseVersion,
        ]);
    }

    /**
     * Tulis/koalesce baris outbox di transaksi yang sedang berjalan.
     *
     * Aturan anti-duplikasi:
     * - Baris `pending` dengan attempts = 0 (belum pernah dikirim) untuk user yang
     *   sama digabung, bukan ditambah baris baru.
     * - create + update → payload create disegarkan (create sudah membawa snapshot penuh).
     * - create + delete → baris create dihapus (belum pernah terkirim ke SSO).
     * - update + update → `changes` digabung; `base`/`base_version` tetap dari perubahan pertama.
     * - update + delete → baris update diubah menjadi delete.
     * - Baris yang sudah `processing`/pernah dicoba (attempts > 0) tidak pernah diubah;
     *   perubahan berikutnya menjadi baris baru agar Idempotency-Key tetap konsisten.
     */
    protected static function ssoOutboxEnqueue($user, string $operation, array $data): void
    {
        $existing = SsoSyncOutbox::query()
            ->where('user_id', $user->id)
            ->where('status', SsoSyncOutbox::STATUS_PENDING)
            ->where('attempts', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $create = $existing->firstWhere('operation', 'create');
        $update = $existing->firstWhere('operation', 'update');
        $delete = $existing->firstWhere('operation', 'delete');

        if ($operation === 'create') {
            if ($create) {
                $create->forceFill(['payload' => $data['payload']])->save();

                return;
            }

            static::ssoOutboxInsert($user, 'create', $data);

            return;
        }

        if ($operation === 'update') {
            if ($create) {
                // Create belum terkirim → cukup segarkan snapshot lengkapnya.
                $create->forceFill(['payload' => $data['payload']])->save();

                return;
            }

            if ($update) {
                $merged = $update->payload ?? [];
                $merged['changes'] = array_merge($merged['changes'] ?? [], $data['payload']['changes'] ?? []);
                $update->forceFill(['payload' => $merged])->save();

                return;
            }

            static::ssoOutboxInsert($user, 'update', $data);

            return;
        }

        if ($operation === 'delete') {
            if ($create) {
                // User dibuat lalu dihapus sebelum sempat terkirim → tidak perlu apa-apa.
                $existing->each->delete();

                return;
            }

            if ($delete) {
                return;
            }

            if ($update) {
                // Update belum terkirim lalu user dihapus → cukup kirim delete.
                $update->forceFill([
                    'operation' => 'delete',
                    'sso_id' => $user->sso_id,
                    'payload' => $data['payload'],
                    'base_version' => $data['base_version'],
                ])->save();

                return;
            }

            static::ssoOutboxInsert($user, 'delete', $data);
        }
    }

    protected static function ssoOutboxInsert($user, string $operation, array $data): void
    {
        SsoSyncOutbox::create([
            'user_id' => $user->id,
            'operation' => $operation,
            'sso_id' => $user->sso_id,
            'payload' => $data['payload'],
            'base_version' => $data['base_version'] ?? null,
            'idempotency_key' => (string) Str::uuid(),
            'status' => SsoSyncOutbox::STATUS_PENDING,
            'attempts' => 0,
        ]);
    }

    /**
     * Snapshot penuh user untuk create (field tersinkron saja; password tidak pernah ikut).
     */
    protected static function ssoPayload($user): array
    {
        return [
            'name' => $user->name,
            'nik' => $user->nik,
            'username' => $user->username,
            'email' => $user->email,
            'role' => static::ssoCanonical('role', $user->role_id),
            'organization_unit' => static::ssoCanonical('organization_unit', $user->organization_unit_id),
        ];
    }

    protected static function ssoCanonical(string $field, mixed $value): mixed
    {
        return match ($field) {
            'role' => $value ? Role::find($value)?->name : null,
            'organization_unit' => $value ? OrganizationUnit::find($value)?->code : null,
            default => $value,
        };
    }
}
