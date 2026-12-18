<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\DB;

class TokenRevoker
{
    /**
     * Cabut seluruh access token, refresh token, dan auth code milik user.
     *
     * @return array{access_tokens: int, refresh_tokens: int, auth_codes: int}
     */
    public function revokeForUser(int $userId): array
    {
        $tokenIds = DB::table('oauth_access_tokens')
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->pluck('id');

        $refresh = 0;

        if ($tokenIds->isNotEmpty()) {
            $refresh = DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', $tokenIds)
                ->where('revoked', false)
                ->update(['revoked' => true]);
        }

        $access = DB::table('oauth_access_tokens')
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->update(['revoked' => true]);

        $codes = DB::table('oauth_auth_codes')
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->update(['revoked' => true]);

        return [
            'access_tokens' => $access,
            'refresh_tokens' => $refresh,
            'auth_codes' => $codes,
        ];
    }

    /**
     * Cabut seluruh access token & auth code (mis. saat rotasi signing key).
     * Refresh token sengaja dipertahankan agar client bisa menukar access token baru.
     *
     * @return array{access_tokens: int, auth_codes: int}
     */
    public function revokeAccessTokensAndAuthCodes(): array
    {
        $access = DB::table('oauth_access_tokens')
            ->where('revoked', false)
            ->update(['revoked' => true]);

        $codes = DB::table('oauth_auth_codes')
            ->where('revoked', false)
            ->update(['revoked' => true]);

        return ['access_tokens' => $access, 'auth_codes' => $codes];
    }

    /**
     * Cabut seluruh token (access, refresh, auth code) untuk emergency revoke key.
     *
     * @return array{access_tokens: int, refresh_tokens: int, auth_codes: int}
     */
    public function revokeAll(): array
    {
        $access = DB::table('oauth_access_tokens')
            ->where('revoked', false)
            ->update(['revoked' => true]);

        $refresh = DB::table('oauth_refresh_tokens')
            ->where('revoked', false)
            ->update(['revoked' => true]);

        $codes = DB::table('oauth_auth_codes')
            ->where('revoked', false)
            ->update(['revoked' => true]);

        return [
            'access_tokens' => $access,
            'refresh_tokens' => $refresh,
            'auth_codes' => $codes,
        ];
    }

    /**
     * Cabut token client_credentials milik satu client.
     */
    public function revokeClientTokens(string $clientId): int
    {
        return DB::table('oauth_access_tokens')
            ->where('client_id', $clientId)
            ->whereNull('user_id')
            ->where('revoked', false)
            ->update(['revoked' => true]);
    }

    /**
     * Jumlah token aktif yang akan terdampak oleh rotasi/pencabutan key.
     *
     * @return array{access_tokens: int, refresh_tokens: int}
     */
    public function impactCounts(): array
    {
        $now = now();

        $access = DB::table('oauth_access_tokens')
            ->where('revoked', false)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->count();

        $refresh = DB::table('oauth_refresh_tokens')
            ->where('revoked', false)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->count();

        return ['access_tokens' => $access, 'refresh_tokens' => $refresh];
    }
}
