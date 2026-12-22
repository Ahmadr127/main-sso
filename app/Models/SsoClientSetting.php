<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Passport\Client;

class SsoClientSetting extends Model
{
    protected $table = 'sso_client_settings';

    protected $primaryKey = 'client_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'client_id',
        'sync_enabled',
        'can_create_users',
        'can_update_users',
        'can_delete_users',
        'can_reset_passwords',
        'last_seen_at',
        'updated_by',
    ];

    protected $casts = [
        'sync_enabled' => 'boolean',
        'can_create_users' => 'boolean',
        'can_update_users' => 'boolean',
        'can_delete_users' => 'boolean',
        'can_reset_passwords' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function permissionLabels(): array
    {
        $labels = [];

        if ($this->sync_enabled) {
            $labels[] = 'Baca';
        }
        if ($this->can_create_users) {
            $labels[] = 'Buat';
        }
        if ($this->can_update_users) {
            $labels[] = 'Ubah';
        }
        if ($this->can_delete_users) {
            $labels[] = 'Hapus';
        }
        if ($this->can_reset_passwords) {
            $labels[] = 'Reset Password';
        }

        return $labels;
    }
}
