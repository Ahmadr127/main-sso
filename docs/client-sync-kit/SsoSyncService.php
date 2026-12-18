<?php

namespace App\Services;

use App\Models\SsoSyncOutbox;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pengirim antrean outbox user ke Sync API SSO.
 *
 * Salin ke app/Services/SsoSyncService.php di repo client. Memakai ulang
 * konfigurasi `config('services.sso_sync')` dan cache token `sso_user_sync_token`.
 * Tidak ada pemanggilan HTTP dari request pengguna: semua pengiriman lewat command
 * `sso:sync` (lihat SsoSyncCommand.php).
 */
class SsoSyncService
{
    public const TOKEN_CACHE_KEY = 'sso_user_sync_token';

    public function enabled(): bool
    {
        return (bool) config('services.sso_sync.enabled') && (bool) config('services.sso_sync.url');
    }

    /**
     * Token client_credentials (di-cache 55 menit). Kegagalan tidak di-cache.
     */
    public function token(bool $refresh = false): ?string
    {
        if ($refresh) {
            Cache::forget(self::TOKEN_CACHE_KEY);
        }

        $token = Cache::get(self::TOKEN_CACHE_KEY);

        if ($token) {
            return $token;
        }

        $resp = Http::asForm()
            ->acceptJson()
            ->connectTimeout((int) config('services.sso_sync.connect_timeout', 3))
            ->timeout((int) config('services.sso_sync.timeout', 10))
            ->post(rtrim((string) config('services.sso_sync.url'), '/').'/oauth/token', [
                'grant_type' => 'client_credentials',
                'client_id' => config('services.sso_sync.client_id'),
                'client_secret' => config('services.sso_sync.client_secret'),
                'scope' => '',
            ]);

        $token = $resp->ok() ? $resp->json('access_token') : null;

        if ($token) {
            Cache::put(self::TOKEN_CACHE_KEY, $token, 3300);
        }

        return $token;
    }

    /**
     * @return array{status:int, body:array, error:?string, retry_after:?int}
     */
    public function send(string $method, string $path, array $payload, string $idempotencyKey): array
    {
        $url = rtrim((string) config('services.sso_sync.url'), '/').$path;

        try {
            $token = $this->token();

            if (! $token) {
                return ['status' => 0, 'body' => [], 'error' => 'Gagal memperoleh token client_credentials.', 'retry_after' => null];
            }

            $resp = $this->request($method, $url, $payload, $idempotencyKey, $token);

            // Token kedaluwarsa/dicabut: ambil token baru sekali, ulangi dengan key yang sama.
            if ($resp->status() === 401) {
                $token = $this->token(refresh: true);

                if ($token) {
                    $resp = $this->request($method, $url, $payload, $idempotencyKey, $token);
                }
            }

            $retryAfter = $resp->header('Retry-After');

            return [
                'status' => $resp->status(),
                'body' => $resp->json() ?? [],
                'error' => null,
                'retry_after' => is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null,
            ];
        } catch (Throwable $e) {
            return ['status' => 0, 'body' => [], 'error' => $e->getMessage(), 'retry_after' => null];
        }
    }

    protected function request(string $method, string $url, array $payload, string $idempotencyKey, string $token): Response
    {
        return Http::withToken($token)
            ->acceptJson()
            ->connectTimeout((int) config('services.sso_sync.connect_timeout', 3))
            ->timeout((int) config('services.sso_sync.timeout', 10))
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->send($method, $url, ['json' => $payload]);
    }

    /**
     * Proses antrean outbox secara bertahap.
     *
     * @return array{processed:int, done:int, retried:int, conflict:int, failed:int}
     */
    public function process(int $limit = 50): array
    {
        $stats = ['processed' => 0, 'done' => 0, 'retried' => 0, 'conflict' => 0, 'failed' => 0];

        if (! $this->enabled()) {
            return $stats;
        }

        $this->reclaimStuck();

        $rows = SsoSyncOutbox::query()
            ->where('status', SsoSyncOutbox::STATUS_PENDING)
            ->where(function ($q) {
                $q->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            // Jaga urutan per user: jangan kirim baris lebih baru bila baris
            // sebelumnya untuk user yang sama masih pending/processing.
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('sso_sync_outbox as earlier')
                    ->whereColumn('earlier.user_id', 'sso_sync_outbox.user_id')
                    ->whereColumn('earlier.id', '<', 'sso_sync_outbox.id')
                    ->whereIn('earlier.status', [SsoSyncOutbox::STATUS_PENDING, SsoSyncOutbox::STATUS_PROCESSING]);
            })
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        foreach ($rows as $row) {
            // Klaim atomik: hanya satu worker yang boleh memproses baris ini.
            $claimed = SsoSyncOutbox::where('id', $row->id)
                ->where('status', SsoSyncOutbox::STATUS_PENDING)
                ->update([
                    'status' => SsoSyncOutbox::STATUS_PROCESSING,
                    'attempts' => $row->attempts + 1,
                    // Visibility timeout: bila worker mati di tengah jalan, baris diambil alih.
                    'available_at' => now()->addMinutes(5),
                    'updated_at' => now(),
                ]);

            if (! $claimed) {
                continue;
            }

            $row->refresh();
            $stats['processed']++;
            $stats[$this->processRow($row)]++;
        }

        return $stats;
    }

    /**
     * Kembalikan baris `processing` yang macet (worker mati) ke `pending`.
     */
    protected function reclaimStuck(): int
    {
        $reclaimed = SsoSyncOutbox::where('status', SsoSyncOutbox::STATUS_PROCESSING)
            ->where('available_at', '<=', now())
            ->update(['status' => SsoSyncOutbox::STATUS_PENDING, 'updated_at' => now()]);

        if ($reclaimed > 0) {
            Log::warning('SSO sync: baris processing macet dikembalikan ke pending.', ['count' => $reclaimed]);
        }

        return $reclaimed;
    }

    /**
     * @return 'done'|'retried'|'conflict'|'failed'
     */
    protected function processRow(SsoSyncOutbox $row): string
    {
        $user = User::withTrashed()->find($row->user_id);
        $ssoId = $row->sso_id ?: $user?->sso_id;

        if ($row->operation === 'delete' && ! $ssoId) {
            // Belum pernah ada di SSO → tidak ada yang perlu dihapus.
            $this->markDone($row, $user, ['data' => ['sso_id' => null, 'sync_version' => null]]);

            return 'done';
        }

        [$method, $path] = match ($row->operation) {
            'create' => ['POST', '/api/sync/users'],
            'update' => ['PATCH', '/api/sync/users/'.$ssoId],
            'delete' => ['DELETE', '/api/sync/users/'.$ssoId],
            default => [null, null],
        };

        if ($method === null || ($row->operation !== 'create' && ! $ssoId)) {
            $this->markFailed($row, 0, ['message' => 'Operasi tidak dapat diproses (operation='.$row->operation.', sso_id='.($ssoId ?? 'null').').']);

            return 'failed';
        }

        $result = $this->send($method, $path, $row->payload ?? [], $row->idempotency_key);
        $status = $result['status'];
        $body = $result['body'];

        if ($status >= 200 && $status < 300) {
            $this->markDone($row, $user, $body);

            return 'done';
        }

        // 409: simpan sebagai konflik untuk diselesaikan (versi: dashboard SSO;
        // identitas bentrok: perbaiki data lokal). Tidak di-retry otomatis.
        if ($status === 409) {
            $this->markConflict($row, $body);

            return 'conflict';
        }

        if ($this->isRetryable($status)) {
            $this->markRetry($row, $status, $body, $result['error'], $result['retry_after']);

            return 'retried';
        }

        $this->markFailed($row, $status, $body, $result['error']);

        return 'failed';
    }

    protected function isRetryable(int $status): bool
    {
        // 0 = gangguan koneksi/timeout; 401 (setelah refresh token), 403 (flag/admin),
        // 408, 425, 429, dan 5xx (termasuk 503 signing_key_unavailable) layak dicoba ulang.
        return $status === 0
            || in_array($status, [401, 403, 408, 425, 429], true)
            || $status >= 500;
    }

    protected function backoffSeconds(int $attempts, ?int $retryAfter = null): int
    {
        if ($retryAfter !== null) {
            return min(1800, max(1, $retryAfter));
        }

        // 30s, 60s, 120s, ... maksimum 30 menit. Retry berlanjut sampai SSO kembali aktif.
        return min(1800, 30 * (2 ** min(max(0, $attempts - 1), 6)));
    }

    protected function markDone(SsoSyncOutbox $row, ?User $user, array $body): void
    {
        $data = $body['data'] ?? null;

        if ($user && is_array($data)) {
            $attrs = [];

            if (! empty($data['sso_id'])) {
                $attrs['sso_id'] = $data['sso_id'];
            }

            if (isset($data['sync_version'])) {
                $attrs['sso_sync_version'] = (int) $data['sync_version'];
            }

            if ($attrs !== []) {
                $attrs['sso_synced_at'] = now();
                // saveQuietly: jangan memicu event model / outbox baru.
                $user->forceFill($attrs)->saveQuietly();
            }
        }

        $row->forceFill([
            'status' => SsoSyncOutbox::STATUS_DONE,
            'sso_id' => $data['sso_id'] ?? $row->sso_id,
            'processed_at' => now(),
            'available_at' => null,
            'last_error' => null,
            'last_response' => $body,
        ])->save();

        Log::info('SSO sync sukses', [
            'outbox_id' => $row->id,
            'user_id' => $row->user_id,
            'operation' => $row->operation,
            'attempts' => $row->attempts,
            'sso_id' => $row->sso_id,
        ]);
    }

    protected function markRetry(SsoSyncOutbox $row, int $status, array $body, ?string $error, ?int $retryAfter): void
    {
        $delay = $this->backoffSeconds($row->attempts, $retryAfter);
        $message = $this->errorMessage($status, $body, $error);

        $row->forceFill([
            'status' => SsoSyncOutbox::STATUS_PENDING,
            'available_at' => now()->addSeconds($delay),
            'last_error' => $message,
            'last_response' => $body ?: null,
        ])->save();

        Log::warning('SSO sync gagal, dijadwalkan ulang', [
            'outbox_id' => $row->id,
            'user_id' => $row->user_id,
            'operation' => $row->operation,
            'attempts' => $row->attempts,
            'http_status' => $status,
            'retry_in_seconds' => $delay,
            'error' => $message,
        ]);
    }

    protected function markConflict(SsoSyncOutbox $row, array $body): void
    {
        $conflictId = $body['conflict_id'] ?? '?';
        $serverVersion = $body['server_version'] ?? '?';

        $row->forceFill([
            'status' => SsoSyncOutbox::STATUS_CONFLICT,
            'available_at' => null,
            'last_error' => 'Konflik #'.$conflictId.' (versi server '.$serverVersion.'): selesaikan di dashboard SSO.',
            'last_response' => $body,
        ])->save();

        Log::warning('SSO sync konflik', [
            'outbox_id' => $row->id,
            'user_id' => $row->user_id,
            'operation' => $row->operation,
            'conflict_id' => $body['conflict_id'] ?? null,
            'server_version' => $body['server_version'] ?? null,
            'conflicting_fields' => $body['conflicting_fields'] ?? [],
        ]);
    }

    protected function markFailed(SsoSyncOutbox $row, int $status, array $body, ?string $error = null): void
    {
        $message = $this->errorMessage($status, $body, $error);

        $row->forceFill([
            'status' => SsoSyncOutbox::STATUS_FAILED,
            'available_at' => null,
            'last_error' => $message,
            'last_response' => $body ?: null,
        ])->save();

        Log::error('SSO sync gagal permanen', [
            'outbox_id' => $row->id,
            'user_id' => $row->user_id,
            'operation' => $row->operation,
            'attempts' => $row->attempts,
            'http_status' => $status,
            'code' => $body['code'] ?? null,
            'error' => $message,
        ]);
    }

    protected function errorMessage(int $status, array $body, ?string $error): string
    {
        if ($status === 0) {
            return 'Koneksi/token: '.($error ?? 'gagal menghubungi SSO');
        }

        $message = $body['message'] ?? $error ?? 'tanpa pesan';

        return 'HTTP '.$status.($body['code'] ?? null ? ' ['.$body['code'].']' : '').': '.$message;
    }
}
