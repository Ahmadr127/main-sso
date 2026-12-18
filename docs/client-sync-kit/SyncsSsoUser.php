<?php

namespace App\Traits;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sinkronisasi user minimal ke SSO (push realtime saja).
 *
 * Cara pakai di sistem client mana pun:
 * 1) Tambahkan trait ini di model User: `use SyncsSsoUser;`
 * 2) Kolom: sso_id, sso_sync_version (nullable) + soft deletes.
 * 3) .env: SSO_SYNC_ENABLED=true, SSO_BASE_URL, SSO_CLIENT_ID, SSO_CLIENT_SECRET
 *
 * Tanpa outbox/scheduler/pull: perubahan langsung dikirim saat dibuat/diubah/dihapus.
 * Bila SSO tidak terjangkau, kegagalan hanya dicatat di log (perubahan tidak diantrekan ulang).
 * Konflik versi dicatat sebagai warning — selesaikan dari dashboard SSO.
 */
trait SyncsSsoUser
{
    protected static function bootSyncsSsoUser(): void
    {
        static::created(fn ($user) => static::ssoRun(fn () => static::ssoCreate($user)));
        static::updated(fn ($user) => static::ssoRun(fn () => static::ssoUpdate($user)));
        static::deleted(fn ($user) => static::ssoRun(fn () => static::ssoDelete($user)));
    }

    /**
     * Jalankan pengiriman setelah transaksi lokal commit (bila sedang dalam
     * transaksi) agar tidak ada HTTP call di dalam transaksi DB.
     */
    protected static function ssoRun(\Closure $callback): void
    {
        if (! static::ssoEnabled()) {
            return;
        }

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($callback);
        } else {
            $callback();
        }
    }

    protected static function ssoEnabled(): bool
    {
        return (bool) config('services.sso_sync.enabled') && (bool) config('services.sso_sync.url');
    }

    protected static function ssoToken(): ?string
    {
        $token = Cache::get('sso_user_sync_token');

        if ($token) {
            return $token;
        }

        $resp = Http::asForm()
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->post(rtrim(config('services.sso_sync.url'), '/').'/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => config('services.sso_sync.client_id'),
                'client_secret' => config('services.sso_sync.client_secret'),
                'scope' => '',
            ]);

        $token = $resp->ok() ? $resp->json('access_token') : null;

        // Jangan cache kegagalan: permintaan berikutnya harus mencoba lagi.
        if ($token) {
            Cache::put('sso_user_sync_token', $token, 3300);
        }

        return $token;
    }

    protected static function ssoSend(string $method, string $path, array $payload): ?array
    {
        if (! static::ssoEnabled() || ! ($token = static::ssoToken())) {
            return null;
        }

        try {
            $url = rtrim(config('services.sso_sync.url'), '/').$path;
            // Satu key per operasi bisnis, dipakai ulang saat retry 401 agar idempotent.
            $key = (string) Str::uuid();

            $resp = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->withHeader('Idempotency-Key', $key)
                ->send($method, $url, ['json' => $payload]);

            // Token kedaluwarsa/dicabut: ambil token baru sekali, lalu ulangi.
            if ($resp->status() === 401) {
                Cache::forget('sso_user_sync_token');
                $token = static::ssoToken();

                if ($token) {
                    $resp = Http::withToken($token)
                        ->acceptJson()
                        ->connectTimeout(3)
                        ->timeout(10)
                        ->withHeader('Idempotency-Key', $key)
                        ->send($method, $url, ['json' => $payload]);
                }
            }

            return ['status' => $resp->status(), 'body' => $resp->json() ?? []];
        } catch (\Throwable $e) {
            Log::warning('SSO sync gagal: '.$e->getMessage());
            return null;
        }
    }

    protected static function ssoCreate($user): void
    {
        $result = static::ssoSend('POST', '/api/sync/users', static::ssoPayload($user));

        if ($result && $result['status'] < 300) {
            $user->forceFill([
                'sso_id' => $result['body']['data']['sso_id'] ?? $user->sso_id,
                'sso_sync_version' => $result['body']['data']['sync_version'] ?? $user->sso_sync_version,
            ])->saveQuietly();
        } elseif ($result) {
            Log::warning('SSO sync create ditolak (HTTP '.$result['status'].'): '.json_encode($result['body']));
        }
    }

    protected static function ssoUpdate($user): void
    {
        $map = ['name' => 'name', 'nik' => 'nik', 'username' => 'username', 'email' => 'email', 'role_id' => 'role', 'organization_unit_id' => 'organization_unit'];
        $changed = array_intersect_key($user->getChanges(), $map);

        if ($changed === []) {
            return;
        }

        if (empty($user->sso_id)) {
            static::ssoCreate($user);
            return;
        }

        $base = [];
        $changes = [];
        foreach ($changed as $column => $value) {
            $field = $map[$column];
            $base[$field] = static::ssoCanonical($field, $user->getOriginal($column));
            $changes[$field] = static::ssoCanonical($field, $value);
        }

        $result = static::ssoSend('PATCH', '/api/sync/users/'.$user->sso_id, [
            'base_version' => (int) ($user->sso_sync_version ?? 1),
            'base' => $base,
            'changes' => $changes,
        ]);

        if ($result && $result['status'] < 300) {
            $user->forceFill(['sso_sync_version' => $result['body']['data']['sync_version'] ?? $user->sso_sync_version])->saveQuietly();
        } elseif ($result) {
            Log::warning('SSO sync update ditolak (HTTP '.$result['status'].'): '.json_encode($result['body']));
        }
    }

    protected static function ssoDelete($user): void
    {
        if (empty($user->sso_id)) {
            return;
        }

        $result = static::ssoSend('DELETE', '/api/sync/users/'.$user->sso_id, [
            'base_version' => (int) ($user->sso_sync_version ?? 1),
        ]);

        if ($result && $result['status'] >= 300) {
            Log::warning('SSO sync delete ditolak (HTTP '.$result['status'].'): '.json_encode($result['body']));
        }
    }

    protected static function ssoPayload($user): array
    {
        return [
            'name' => $user->name,
            'nik' => $user->nik,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role?->name,
            'organization_unit' => $user->organizationUnit?->code,
        ];
    }

    protected static function ssoCanonical(string $field, mixed $value): mixed
    {
        return match ($field) {
            'role' => $value ? \App\Models\Role::find($value)?->name : null,
            'organization_unit' => $value ? \App\Models\OrganizationUnit::find($value)?->code : null,
            default => $value,
        };
    }
}
