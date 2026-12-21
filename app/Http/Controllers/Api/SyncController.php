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

    /**
     * Satu panggilan = push perubahan client + pull perubahan SSO.
     */
    public function reconcile(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            return response()->json($this->sync->reconcile(
                $this->client($request),
                $request->attributes->get('sync_settings'),
                $request->all(),
            ));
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
}
