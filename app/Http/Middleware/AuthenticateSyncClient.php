<?php

namespace App\Http\Middleware;

use App\Models\SsoClientSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi Sync API: Bearer token OAuth2 client_credentials (bukan token user),
 * client aktif, dan sinkronisasi diaktifkan untuk client tersebut.
 */
class AuthenticateSyncClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $client = null;
        $user = null;

        try {
            $guard = Auth::guard('api');
            $client = $guard->client();
        } catch (\Throwable) {
            $client = null;
        }

        if (! $client) {
            return response()->json([
                'code' => 'unauthenticated',
                'message' => 'Bearer token client tidak valid atau tidak disertakan.',
            ], 401);
        }

        // Token client_credentials: claim `sub` = client ID. Jangan panggil
        // $guard->user() untuk token jenis ini: Passport akan mencari user
        // dengan id = UUID client, yang melempar QueryException di PostgreSQL
        // (invalid input syntax for type bigint pada users.id).
        $subject = $this->tokenSubject($request);

        if ($subject !== null && $subject !== (string) $client->id) {
            try {
                $user = $guard->user();
            } catch (\Throwable) {
                $user = null;
            }
        }

        if ($user !== null) {
            return response()->json([
                'code' => 'unauthenticated',
                'message' => 'Endpoint sinkronisasi hanya menerima token client_credentials.',
            ], 401);
        }

        if ($client->revoked || ! $client->hasGrantType('client_credentials')) {
            return response()->json([
                'code' => 'sync_disabled',
                'message' => 'Sinkronisasi tidak aktif untuk client ini.',
            ], 403);
        }

        $settings = SsoClientSetting::find($client->id);

        if (! $settings || ! $settings->sync_enabled) {
            return response()->json([
                'code' => 'sync_disabled',
                'message' => 'Sinkronisasi tidak aktif untuk client ini.',
            ], 403);
        }

        $request->attributes->set('sync_client', $client);
        $request->attributes->set('sync_settings', $settings);

        $response = $next($request);

        // Update last_seen_at hanya untuk request yang berhasil diautentikasi & diproses.
        if ($response->getStatusCode() < 400) {
            $settings->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $response;
    }

    /**
     * Ambil claim `sub` dari JWT Bearer (tanpa verifikasi — validasi kriptografis
     * sudah dilakukan TokenGuard/League saat $guard->client() dipanggil).
     */
    protected function tokenSubject(Request $request): ?string
    {
        $bearer = $request->bearerToken();

        if (! $bearer || substr_count($bearer, '.') !== 2) {
            return null;
        }

        $payload = base64_decode(strtr(explode('.', $bearer)[1], '-_', '+/'), true);

        if ($payload === false) {
            return null;
        }

        $claims = json_decode($payload, true);

        return isset($claims['sub']) ? (string) $claims['sub'] : null;
    }
}
