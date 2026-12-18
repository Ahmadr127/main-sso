<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit log bersifat append-only: tidak boleh diubah atau dihapus.
 */
class AuditLog extends Model
{
    protected $table = 'audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'event',
        'category',
        'actor_type',
        'actor_id',
        'actor_label',
        'client_id',
        'subject_type',
        'subject_id',
        'description',
        'old_values',
        'new_values',
        'changed_fields',
        'metadata',
        'source',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_fields' => 'array',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function isUserSubject(): bool
    {
        return $this->subject_type === 'user' && $this->subject_id !== null;
    }
}
