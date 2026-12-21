<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Passport\Client;

/**
 * Nilai field tersinkron terakhir yang diketahui/diberikan ke sebuah client.
 *
 * Berfungsi sebagai "base" three-way merge: bila client mengirim perubahan pada
 * field yang di server juga berubah, kita bisa tahu apakah perubahannya
 * sungguh bertabrakan atau hanya beda versi.
 */
class SyncUserState extends Model
{
    protected $table = 'sync_user_states';

    protected $fillable = [
        'client_id',
        'user_id',
        'sync_version',
        'values',
        'synced_at',
    ];

    protected $casts = [
        'sync_version' => 'integer',
        'values' => 'array',
        'synced_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
