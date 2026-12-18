<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Sync\SyncException;
use App\Services\Sync\UserSyncService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Client;

class SyncController extends Controller
{
    public function __construct(protected UserSyncService $sync)
    {
    }

    public function pull(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertAllowed($request, 'sync_enabled');

            return response()->json($this->sync->pull($request));
        });
    }

    public function store(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertAllowed($request, 'can_create_users');

            return $this->sync->create(
                $this->client($request),
                $request->all(),
                $request->header('Idempotency-Key'),
            );
        });
    }

    public function update(Request $request, string $ssoId): JsonResponse
    {
        return $this->respond(function () use ($request, $ssoId) {
            $this->assertAllowed($request, 'can_update_users');

            return $this->sync->update(
                $this->client($request),
                $this->parseSsoId($ssoId),
                $request->all(),
                $request->header('Idempotency-Key'),
            );
        });
    }

    public function destroy(Request $request, string $ssoId): JsonResponse
    {
        return $this->respond(function () use ($request, $ssoId) {
            $this->assertAllowed($request, 'can_delete_users');

            return $this->sync->delete(
                $this->client($request),
                $this->parseSsoId($ssoId),
                $request->all(),
                $request->header('Idempotency-Key'),
            );
        });
    }

    protected function respond(Closure $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (SyncException $e) {
            return response()->json($e->toArray(), $e->status);
        }
    }

    protected function client(Request $request): Client
    {
        $client = $request->attributes->get('sync_client');

        if (! $client instanceof Client) {
            throw new SyncException('unauthenticated', 'Bearer token client tidak valid.', 401);
        }

        return $client;
    }

    protected function assertAllowed(Request $request, string $flag): void
    {
        $settings = $request->attributes->get('sync_settings');

        if (! $request->attributes->get('sync_client') || ! $settings) {
            throw new SyncException('unauthenticated', 'Bearer token client tidak valid.', 401);
        }

        if (! $settings->sync_enabled) {
            throw new SyncException('sync_disabled', 'Sinkronisasi tidak aktif untuk client ini.', 403);
        }

        if (! $settings->{$flag}) {
            throw new SyncException('sync_forbidden', 'Client tidak memiliki izin untuk operasi ini.', 403);
        }
    }

    protected function parseSsoId(string $ssoId): int
    {
        if (! ctype_digit($ssoId)) {
            throw new SyncException('not_found', 'User tidak ditemukan.', 404);
        }

        return (int) $ssoId;
    }
}
