<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SigningKey extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_RETIRED = 'retired';

    public const STATUS_REVOKED = 'revoked';

    protected $table = 'signing_keys';

    protected $fillable = [
        'kid',
        'type',
        'status',
        'algorithm',
        'key_length',
        'public_key',
        'public_key_fingerprint',
        'source',
        'created_by',
        'activated_at',
        'retired_at',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected $casts = [
        'key_length' => 'integer',
        'activated_at' => 'datetime',
        'retired_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revoker()
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isRetired(): bool
    {
        return $this->status === self::STATUS_RETIRED;
    }

    public function isRevoked(): bool
    {
        return $this->status === self::STATUS_REVOKED;
    }

    public function shortFingerprint(): string
    {
        return substr($this->public_key_fingerprint, 0, 16);
    }
}
