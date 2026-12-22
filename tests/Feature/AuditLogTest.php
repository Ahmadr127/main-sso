<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_crud_records_audit_logs_with_diff_and_password_flag(): void
    {
        $admin = $this->adminWithAllPermissions();
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $userRole = $this->createRoleWithPermissions('user', ['view_dashboard']);

        // Create via form admin
        $this->actingAs($admin)->post('/users', [
            'name' => 'Budi Santoso',
            'nik' => '3201999999990001',
            'username' => 'budi',
            'email' => 'budi@example.test',
            'password' => 'rahasia12345',
            'password_confirmation' => 'rahasia12345',
            'role_id' => $userRole->id,
        ])->assertRedirect(route('users.index'));

        $user = User::where('username', 'budi')->firstOrFail();
        $created = AuditLog::where('event', 'user.created')->where('subject_id', (string) $user->id)->firstOrFail();
        $this->assertSame('user', $created->subject_type);
        $this->assertSame('user', $created->category);
        $this->assertSame('web', $created->source);
        $this->assertSame('user', $created->actor_type);
        $this->assertSame((string) $admin->id, $created->actor_id);
        $this->assertSame('Budi Santoso', $created->new_values['name'] ?? null);
        $this->assertArrayNotHasKey('password', $created->new_values);
        $this->assertTrue($created->metadata['password_changed'] ?? false);
        $this->assertStringNotContainsString('rahasia12345', json_encode($created->toArray()));

        // Update profile fields
        $this->actingAs($admin)->put('/users/'.$user->id, [
            'name' => 'Budi Santoso Baru',
            'nik' => '3201999999990001',
            'username' => 'budi',
            'email' => 'budi.baru@example.test',
            'role_id' => $adminRole->id,
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame(2, $user->sync_version);

        $updated = AuditLog::where('event', 'user.updated')->where('subject_id', (string) $user->id)->latest('id')->firstOrFail();
        $this->assertContains('name', $updated->changed_fields);
        $this->assertContains('email', $updated->changed_fields);
        $this->assertContains('role', $updated->changed_fields);
        $this->assertSame('Budi Santoso', $updated->old_values['name'] ?? null);
        $this->assertSame('Budi Santoso Baru', $updated->new_values['name'] ?? null);
        $this->assertSame('budi@example.test', $updated->old_values['email'] ?? null);
        $this->assertSame('budi.baru@example.test', $updated->new_values['email'] ?? null);
        $this->assertSame('user', $updated->old_values['role'] ?? null);
        $this->assertSame('admin', $updated->new_values['role'] ?? null);

        // Update password: only flag recorded, never the value
        $this->actingAs($admin)->put('/users/'.$user->id, [
            'name' => 'Budi Santoso Baru',
            'nik' => '3201999999990001',
            'username' => 'budi',
            'email' => 'budi.baru@example.test',
            'role_id' => $adminRole->id,
            'password' => 'passwordBaru123',
            'password_confirmation' => 'passwordBaru123',
        ])->assertRedirect(route('users.index'));

        $passwordLog = AuditLog::where('event', 'user.updated')->where('subject_id', (string) $user->id)->latest('id')->firstOrFail();
        $this->assertSame(['password'], $passwordLog->changed_fields);
        $this->assertTrue($passwordLog->metadata['password_changed'] ?? false);
        $this->assertArrayNotHasKey('password', $passwordLog->old_values ?? []);
        $this->assertArrayNotHasKey('password', $passwordLog->new_values ?? []);
        $this->assertStringNotContainsString('passwordBaru123', json_encode($passwordLog->toArray()));

        // Soft delete
        $this->actingAs($admin)->delete('/users/'.$user->id)->assertRedirect(route('users.index'));
        $this->assertSoftDeleted('users', ['id' => $user->id]);

        $trashed = User::withTrashed()->findOrFail($user->id);
        // Perubahan password saja tidak menaikkan sync_version.
        $this->assertSame(3, $trashed->sync_version);

        $deleted = AuditLog::where('event', 'user.deleted')->where('subject_id', (string) $user->id)->firstOrFail();
        $this->assertSame('deleted', $deleted->new_values['status'] ?? null);

        // Restore bumps sync_version and logs restored
        $trashed->restore();
        $trashed->refresh();
        $this->assertSame(4, $trashed->sync_version);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.restored',
            'subject_type' => 'user',
            'subject_id' => (string) $user->id,
        ]);
    }

    public function test_audit_logger_strips_sensitive_keys_and_truncates_long_values(): void
    {
        $logger = app(AuditLogger::class);
        $long = str_repeat('a', 2500);

        $log = $logger->log(
            event: 'test.event',
            category: 'sync',
            description: 'Uji sanitasi',
            subject: null,
            old: [
                'name' => 'Lama',
                'password' => 'rahasia-lama',
                'client_secret' => 'secret-lama',
                'nested' => [
                    'access_token' => 'token-lama',
                    'safe' => 'lama',
                ],
            ],
            new: [
                'name' => 'Baru',
                'password' => 'rahasia-baru',
                'remember_token' => 'remember',
                'authorization' => 'Bearer abc',
                'refresh_token' => 'refresh',
                'id_token' => 'id',
                'private_key' => 'pem',
                'password_confirmation' => 'konfirmasi',
                'nested' => [
                    'secret' => 's',
                    'safe' => 'baru',
                ],
                'notes' => $long,
            ],
            metadata: [
                'token' => 'meta-token',
                'api_secret' => 'meta-secret',
                'user_password' => 'meta-password',
                'safe' => 'boleh',
            ],
        );

        $old = $log->old_values;
        $new = $log->new_values;
        $metadata = $log->metadata;

        foreach (['password', 'client_secret', 'nested'] as $key) {
            if ($key === 'nested') {
                continue;
            }
            $this->assertArrayNotHasKey($key, $old);
        }
        $this->assertArrayNotHasKey('access_token', $old['nested']);
        $this->assertSame('lama', $old['nested']['safe']);

        foreach (['password', 'remember_token', 'authorization', 'refresh_token', 'id_token', 'private_key', 'password_confirmation'] as $key) {
            $this->assertArrayNotHasKey($key, $new, "Key {$key} harus disaring");
        }
        $this->assertArrayNotHasKey('secret', $new['nested']);
        $this->assertSame('baru', $new['nested']['safe']);
        $this->assertSame(2001, mb_strlen($new['notes']));
        $this->assertStringEndsWith('…', $new['notes']);

        $this->assertArrayNotHasKey('token', $metadata);
        $this->assertArrayNotHasKey('api_secret', $metadata);
        $this->assertArrayNotHasKey('user_password', $metadata);
        $this->assertSame('boleh', $metadata['safe']);

        $this->assertSame(['name', 'nested', 'notes'], $log->changed_fields);

        $encoded = json_encode($log->toArray());
        foreach (['rahasia-lama', 'rahasia-baru', 'secret-lama', 'token-lama', 'refresh', 'meta-token', 'meta-password', 'Bearer abc'] as $needle) {
            $this->assertStringNotContainsString($needle, $encoded);
        }
    }

    public function test_audit_log_is_append_only(): void
    {
        $log = app(AuditLogger::class)->log(
            event: 'test.append_only',
            category: 'system',
            description: 'Tidak boleh diubah',
        );

        $log->description = 'Diubah';
        $this->assertFalse($log->save());

        $this->assertFalse($log->update(['description' => 'Diubah lagi']));

        $this->assertFalse($log->delete());

        $fresh = AuditLog::findOrFail($log->id);
        $this->assertSame('Tidak boleh diubah', $fresh->description);
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    public function test_audit_log_page_requires_permission_and_supports_filters(): void
    {
        $admin = $this->adminWithAllPermissions();
        $this->makeUser('Target Filter', null, ['name' => 'Target Filter']);

        $noAccess = $this->makeUser('Tanpa Akses', $this->createRoleWithPermissions('plain', ['view_dashboard']));
        $this->actingAs($noAccess)->get('/audit-logs')->assertStatus(403);

        $index = $this->actingAs($admin)->get('/audit-logs');
        $index->assertOk();
        $index->assertSee('Audit Log');

        $filtered = $this->actingAs($admin)->get('/audit-logs?category=user&event=user.created');
        $filtered->assertOk();
        $logs = $filtered->viewData('logs');
        $this->assertGreaterThan(0, $logs->total());
        foreach ($logs as $log) {
            $this->assertSame('user', $log->category);
            $this->assertSame('user.created', $log->event);
        }

        $log = AuditLog::where('event', 'user.created')->firstOrFail();
        $show = $this->actingAs($admin)->get('/audit-logs/'.$log->id);
        $show->assertOk();
        $show->assertSee($log->description);

        $this->actingAs($admin)->get('/audit-logs/999999')->assertNotFound();
    }

    public function test_audit_log_default_date_filter_is_current_month(): void
    {
        $admin = $this->adminWithAllPermissions();

        $old = app(AuditLogger::class)->log('test.old', 'test', 'Log bulan lalu');
        DB::table('audit_logs')->where('id', $old->id)->update([
            'created_at' => now()->subMonthNoOverflow()->startOfMonth(),
        ]);

        $response = $this->actingAs($admin)->get('/audit-logs');
        $response->assertOk();
        $response->assertSee('value="'.now()->startOfMonth()->toDateString().'"', false);
        $response->assertSee('value="'.now()->endOfMonth()->toDateString().'"', false);

        $logs = $response->viewData('logs');
        $this->assertTrue($logs->total() > 0);
        $this->assertFalse($logs->getCollection()->contains('id', $old->id));

        // Parameter tanggal dikosongkan -> semua periode ditampilkan.
        $all = $this->actingAs($admin)->get('/audit-logs?date_from=&date_to=');
        $all->assertOk();
        $this->assertTrue($all->viewData('logs')->getCollection()->contains('id', $old->id));
    }

    public function test_audit_log_filter_by_subject_actor_and_search(): void
    {
        $admin = $this->adminWithAllPermissions();
        $target = $this->makeUser('Budi Filter', null, ['name' => 'Budi Filter']);

        $bySubject = $this->actingAs($admin)->get('/audit-logs?subject=user:'.$target->id);
        $bySubject->assertOk();
        $this->assertGreaterThan(0, $bySubject->viewData('logs')->total());
        foreach ($bySubject->viewData('logs') as $log) {
            $this->assertSame('user', $log->subject_type);
            $this->assertSame((string) $target->id, $log->subject_id);
        }

        $byActor = $this->actingAs($admin)->get('/audit-logs?actor='.$admin->id.'&actor_type=user');
        $byActor->assertOk();
        foreach ($byActor->viewData('logs') as $log) {
            $this->assertSame((string) $admin->id, $log->actor_id);
        }

        $bySearch = $this->actingAs($admin)->get('/audit-logs?q=Budi+Filter');
        $bySearch->assertOk();
        $this->assertGreaterThan(0, $bySearch->viewData('logs')->total());
    }

    public function test_user_history_page_shows_changes_for_active_and_trashed_users(): void
    {
        $admin = $this->adminWithAllPermissions();
        $userRole = $this->createRoleWithPermissions('user', ['view_dashboard']);

        $this->actingAs($admin)->post('/users', [
            'name' => 'Riwayat User',
            'nik' => '3201777777770001',
            'username' => 'riwayat',
            'email' => 'riwayat@example.test',
            'password' => 'rahasia12345',
            'password_confirmation' => 'rahasia12345',
            'role_id' => $userRole->id,
        ]);
        $user = User::where('username', 'riwayat')->firstOrFail();

        $this->actingAs($admin)->put('/users/'.$user->id, [
            'name' => 'Riwayat User Diubah',
            'nik' => '3201777777770001',
            'username' => 'riwayat',
            'email' => 'riwayat@example.test',
            'role_id' => $userRole->id,
        ]);
        $this->actingAs($admin)->delete('/users/'.$user->id);

        // Halaman riwayat tetap dapat dibuka untuk user yang sudah di-soft delete.
        $history = $this->actingAs($admin)->get('/users/'.$user->id.'/history');
        $history->assertOk();
        $history->assertSee('Riwayat User Diubah');

        $logs = $history->viewData('logs');
        $events = $logs->pluck('event')->all();
        $this->assertContains('user.created', $events);
        $this->assertContains('user.updated', $events);
        $this->assertContains('user.deleted', $events);

        // Filter event
        $onlyUpdated = $this->actingAs($admin)->get('/users/'.$user->id.'/history?event=user.updated');
        $onlyUpdated->assertOk();
        $this->assertSame(1, $onlyUpdated->viewData('logs')->total());

        // Filter source: aksi admin web -> source web
        $webOnly = $this->actingAs($admin)->get('/users/'.$user->id.'/history?source=web');
        $webOnly->assertOk();
        $this->assertGreaterThan(0, $webOnly->viewData('logs')->total());

        $syncOnly = $this->actingAs($admin)->get('/users/'.$user->id.'/history?source=sync');
        $syncOnly->assertOk();
        $this->assertSame(0, $syncOnly->viewData('logs')->total());

        // Permission view_user_history saja cukup untuk riwayat, tapi tidak untuk audit log
        $historyRole = $this->createRoleWithPermissions('history_viewer', ['view_user_history']);
        $viewer = $this->makeUser('Viewer Riwayat', $historyRole);
        $this->actingAs($viewer)->get('/users/'.$user->id.'/history')->assertOk();
        $this->actingAs($viewer)->get('/audit-logs')->assertStatus(403);

        $noAccess = $this->makeUser('Tanpa Riwayat', $this->createRoleWithPermissions('no_history', ['view_dashboard']));
        $this->actingAs($noAccess)->get('/users/'.$user->id.'/history')->assertStatus(403);

        $this->actingAs($admin)->get('/users/999999/history')->assertNotFound();
    }
}
