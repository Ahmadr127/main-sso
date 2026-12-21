<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Field yang termasuk data tersinkron (perubahan field ini menaikkan sync_version).
     *
     * `role_id` SENGAJA TIDAK termasuk: role dikelola lokal oleh masing-masing
     * aplikasi client (RBAC tiap aplikasi berbeda), bukan disinkronkan dari SSO.
     *
     * @var list<string>
     */
    public const SYNCED_FIELDS = [
        'name',
        'nik',
        'username',
        'email',
        'password',
        'organization_unit_id',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'nik',
        'username',
        'email',
        'password',
        'role_id',
        'organization_unit_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'sync_version' => 'integer',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function hasRole($role): bool
    {
        if (! $this->role) {
            return false;
        }

        if (is_string($role)) {
            return $this->role->name === $role;
        }

        return $this->role->id === $role->id;
    }

    public function hasPermission($permission): bool
    {
        return $this->role ? $this->role->hasPermission($permission) : false;
    }

    public function organizationUnit()
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    /**
     * Soft delete sekaligus menaikkan sync_version (tombstone sinkronisasi).
     */
    protected function runSoftDelete()
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());

        $time = $this->freshTimestamp();

        $newVersion = ((int) ($this->sync_version ?? 1)) + 1;

        $columns = [
            $this->getDeletedAtColumn() => $this->fromDateTime($time),
            'sync_version' => $newVersion,
        ];

        $this->{$this->getDeletedAtColumn()} = $time;
        $this->sync_version = $newVersion;

        if ($this->usesTimestamps() && ! is_null($this->getUpdatedAtColumn())) {
            $this->{$this->getUpdatedAtColumn()} = $time;

            $columns[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query->update($columns);

        $this->syncOriginalAttributes(array_keys($columns));

        $this->fireModelEvent('trashed', false);
    }
}
