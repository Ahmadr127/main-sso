<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_ignores_client_role_id_and_assigns_default_user_role(): void
    {
        $adminRole = $this->createRoleWithPermissions('admin', ['manage_users', 'view_dashboard']);
        $userRole = $this->createRoleWithPermissions('user', ['view_dashboard']);

        $response = $this->post('/register', [
            'name' => 'Pendaftar Baru',
            'username' => 'pendaftar',
            'email' => 'pendaftar@example.test',
            'password' => 'rahasia12345',
            'password_confirmation' => 'rahasia12345',
            'role_id' => $adminRole->id,
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $user = User::where('username', 'pendaftar')->firstOrFail();
        $this->assertSame($userRole->id, $user->role_id);
        $this->assertNotSame($adminRole->id, $user->role_id);
        $this->assertTrue($user->hasRole('user'));
        $this->assertFalse($user->hasRole('admin'));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.register',
            'subject_type' => 'user',
            'subject_id' => (string) $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.created',
            'subject_type' => 'user',
            'subject_id' => (string) $user->id,
        ]);
    }

    public function test_registration_rejects_duplicate_nik_and_never_authenticates(): void
    {
        $this->createRoleWithPermissions('user', ['view_dashboard']);
        $this->makeUser('Existing', null, ['nik' => '3201000000000001']);

        $response = $this->from('/register')->post('/register', [
            'name' => 'Duplikat',
            'nik' => ' 3201000000000001 ',
            'username' => 'duplikat',
            'email' => 'duplikat@example.test',
            'password' => 'rahasia12345',
            'password_confirmation' => 'rahasia12345',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('nik');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'duplikat']);
    }

    public function test_user_without_role_gets_403_instead_of_500(): void
    {
        $user = $this->makeUser('Tanpa Role', null);

        $this->actingAs($user)->get('/users')->assertStatus(403);
        $this->actingAs($user)->get('/roles')->assertStatus(403);
        $this->actingAs($user)->get('/sso/keys')->assertStatus(403);
        $this->actingAs($user)->get('/audit-logs')->assertStatus(403);
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $this->assertFalse($user->hasPermission('manage_users'));
        $this->assertFalse($user->hasRole('admin'));
    }

    public function test_guest_is_redirected_to_login_for_protected_pages(): void
    {
        $this->get('/users')->assertRedirect('/login');
        $this->get('/audit-logs')->assertRedirect('/login');
        $this->get('/sso/keys')->assertRedirect('/login');
        $this->get('/sso/sync/clients')->assertRedirect('/login');
    }

    public function test_web_login_success_logout_and_failure_are_audited(): void
    {
        $this->createRoleWithPermissions('user', ['view_dashboard']);
        $user = $this->makeUser('Login User', Role::where('name', 'user')->first());

        $this->post('/login', [
            'login' => $user->username,
            'password' => 'password123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login.succeeded',
            'subject_type' => 'user',
            'subject_id' => (string) $user->id,
        ]);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.logout']);

        $failed = $this->from('/login')->post('/login', [
            'login' => $user->username,
            'password' => 'password-salah',
        ]);

        $failed->assertRedirect('/login');
        $failed->assertSessionHasErrors('login');
        $this->assertGuest();

        $log = AuditLog::where('event', 'auth.login.failed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('guest', $log->actor_type);
        $this->assertSame('invalid_credentials', $log->metadata['reason'] ?? null);
        $this->assertStringNotContainsString('password-salah', json_encode($log->toArray()));
    }

    public function test_web_login_is_throttled_after_five_failed_attempts(): void
    {
        $this->createRoleWithPermissions('user', ['view_dashboard']);
        $user = $this->makeUser('Throttle User', Role::where('name', 'user')->first());

        for ($i = 0; $i < 5; $i++) {
            $response = $this->from('/login')->post('/login', [
                'login' => $user->username,
                'password' => 'password-salah',
            ]);
            $response->assertRedirect('/login');
            $response->assertSessionHasErrors('login');
        }

        // Percobaan ke-6 dengan password benar tetap diblokir.
        $blocked = $this->from('/login')->post('/login', [
            'login' => $user->username,
            'password' => 'password123',
        ]);

        $blocked->assertRedirect('/login');
        $blocked->assertSessionHasErrors('login');
        $this->assertGuest();

        $logs = AuditLog::where('event', 'auth.login.failed')->get();
        $this->assertTrue($logs->contains(fn (AuditLog $log) => ($log->metadata['reason'] ?? null) === 'rate_limited'));
        $this->assertSame(6, $logs->count());
    }

    public function test_api_login_returns_429_json_after_five_failed_attempts(): void
    {
        $this->createRoleWithPermissions('user', ['view_dashboard']);
        $user = $this->makeUser('Api User', Role::where('name', 'user')->first());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'login' => $user->username,
                'password' => 'password-salah',
            ])->assertStatus(401)->assertJsonPath('status', 'error');
        }

        $blocked = $this->postJson('/api/login', [
            'login' => $user->username,
            'password' => 'password123',
        ]);

        $blocked->assertStatus(429)
            ->assertJsonPath('code', 'rate_limited')
            ->assertHeader('Retry-After');

        $this->assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));

        $logs = AuditLog::where('event', 'auth.api.login.failed')->get();
        $this->assertTrue($logs->contains(fn (AuditLog $log) => ($log->metadata['reason'] ?? null) === 'rate_limited'));
        $this->assertStringNotContainsString('password-salah', json_encode($logs->toArray()));
    }

    public function test_api_login_validation_error_returns_json_422(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['status', 'message', 'errors' => ['login', 'password']]);
    }
}
