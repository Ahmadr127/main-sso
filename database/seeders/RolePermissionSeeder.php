<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;
use App\Models\Permission;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Create Permissions (idempotent)
        $permissions = [
            ['name' => 'manage_roles', 'display_name' => 'Kelola Roles', 'description' => 'Mengelola roles dan permissions'],
            ['name' => 'manage_permissions', 'display_name' => 'Kelola Permissions', 'description' => 'Mengelola permissions'],
            ['name' => 'view_dashboard', 'display_name' => 'Lihat Dashboard', 'description' => 'Melihat halaman dashboard'],
            ['name' => 'manage_users', 'display_name' => 'Kelola Users', 'description' => 'Mengelola pengguna'],
            ['name' => 'manage_organization_types', 'display_name' => 'Kelola Tipe Organisasi', 'description' => 'Mengelola tipe organisasi'],
            ['name' => 'manage_organization_units', 'display_name' => 'Kelola Unit Organisasi', 'description' => 'Mengelola unit organisasi'],
            ['name' => 'manage_sso_clients', 'display_name' => 'Kelola SSO Clients', 'description' => 'Mengelola aplikasi klien SSO yang terintegrasi'],
            ['name' => 'manage_keys', 'display_name' => 'Kelola Signing Keys', 'description' => 'Melihat, membuat, merotasi, dan mencabut OAuth2 signing key'],
            ['name' => 'view_audit_logs', 'display_name' => 'Lihat Audit Log', 'description' => 'Melihat seluruh catatan audit sistem'],
            ['name' => 'view_user_history', 'display_name' => 'Lihat Riwayat User', 'description' => 'Melihat riwayat perubahan data user'],
            ['name' => 'manage_sync', 'display_name' => 'Kelola Sinkronisasi User', 'description' => 'Mengatur sinkronisasi client dan menyelesaikan konflik'],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission['name']],
                [
                    'display_name' => $permission['display_name'],
                    'description' => $permission['description'],
                ]
            );
        }

        // Create Roles (idempotent)
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrator',
                'description' => 'Role dengan akses penuh ke sistem'
            ]
        );

        $userRole = Role::firstOrCreate(
            ['name' => 'user'],
            [
                'display_name' => 'Pengguna',
                'description' => 'Role untuk pengguna umum'
            ]
        );

        // Assign permissions to roles (idempotent, tidak menggandakan pivot)
        $adminRole->permissions()->syncWithoutDetaching(Permission::pluck('id')->all());

        $userRole->permissions()->syncWithoutDetaching(
            Permission::whereIn('name', ['view_dashboard'])->pluck('id')->all()
        );
    }
}
