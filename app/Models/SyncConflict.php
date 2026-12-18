<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Passport\Client;

class SyncConflict extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED_SERVER = 'resolved_server';

    public const STATUS_RESOLVED_CLIENT = 'resolved_client';

    public const STATUS_IGNORED = 'ignored';

    protected $table = 'sync_conflicts';

    protected $fillable = [
        'client_id',
        'user_id',
        'operation',
        'idempotency_key',
        'base_version',
        'server_version',
        'conflicting_fields',
        'base_values',
        'client_values',
        'server_values',
        'status',
        'resolution_note',
        'resolved_by',
        'resolved_at',
    ];

    protected $casts = [
        'base_version' => 'integer',
        'server_version' => 'integer',
        'conflicting_fields' => 'array',
        'base_values' => 'array',
        'client_values' => 'array',
        'server_values' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
