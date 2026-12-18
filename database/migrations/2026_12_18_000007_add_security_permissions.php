<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $permissions = [
        'manage_keys' => ['Kelola Signing Keys', 'Melihat, membuat, merotasi, dan mencabut OAuth2 signing key'],
        'view_audit_logs' => ['Lihat Audit Log', 'Melihat seluruh catatan audit sistem'],
        'view_user_history' => ['Lihat Riwayat User', 'Melihat riwayat perubahan data user'],
        'manage_sync' => ['Kelola Sinkronisasi User', 'Mengatur sinkronisasi client dan menyelesaikan konflik'],
    ];

    public function up(): void
    {
        $now = now();
        $permissionIds = [];

        foreach ($this->permissions as $name => [$displayName, $description]) {
            $existing = DB::table('permissions')->where('name', $name)->first();

            if ($existing) {
                $permissionIds[] = $existing->id;
                continue;
            }

            $permissionIds[] = DB::table('permissions')->insertGetId([
                'name' => $name,
                'display_name' => $displayName,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Attach ke role admin bila sudah ada (fresh install: seeder yang menangani)
        $adminRole = DB::table('roles')->where('name', 'admin')->first();

        if ($adminRole) {
            foreach ($permissionIds as $permissionId) {
                $exists = DB::table('role_permission')
                    ->where('role_id', $adminRole->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $exists) {
                    DB::table('role_permission')->insert([
                        'role_id' => $adminRole->id,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys($this->permissions))->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
