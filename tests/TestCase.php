<?php

namespace Tests;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;

abstract class TestCase extends BaseTestCase
{
    protected ?string $testKeyPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Layout memakai @vite (Tailwind lokal); test tidak bergantung pada manifest build.
        $this->withoutVite();

        // Arahkan signing key ke direktori temp test agar tidak menyentuh storage nyata.
        $this->testKeyPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sso-test-keys-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->testKeyPath);
        config()->set('sso.key_path', $this->testKeyPath);
        config()->set('sso.key_bits', 2048);
        Passport::loadKeysFrom($this->testKeyPath);
    }

    protected function tearDown(): void
    {
        if ($this->testKeyPath && is_dir($this->testKeyPath)) {
            File::deleteDirectory($this->testKeyPath);
        }

        parent::tearDown();
    }

    protected function createRoleWithPermissions(string $name, array $permissions): Role
    {
        $role = Role::firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst($name), 'description' => 'Test role '.$name]
        );

        $ids = [];

        foreach ($permissions as $permission) {
            $ids[] = Permission::firstOrCreate(
                ['name' => $permission],
                ['display_name' => ucfirst(str_replace('_', ' ', $permission)), 'description' => $permission]
            )->id;
        }

        $role->permissions()->syncWithoutDetaching($ids);

        return $role->fresh();
    }

    protected function makeUser(string $name = 'Test User', ?Role $role = null, array $overrides = []): User
    {
        static $counter = 0;
        $counter++;

        return User::create(array_merge([
            'name' => $name,
            'username' => 'user'.$counter.'_'.bin2hex(random_bytes(2)),
            'email' => 'user'.$counter.'_'.bin2hex(random_bytes(2)).'@example.test',
            'password' => Hash::make('password123'),
            'role_id' => $role?->id,
        ], $overrides));
    }

    protected function adminWithAllPermissions(): User
    {
        $role = $this->createRoleWithPermissions('admin', [
            'view_dashboard',
            'manage_users',
            'manage_roles',
            'manage_permissions',
            'manage_organization_types',
            'manage_organization_units',
            'manage_sso_clients',
            'manage_keys',
            'view_audit_logs',
            'view_user_history',
            'manage_sync',
        ]);

        return $this->makeUser('Admin Test', $role);
    }
}
