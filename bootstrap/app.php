<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Daftarkan alias middleware SSO eligibility check & sync client
        $middleware->alias([
            'sso.eligible' => \App\Http\Middleware\CheckSsoEligible::class,
            'sync.client' => \App\Http\Middleware\AuthenticateSyncClient::class,
        ]);

        // Cek ketersediaan signing key untuk semua request /oauth/* (termasuk /oauth/token
        // yang tidak berada dalam middleware group web/api).
        $middleware->append(\App\Http\Middleware\EnsureSigningKeyAvailable::class);

        // Tambahkan middleware ke web group — akan berjalan di semua request web
        // termasuk route /oauth/authorize Passport
        // Middleware sendiri hanya memblokir pada path /oauth/authorize
        $middleware->appendToGroup('web', \App\Http\Middleware\CheckSsoEligible::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Format error terstruktur khusus Sync API (/api/sync/*)
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/sync/*')) {
                return response()->json([
                    'code' => 'unauthenticated',
                    'message' => 'Autentikasi diperlukan.',
                ], 401);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/sync/*')) {
                return response()->json([
                    'code' => 'rate_limited',
                    'message' => 'Terlalu banyak permintaan. Coba lagi nanti.',
                ], 429)->withHeaders($e->getHeaders());
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/sync/*')) {
                return response()->json([
                    'code' => 'validation_failed',
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/sync/*')) {
                return response()->json([
                    'code' => 'not_found',
                    'message' => 'Endpoint atau data tidak ditemukan.',
                ], 404);
            }
        });
    })->create();
