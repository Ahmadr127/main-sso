<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\OrganizationType;
use App\Models\Role;

class OrganizationUnitSeeder extends Seeder
{
    public function run(): void
    {
        // Get or create manager role
        $managerRole = Role::firstOrCreate(
            ['name' => 'manager'],
            ['display_name' => 'Manager', 'description' => 'Manager unit organisasi']
        );

        $staffRole = Role::firstOrCreate(
            ['name' => 'staff'],
            ['display_name' => 'Staff', 'description' => 'Staff umum']
        );

        // NOTE: Unit & user creation is now handled by OrganizationUsersSeeder.
        // Helper pembuat user dengan password hardcoded sudah dihapus agar tidak
        // ada jalur seeding yang membuat akun dengan password yang diketahui umum.
        $this->command->info('Unit & user creation is handled by OrganizationUsersSeeder');
    }
}
