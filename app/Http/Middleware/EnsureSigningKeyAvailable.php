<?php

namespace App\Http\Middleware;

use App\Services\SigningKeys\KeyStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoint OAuth2 (/oauth/token, /oauth/authorize, refresh) mengembalikan 503
 * dengan jelas bila signing key belum tersedia (mis. setelah emergency revoke).
 */
class EnsureSigningKeyAvailable
{
    public function __construct(protected KeyStore $store)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('oauth/token', 'oauth/token/refresh', 'oauth/authorize')) {
            return $next($request);
        }

        if ($this->store->exists()) {
            return $next($request);
        }

        if ($request->is('oauth/token*') || $request->expectsJson()) {
            return response()->json([
                'code' => 'signing_key_unavailable',
                'message' => 'Signing key belum tersedia. Hubungi administrator untuk membuat signing key.',
            ], 503);
        }

        return response(
            'Layanan SSO belum tersedia: signing key belum dibuat. Hubungi administrator.',
            503
        )->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
