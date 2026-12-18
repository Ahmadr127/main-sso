<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncOperation extends Model
{
    protected $table = 'sync_operations';

    public $timestamps = false;

    protected $fillable = [
        'client_id',
        'idempotency_key',
        'operation',
        'user_id',
        'request_hash',
        'status',
        'http_status',
        'response_body',
        'created_at',
    ];

    protected $casts = [
        'response_body' => 'array',
        'http_status' => 'integer',
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
