<?php

/**
 * REFERENCE SKELETON (opsional) — salin ke app/Sync/SsoSyncClient.php di repo client.
 * Bukan kode yang dijalankan main-sso. Kontrak: docs/sync-integration-guide.md
 *
 * Catatan: untuk pola utama (Transactional Outbox, lihat SyncsSsoUser.php +
 * SsoSyncService.php + SsoSyncCommand.php di kit ini) file ini TIDAK diperlukan —
 * push sudah ditangani SsoSyncService. Skeleton ini hanya referensi bila client
 * memang butuh pull berkala dari SSO (tidak dipakai secara default).
 */

namespace App\Sync;

use Illuminate\Support\Facades\Http;

class SsoSyncClientExample
{
    protected ?string $cachedToken = null;

    protected \DateTimeImmutable|null $tokenExpiresAt = null;

    public function token(): string
    {
        if ($this->cachedToken && $this->tokenExpiresAt && $this->tokenExpiresAt > new \DateTimeImmutable('+30 seconds')) {
            return $this->cachedToken;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->post(config('services.sso_sync.url').'/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => config('services.sso_sync.client_id'),
                'client_secret' => config('services.sso_sync.client_secret'),
                'scope' => '',
            ])
            ->throw();

        $this->cachedToken = $response->json('access_token');
        $this->tokenExpiresAt = new \DateTimeImmutable('+'.((int) $response->json('expires_in', 3600)).' seconds');

        return $this->cachedToken;
    }

    /**
     * @return array{data: array, meta: array{next_cursor: ?string, has_more: bool}}
     */
    public function pull(?string $cursor, int $limit = 200): array
    {
        $query = array_filter(['limit' => $limit, 'cursor' => $cursor], fn ($v) => $v !== null);

        return Http::withToken($this->token())
            ->acceptJson()
            ->get(config('services.sso_sync.url').'/api/sync/users', $query)
            ->throw()
            ->json();
    }

    /**
     * Push satu operasi outbox. $idempotencyKey WAJIB persisten per baris outbox
     * dan dipakai ulang pada retry (timeout/5xx/429).
     *
     * @return array{status: int, body: array, replay: bool}
     */
    public function push(string $method, string $uri, array $payload, string $idempotencyKey): array
    {
        $response = Http::withToken($this->token())
            ->acceptJson()
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->send($method, config('services.sso_sync.url').$uri, ['json' => $payload]);

        return [
            'status' => $response->status(),
            'body' => $response->json() ?? [],
            'replay' => $response->header('X-Idempotent-Replay') === 'true',
        ];
    }

    // Contoh pemakaian di command sso:sync:
    //
    // $client = new SsoSyncClientExample;
    //
    // foreach ($pendingOutbox as $row) {
    //     $result = $client->push($row->method, $row->uri, $row->payload, $row->idempotency_key);
    //     match (true) {
    //         $result['status'] < 300 => $row->markSucceeded($result['body']['data'] ?? null),
    //         $result['status'] === 409 => $row->markConflict($result['body']),
    //         in_array($result['status'], [429, 500, 502, 503, 504]) => $row->scheduleRetry(),
    //         default => $row->markFailed($result['body']),
    //     };
    // }
    //
    // $cursor = $storedCursor;
    // do {
    //     $page = $client->pull($cursor);
    //     SyncContext::disableOutbox(fn () => $applier->applyMany($page['data']));
    //     $cursor = $page['meta']['next_cursor'];
    // } while ($page['meta']['has_more']);
    // simpan $cursor hanya setelah semua halaman berhasil diterapkan.
}
