<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Salin ke app/Models/SsoSyncOutbox.php di repo client.
 *
 * Antrean perubahan user lokal yang harus dikirim ke SSO (transactional outbox).
 * Baris ditulis di transaksi DB yang sama dengan perubahan user (lihat
 * App\Traits\SyncsSsoUser) dan diproses oleh `php artisan sso:sync`.
 */
class SsoSyncOutbox extends Model
{
    protected $table = 'sso_sync_outbox';

    protected $fillable = [
        'user_id',
        'operation',
        'sso_id',
        'payload',
        'base_version',
        'idempotency_key',
        'status',
        'attempts',
        'last_error',
        'last_response',
        'available_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'last_response' => 'array',
            'base_version' => 'integer',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_CONFLICT = 'conflict';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DONE = 'done';
}
