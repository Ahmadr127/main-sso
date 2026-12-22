<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Role;
use App\Models\SsoClientSetting;
use App\Models\SyncConflict;
use App\Models\User;
use App\Services\SigningKeys\KeyStore;
use App\Services\SigningKeys\SigningKeyService;
use App\Services\Sync\SsoClientSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

class SyncApiTest extends TestCase
{
    use RefreshDatabase;

    private static ?array $keyPair = null;

    private User $admin;

    private Role $userRole;

    private Role $plainRole;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$keyPair === null) {
            self::$keyPair = app(KeyStore::class)->generateKeyPair(2048);
        }

        [$private, $public] = self::$keyPair;
        file_put_contents($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key', $private);
        file_put_contents($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key', $public);

        $this->admin = $this->adminWithAllPermissions();
        app(SigningKeyService::class)->syncFromFiles('cli', $this->admin);

        $this->userRole = $this->createRoleWithPermissions('user', ['view_dashboard']);
        $this->plainRole = $this->createRoleWithPermissions('plain', ['view_dashboard']);
    }

    // ---------------------------------------------------------------------
    // Helper
    // ---------------------------------------------------------------------

    private function resetApiState(): void
    {
        Once::flush();
        Auth::forgetGuards();
    }

    /**
     * @return array{0: Client, 1: string} [client, plain secret]
     */
    private function createSyncClient(string $name = 'Sync Client', bool $enable = true, array $flags = []): array
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            $name,
            ['https://client.example/callback']
        );
        $secret = $client->plainSecret;

        if ($enable) {
            app(SsoClientSettingService::class)->update($client, array_merge([
                'sync_enabled' => true,
                'can_create_users' => true,
                'can_update_users' => true,
                'can_delete_users' => true,
            ], $flags), $this->admin);
        }

        return [$client->fresh(), (string) $secret];
    }

    private function createPersonalAccessClient(): Client
    {
        $client = app(ClientRepository::class)->createPersonalAccessGrantClient('Personal Access Test Client');
        $this->resetApiState();

        return $client;
    }

    private function issueToken(Client $client, string $secret)
    {
        $this->resetApiState();
        $this->flushHeaders();

        return $this->call('POST', '/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $client->id,
            'client_secret' => $secret,
            'scope' => '',
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    }

    private function issueTokenString(Client $client, string $secret): string
    {
        $response = $this->issueToken($client, $secret);
        $response->assertOk();

        $token = $response->json('access_token');
        $this->assertNotEmpty($token);

        return (string) $token;
    }

    private function syncCall(string $method, string $uri, string $token, array $data = [], array $headers = [])
    {
        $this->resetApiState();
        $this->flushHeaders();

        $headers = array_merge([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$token,
        ], $headers);

        return $this->json($method, $uri, $data, $headers);
    }

    private function makeOrgUnit(string $code = 'KEU', string $name = 'Keuangan'): OrganizationUnit
    {
        $type = OrganizationType::firstOrCreate(
            ['name' => 'Departemen'],
            ['display_name' => 'Departemen', 'level' => 2]
        );

        return OrganizationUnit::firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'type_id' => $type->id, 'is_active' => true]
        );
    }

    private function webAsAdmin(): static
    {
        $this->flushHeaders();
        $this->actingAs($this->admin);

        return $this;
    }

    // (a) Token client_credentials + autentikasi
    public function test_client_credentials_token_issued_audited_and_invalid_credentials_rejected(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Token');

        $this->resetApiState();
        $response = $this->issueToken($client, $secret);
        $response->assertOk()->assertJsonStructure(['access_token', 'token_type', 'expires_in']);
        $token = (string) $response->json('access_token');

        $log = AuditLog::where('event', 'oauth.token.issued')->latest('id')->firstOrFail();
        $this->assertSame('client', $log->actor_type);
        $this->assertSame((string) $client->id, $log->actor_id);
        $this->assertSame('Client Token', $log->actor_label);
        $this->assertSame((string) $client->id, $log->client_id);
        $this->assertSame('api', $log->source);
        $this->assertArrayHasKey('user_id', $log->metadata);
        $this->assertNull($log->metadata['user_id']);
        $this->assertSame((string) $client->id, $log->metadata['client_id'] ?? null);
        $this->assertNotEmpty($log->metadata['token_id'] ?? null);
        $this->assertStringNotContainsString($token, json_encode($log->toArray()));
        $this->assertStringNotContainsString($secret, json_encode($log->toArray()));

        // Secret salah -> 401
        $this->issueToken($client, 'secret-salah-total')->assertStatus(401);

        // Tanpa bearer -> 401 unauthenticated
        $this->resetApiState();
        $this->flushHeaders();
        $this->json('GET', '/api/sync/users', [], ['Accept' => 'application/json'])
            ->assertStatus(401)->assertJsonPath('code', 'unauthenticated');

        // Bearer tidak valid -> 401 unauthenticated
        $this->syncCall('GET', '/api/sync/users', 'token-tidak-valid')
            ->assertStatus(401)->assertJsonPath('code', 'unauthenticated');

        // Token user (personal access) ditolak di endpoint sync
        $this->createPersonalAccessClient();
        $user = $this->makeUser('Pemilik Personal Token', $this->userRole);
        $userToken = $user->createToken('test-personal')->accessToken;

        $this->syncCall('GET', '/api/sync/users', $userToken)
            ->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    }

    // (b) Settings dashboard + flag izin
    public function test_sync_settings_dashboard_gating_and_flag_changes(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Settings', false);

        $this->get('/sso/sync/clients')->assertRedirect('/login');

        $plain = $this->makeUser('Tanpa Izin Sync', $this->plainRole);
        $this->actingAs($plain)->get('/sso/sync/clients')->assertStatus(403);
        $this->actingAs($plain)->get('/sso/sync/conflicts')->assertStatus(403);
        $this->actingAs($plain)->get('/sso/sync/operations')->assertStatus(403);

        $index = $this->webAsAdmin()->get('/sso/sync/clients');
        $index->assertOk()->assertSee('Client Settings');

        // Nilai non-boolean ditolak
        $this->webAsAdmin()->from('/sso/sync/clients')
            ->put(route('sso.sync.clients.update', $client->id), ['sync_enabled' => 'bukan-boolean'])
            ->assertSessionHasErrors('sync_enabled');

        // Aktifkan semua flag via dashboard
        $this->webAsAdmin()->put(route('sso.sync.clients.update', $client->id), [
            'sync_enabled' => '1',
            'can_create_users' => '1',
            'can_update_users' => '1',
            'can_delete_users' => '1',
        ])->assertRedirect(route('sso.sync.clients.index'))->assertSessionHas('success');

        $settings = SsoClientSetting::findOrFail($client->id);
        $this->assertTrue($settings->sync_enabled);
        $this->assertTrue($settings->can_create_users);
        $this->assertTrue($settings->can_update_users);
        $this->assertTrue($settings->can_delete_users);
        $this->assertContains('client_credentials', $client->fresh()->grant_types);

        $log = AuditLog::where('event', 'sync.settings.updated')
            ->where('subject_type', 'sso_client_setting')
            ->where('subject_id', (string) $client->id)
            ->latest('id')->firstOrFail();
        $this->assertSame((string) $client->id, $log->metadata['client_id'] ?? null);
        $this->assertTrue($log->new_values['sync_enabled'] ?? false);
        $this->assertContains('client_credentials', $log->new_values['grant_types'] ?? []);

        // Token client_credentials kini bisa dipakai
        $token = $this->issueTokenString($client, $secret);
        $this->syncCall('GET', '/api/sync/users', $token)->assertOk();

        // Flag can_create_users=false -> POST ditolak sync_forbidden (token tetap valid)
        SsoClientSetting::where('client_id', $client->id)->update(['can_create_users' => false]);
        $this->syncCall('POST', '/api/sync/users', $token, [
            'name' => 'Tidak Boleh',
            'username' => 'tidak-boleh',
            'email' => 'tidak-boleh@example.test',
        ], ['Idempotency-Key' => 'forbidden-1'])
            ->assertStatus(403)->assertJsonPath('code', 'sync_forbidden');

        // sync_enabled=false di settings (grant masih ada, token belum dicabut) -> 403 sync_disabled
        SsoClientSetting::where('client_id', $client->id)->update(['sync_enabled' => false]);
        $this->syncCall('GET', '/api/sync/users', $token)
            ->assertStatus(403)->assertJsonPath('code', 'sync_disabled');

        // Nonaktifkan via service: grant client_credentials dicabut + token beredar dicabut
        $this->resetApiState();
        app(SsoClientSettingService::class)->update($client->fresh(), [
            'sync_enabled' => false,
            'can_create_users' => false,
            'can_update_users' => false,
            'can_delete_users' => false,
        ], $this->admin);

        $fresh = $client->fresh();
        $this->assertNotContains('client_credentials', $fresh->grant_types);
        $this->assertContains('authorization_code', $fresh->grant_types);
        $this->assertTrue(
            DB::table('oauth_access_tokens')->where('client_id', $client->id)->where('revoked', true)->exists()
        );

        // Client public (non-confidential) tidak bisa diaktifkan
        $public = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            'Client Public', ['https://client.example/cb'], false
        );
        $this->webAsAdmin()->from('/sso/sync/clients')
            ->put(route('sso.sync.clients.update', $public->id), ['sync_enabled' => '1'])
            ->assertSessionHasErrors('sync_enabled');

        // Client yang sudah dicabut (revoked) tidak bisa diaktifkan
        [$revokedClient] = $this->createSyncClient('Client Revoked', false);
        $revokedClient->forceFill(['revoked' => true])->save();
        $this->webAsAdmin()->from('/sso/sync/clients')
            ->put(route('sso.sync.clients.update', $revokedClient->id), ['sync_enabled' => '1'])
            ->assertSessionHasErrors('sync_enabled');
    }

    // (c) Pull: paginasi cursor, tombstone, bentuk snapshot
    public function test_pull_pagination_cursor_tombstone_and_snapshot_shape(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Pull');
        $unit = $this->makeOrgUnit();

        $a = $this->makeUser('User A', $this->userRole, ['organization_unit_id' => $unit->id]);
        $b = $this->makeUser('User B', $this->userRole);
        $c = $this->makeUser('User C', $this->userRole);

        $base = now()->copy()->subMinutes(5);
        DB::table('users')->where('id', $this->admin->id)->update(['updated_at' => $base->copy()->subSeconds(40)]);
        DB::table('users')->where('id', $a->id)->update(['updated_at' => $base->copy()->subSeconds(30)]);
        DB::table('users')->where('id', $b->id)->update(['updated_at' => $base->copy()->subSeconds(20)]);
        DB::table('users')->where('id', $c->id)->update(['updated_at' => $base->copy()->subSeconds(10)]);

        $c->delete(); // tombstone: updated_at = sekarang

        $token = $this->issueTokenString($client, $secret);

        $page1 = $this->syncCall('GET', '/api/sync/users?limit=2', $token);
        $page1->assertOk();
        $data1 = $page1->json('data');
        $this->assertCount(2, $data1);
        $this->assertTrue($page1->json('meta.has_more'));
        $this->assertNotEmpty($page1->json('meta.next_cursor'));
        $this->assertNotEmpty($page1->json('meta.server_time'));

        $page2 = $this->syncCall('GET', '/api/sync/users?limit=2&cursor='.urlencode((string) $page1->json('meta.next_cursor')), $token);
        $page2->assertOk();
        $data2 = $page2->json('data');
        $this->assertCount(2, $data2);
        $this->assertFalse($page2->json('meta.has_more'));

        $ids1 = array_column($data1, 'sso_id');
        $ids2 = array_column($data2, 'sso_id');
        $this->assertEmpty(array_intersect($ids1, $ids2), 'Halaman pull tidak boleh duplikat');

        $allIds = User::withTrashed()->pluck('id')->all();
        $this->assertEqualsCanonicalizing($allIds, array_merge($ids1, $ids2));

        $byId = collect(array_merge($data1, $data2))->keyBy('sso_id');

        // Bentuk snapshot
        $snapA = $byId[$a->id];
        foreach (['sso_id', 'name', 'nik', 'username', 'email', 'role', 'organization_unit', 'sync_version', 'updated_at', 'deleted_at'] as $key) {
            $this->assertArrayHasKey($key, $snapA);
        }
        $this->assertSame('user', $snapA['role']['name'] ?? null);
        $this->assertSame($unit->id, $snapA['organization_unit']['id'] ?? null);
        $this->assertSame('KEU', $snapA['organization_unit']['code'] ?? null);
        $this->assertSame('Departemen', $snapA['organization_unit']['type'] ?? null);
        $this->assertSame(1, $snapA['sync_version']);
        $this->assertNull($snapA['deleted_at']);
        $this->assertArrayNotHasKey('password', $snapA);

        // Tombstone C
        $snapC = $byId[$c->id];
        $this->assertNotNull($snapC['deleted_at']);
        $this->assertSame(2, $snapC['sync_version']);

        // Cursor tidak valid -> 422 validation_failed errors.cursor
        $this->syncCall('GET', '/api/sync/users?cursor=%%%-tidak-valid', $token)
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['cursor']]);

        // last_seen_at client diperbarui
        $this->assertNotNull(SsoClientSetting::find($client->id)->last_seen_at);
    }

    // (d) Create: sukses, idempotency, identitas ganda, validasi
    public function test_create_user_idempotency_identity_and_validation(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Create');
        $unit = $this->makeOrgUnit();
        $existing = $this->makeUser('Sudah Ada', $this->userRole, [
            'nik' => '3201010101010001',
            'username' => 'sudah-ada',
            'email' => 'sudah-ada@example.test',
        ]);

        $token = $this->issueTokenString($client, $secret);

        $payload = [
            'name' => 'User Baru Sync',
            'nik' => '3201010101010002',
            'username' => 'baru-sync',
            'email' => 'baru-sync@example.test',
            'role' => 'user',
            'organization_unit' => 'keu',
        ];

        $created = $this->syncCall('POST', '/api/sync/users', $token, $payload, ['Idempotency-Key' => 'create-1']);
        $created->assertStatus(201);
        $newId = $created->json('data.sso_id');
        $this->assertNotEmpty($newId);
        $this->assertSame('User Baru Sync', $created->json('data.name'));
        $this->assertSame(1, $created->json('data.sync_version'));
        $this->assertSame('KEU', $created->json('data.organization_unit.code'));
        $this->assertSame('user', $created->json('data.role.name'));

        $log = AuditLog::where('event', 'user.created')->where('subject_id', (string) $newId)->firstOrFail();
        $this->assertSame('client', $log->actor_type);
        $this->assertSame((string) $client->id, $log->actor_id);
        $this->assertSame('sync', $log->source);

        // Replay: key sama, urutan key berbeda -> respons tersimpan + header replay
        $reordered = [
            'organization_unit' => 'keu',
            'role' => 'user',
            'email' => 'baru-sync@example.test',
            'username' => 'baru-sync',
            'nik' => '3201010101010002',
            'name' => 'User Baru Sync',
        ];
        $replay = $this->syncCall('POST', '/api/sync/users', $token, $reordered, ['Idempotency-Key' => 'create-1']);
        $replay->assertStatus(201)->assertHeader('X-Idempotent-Replay', 'true');
        $this->assertSame($newId, $replay->json('data.sso_id'));
        $this->assertSame(1, User::where('username', 'baru-sync')->count());

        // Key sama, payload berbeda -> 422 idempotency_key_reused
        $different = $payload;
        $different['name'] = 'Nama Lain';
        $this->syncCall('POST', '/api/sync/users', $token, $different, ['Idempotency-Key' => 'create-1'])
            ->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reused');

        // Idempotency-Key wajib & maksimal 64 karakter
        $this->syncCall('POST', '/api/sync/users', $token, $payload)
            ->assertStatus(422)->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['idempotency_key']]);

        $this->syncCall('POST', '/api/sync/users', $token, $payload, ['Idempotency-Key' => str_repeat('a', 65)])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['idempotency_key']]);

        // Identitas ganda: nik / username / email -> 409 identity_exists
        foreach ([
            ['field' => 'nik', 'value' => '3201010101010001'],
            ['field' => 'username', 'value' => 'sudah-ada'],
            ['field' => 'email', 'value' => 'sudah-ada@example.test'],
        ] as $i => $case) {
            $conflictPayload = array_merge($payload, [
                'nik' => '320101010101009'.$i,
                'username' => 'unik-'.$i,
                'email' => 'unik-'.$i.'@example.test',
            ]);
            $conflictPayload[$case['field']] = $case['value'];

            $this->syncCall('POST', '/api/sync/users', $token, $conflictPayload, ['Idempotency-Key' => 'dup-'.$i])
                ->assertStatus(409)
                ->assertJsonPath('code', 'identity_exists')
                ->assertJsonPath('existing_sso_id', $existing->id)
                ->assertJsonPath('field', $case['field']);
        }

        // Password tidak boleh disinkronkan
        $this->syncCall('POST', '/api/sync/users', $token, array_merge($payload, ['password' => 'rahasia']), ['Idempotency-Key' => 'pw-1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);

        // Field tidak dikenal
        $this->syncCall('POST', '/api/sync/users', $token, array_merge($payload, ['field_asing' => 'x']), ['Idempotency-Key' => 'unk-1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['field_asing']]);

        // Role / unit tidak dikenal (identitas unik agar tidak kena identity_exists lebih dulu)
        $rolePayload = array_merge($payload, [
            'role' => 'tidak-ada',
            'nik' => '3201010101011001',
            'username' => 'role-uji',
            'email' => 'role-uji@example.test',
        ]);
        $this->syncCall('POST', '/api/sync/users', $token, $rolePayload, ['Idempotency-Key' => 'role-1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['role']]);

        $unitPayload = array_merge($payload, [
            'organization_unit' => 'TIDAKADA',
            'nik' => '3201010101011002',
            'username' => 'unit-uji',
            'email' => 'unit-uji@example.test',
        ]);
        $this->syncCall('POST', '/api/sync/users', $token, $unitPayload, ['Idempotency-Key' => 'unit-1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['organization_unit']]);

        // Client tanpa izin create -> 403 sync_forbidden
        [$noCreate, $noCreateSecret] = $this->createSyncClient('Client No Create', true, ['can_create_users' => false]);
        $ncToken = $this->issueTokenString($noCreate, $noCreateSecret);
        $this->syncCall('POST', '/api/sync/users', $ncToken, $payload, ['Idempotency-Key' => 'nc-1'])
            ->assertStatus(403)->assertJsonPath('code', 'sync_forbidden');
    }

    // (e) Update: fast-path, merge, konflik, validasi
    public function test_update_fast_path_merge_conflict_and_validation(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Update');
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Nama Awal', $this->userRole, ['email' => 'awal@example.test']);
        $user->refresh();
        $this->assertSame(1, $user->sync_version);

        // Fast-path: base_version == server
        $fast = $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 1,
            'changes' => ['name' => 'Nama Client'],
        ], ['Idempotency-Key' => 'upd-1']);
        $fast->assertOk()->assertJsonPath('data.name', 'Nama Client')->assertJsonPath('data.sync_version', 2);

        // Server mengubah email (v3); client merge perubahan nama saja -> berhasil otomatis (v4)
        $user->refresh();
        $user->update(['email' => 'server@example.test']);
        $user->refresh();
        $this->assertSame(3, $user->sync_version);

        $merge = $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 2,
            'base' => ['name' => 'Nama Client', 'email' => 'awal@example.test'],
            'changes' => ['name' => 'Nama Merge'],
        ], ['Idempotency-Key' => 'upd-2']);
        $merge->assertOk()
            ->assertJsonPath('data.name', 'Nama Merge')
            ->assertJsonPath('data.email', 'server@example.test')
            ->assertJsonPath('data.sync_version', 4);

        $updLog = AuditLog::where('event', 'user.updated')->where('subject_id', (string) $user->id)
            ->where('actor_type', 'client')->latest('id')->firstOrFail();
        $this->assertSame('sync', $updLog->source);
        $this->assertSame((string) $client->id, $updLog->actor_id);

        // Server mengubah nama juga (v5); client mengubah field sama dari base lama -> 409 tanpa perubahan parsial
        $user->refresh();
        $user->update(['name' => 'Nama Server']);
        $user->refresh();
        $this->assertSame(5, $user->sync_version);

        $conflictPayload = [
            'base_version' => 4,
            'base' => ['name' => 'Nama Merge', 'email' => 'server@example.test'],
            'changes' => ['name' => 'Nama Bentrok', 'email' => 'client@example.test'],
        ];

        $conflictResp = $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, $conflictPayload, ['Idempotency-Key' => 'conf-1']);
        $conflictResp->assertStatus(409)
            ->assertJsonPath('code', 'conflict')
            ->assertJsonPath('server_version', 5)
            ->assertJsonPath('conflicting_fields.0', 'name')
            ->assertJsonPath('server_values.name', 'Nama Server')
            ->assertJsonPath('details.server_version', 5);
        $conflictId = $conflictResp->json('conflict_id');
        $this->assertNotEmpty($conflictId);
        $this->assertSame($conflictId, $conflictResp->json('details.conflict_id'));

        $user->refresh();
        $this->assertSame('Nama Server', $user->name);
        $this->assertSame('server@example.test', $user->email);
        $this->assertSame(5, $user->sync_version);

        $conflict = SyncConflict::findOrFail($conflictId);
        $this->assertSame('open', $conflict->status);
        $this->assertSame('update', $conflict->operation);
        $this->assertSame(['name'], $conflict->conflicting_fields);

        $conflictLog = AuditLog::where('event', 'sync.conflict.created')
            ->where('subject_type', 'sync_conflict')->where('subject_id', (string) $conflictId)->firstOrFail();
        $this->assertSame('client', $conflictLog->actor_type);
        $this->assertSame('sync', $conflictLog->source);

        // Replay konflik dengan key sama -> 409 tersimpan + header replay, tidak membuat konflik baru
        $replay = $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, $conflictPayload, ['Idempotency-Key' => 'conf-1']);
        $replay->assertStatus(409)->assertHeader('X-Idempotent-Replay', 'true')->assertJsonPath('conflict_id', $conflictId);
        $this->assertSame(1, SyncConflict::where('user_id', $user->id)->count());

        // base_version melebihi server -> 422 invalid_base_version
        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 999,
            'changes' => ['name' => 'Apa Saja'],
        ], ['Idempotency-Key' => 'inv-1'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_base_version')->assertJsonPath('details.server_version', 5);

        // User tidak ditemukan / id non-numerik -> 404 not_found
        $this->syncCall('PATCH', '/api/sync/users/999999', $token, [
            'base_version' => 1,
            'changes' => ['name' => 'Apa Saja'],
        ], ['Idempotency-Key' => 'nf-1'])
            ->assertStatus(404)->assertJsonPath('code', 'not_found');

        $this->syncCall('PATCH', '/api/sync/users/abc', $token, [
            'base_version' => 1,
            'changes' => ['name' => 'Apa Saja'],
        ], ['Idempotency-Key' => 'nf-2'])
            ->assertStatus(404)->assertJsonPath('code', 'not_found');

        // Update user yang sudah terhapus di server -> 409 conflict
        $trashed = $this->makeUser('Sudah Terhapus', $this->userRole);
        $trashed->delete();
        $this->syncCall('PATCH', '/api/sync/users/'.$trashed->id, $token, [
            'base_version' => 1,
            'changes' => ['name' => 'Hidup Lagi'],
        ], ['Idempotency-Key' => 'tr-1'])
            ->assertStatus(409)->assertJsonPath('code', 'conflict');

        // Validasi payload update
        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 5,
            'changes' => ['name' => 'X'],
        ])->assertStatus(422)->assertJsonStructure(['errors' => ['idempotency_key']]);

        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 5,
            'changes' => [],
        ], ['Idempotency-Key' => 'val-1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['changes']]);

        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 0,
            'changes' => ['name' => 'X'],
        ], ['Idempotency-Key' => 'val-2'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['base_version']]);

        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 5,
            'changes' => ['password' => 'rahasia'],
        ], ['Idempotency-Key' => 'val-3'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);

        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 5,
            'base' => ['password' => 'rahasia'],
            'changes' => ['name' => 'X'],
        ], ['Idempotency-Key' => 'val-4'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);

        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 5,
            'changes' => ['field_asing' => 'x'],
        ], ['Idempotency-Key' => 'val-5'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['field_asing']]);

        // Duplikat identitas saat apply -> 409 identity_exists (level SyncException)
        $other = $this->makeUser('Pemilik Email', $this->userRole, ['email' => 'dipakai@example.test']);
        $this->syncCall('PATCH', '/api/sync/users/'.$user->id, $token, [
            'base_version' => 5,
            'changes' => ['email' => 'dipakai@example.test'],
        ], ['Idempotency-Key' => 'val-6'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'identity_exists')
            ->assertJsonPath('existing_sso_id', $other->id)
            ->assertJsonPath('field', 'email');
    }

    // (f) Dashboard konflik: halaman, resolusi use_server / use_client
    public function test_conflicts_page_has_single_mass_action_bar(): void
    {
        [$client] = $this->createSyncClient('Client UI Massal');
        $user = $this->makeUser('Bentrok UI', $this->userRole);

        SyncConflict::create([
            'client_id' => $client->id,
            'user_id' => $user->id,
            'operation' => 'update',
            'base_version' => 1,
            'server_version' => 2,
            'conflicting_fields' => ['name'],
            'base_values' => ['name' => 'Asal'],
            'client_values' => ['name' => 'Client'],
            'server_values' => ['name' => 'Server'],
            'status' => SyncConflict::STATUS_OPEN,
        ]);

        $conflictsPage = $this->webAsAdmin()->get('/sso/sync/conflicts');
        $conflictsPage->assertOk()
            ->assertSee('Aksi Massal')
            ->assertSee('Selesaikan Terpilih')
            ->assertSee('Selesaikan Semua (1 konflik di semua client)')
            ->assertSee(route('sso.sync.conflicts.resolveAll'), false);

        $conflictsHtml = $conflictsPage->getContent();
        $this->assertSame(1, substr_count($conflictsHtml, 'id="batch-form"'));
        $this->assertSame(0, substr_count($conflictsHtml, 'id="all-form"'));
        $this->assertSame(1, substr_count($conflictsHtml, 'name="resolution"'));
        $this->assertSame(1, substr_count($conflictsHtml, 'name="note"'));

        // Saat difilter per client, hitungan konflik terbuka mengikuti client terpilih.
        [$otherClient] = $this->createSyncClient('Client UI Lain');
        SyncConflict::create([
            'client_id' => $otherClient->id,
            'user_id' => $user->id,
            'operation' => 'update',
            'base_version' => 1,
            'server_version' => 2,
            'conflicting_fields' => ['name'],
            'base_values' => ['name' => 'Asal'],
            'client_values' => ['name' => 'Client'],
            'server_values' => ['name' => 'Server'],
            'status' => SyncConflict::STATUS_OPEN,
        ]);

        $this->webAsAdmin()->get('/sso/sync/conflicts?client_id='.$client->id)
            ->assertOk()
            ->assertSee('Selesaikan Semua (1 konflik untuk client terpilih)');
    }

    public function test_conflict_resolution_via_dashboard(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Konflik');
        $token = $this->issueTokenString($client, $secret);

        // Konflik 1: resolusi use_server
        $u1 = $this->makeUser('Asal Satu', $this->userRole);
        $u1->update(['name' => 'Server Satu']); // v2
        $r1 = $this->syncCall('PATCH', '/api/sync/users/'.$u1->id, $token, [
            'base_version' => 1,
            'base' => ['name' => 'Asal Satu'],
            'changes' => ['name' => 'Client Satu'],
        ], ['Idempotency-Key' => 'res-1']);
        $r1->assertStatus(409);
        $conflict1 = SyncConflict::findOrFail($r1->json('conflict_id'));

        // Konflik 2: resolusi use_client
        $u2 = $this->makeUser('Asal Dua', $this->userRole);
        $u2->update(['name' => 'Server Dua']); // v2
        $r2 = $this->syncCall('PATCH', '/api/sync/users/'.$u2->id, $token, [
            'base_version' => 1,
            'base' => ['name' => 'Asal Dua'],
            'changes' => ['name' => 'Client Dua'],
        ], ['Idempotency-Key' => 'res-2']);
        $r2->assertStatus(409);
        $conflict2 = SyncConflict::findOrFail($r2->json('conflict_id'));

        // Halaman dashboard sync
        $this->flushHeaders();
        $this->get('/sso/sync/conflicts')->assertRedirect('/login');

        $plain = $this->makeUser('Tanpa Sync Lagi', $this->plainRole);
        $this->actingAs($plain)->get('/sso/sync/conflicts')->assertStatus(403);
        $this->actingAs($plain)->get('/sso/sync/operations')->assertStatus(403);

        $conflictsPage = $this->webAsAdmin()->get('/sso/sync/conflicts');
        $conflictsPage->assertOk()
            ->assertSee('Server Satu')
            ->assertSee('Aksi Massal')
            ->assertSee('Selesaikan Terpilih')
            ->assertSee('Selesaikan Semua (2 konflik di semua client)')
            ->assertSee(route('sso.sync.conflicts.resolveAll'), false);
        $conflictsHtml = $conflictsPage->getContent();
        $this->assertSame(1, substr_count($conflictsHtml, 'id="batch-form"'));
        $this->assertSame(0, substr_count($conflictsHtml, 'id="all-form"'));
        $this->assertSame(1, substr_count($conflictsHtml, 'name="resolution"'));
        $this->assertSame(1, substr_count($conflictsHtml, 'name="note"'));
        $this->webAsAdmin()->get(route('sso.sync.conflicts.show', $conflict1))->assertOk()->assertSee('Client Satu');
        $this->webAsAdmin()->get('/sso/sync/operations')->assertOk()->assertSee('Client Konflik');

        // Resolusi tidak valid
        $this->webAsAdmin()->from(route('sso.sync.conflicts.show', $conflict1))
            ->post(route('sso.sync.conflicts.resolve', $conflict1), ['resolution' => 'invalid'])
            ->assertSessionHasErrors('resolution');

        // use_server: data server dipertahankan, versi naik
        $this->webAsAdmin()->post(route('sso.sync.conflicts.resolve', $conflict1), [
            'resolution' => 'use_server',
            'note' => 'data server benar',
        ])->assertRedirect(route('sso.sync.conflicts.show', $conflict1))->assertSessionHas('success');

        $conflict1->refresh();
        $this->assertSame('resolved_server', $conflict1->status);
        $this->assertSame($this->admin->id, $conflict1->resolved_by);
        $this->assertNotNull($conflict1->resolved_at);

        $u1->refresh();
        $this->assertSame('Server Satu', $u1->name);
        $this->assertSame(3, $u1->sync_version);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'sync.conflict.resolved',
            'subject_type' => 'sync_conflict',
            'subject_id' => (string) $conflict1->id,
        ]);
        $resolvedLog = AuditLog::where('event', 'user.conflict_resolved')
            ->where('subject_id', (string) $u1->id)->latest('id')->firstOrFail();
        $this->assertSame('use_server', $resolvedLog->metadata['resolution'] ?? null);
        $this->assertSame('data server benar', $resolvedLog->metadata['note'] ?? null);

        // Tidak bisa diresolusi dua kali
        $this->webAsAdmin()->from(route('sso.sync.conflicts.show', $conflict1))
            ->post(route('sso.sync.conflicts.resolve', $conflict1), ['resolution' => 'use_client'])
            ->assertSessionHasErrors('resolution');

        // use_client: nilai client diterapkan
        $this->webAsAdmin()->post(route('sso.sync.conflicts.resolve', $conflict2), [
            'resolution' => 'use_client',
        ])->assertRedirect(route('sso.sync.conflicts.show', $conflict2))->assertSessionHas('success');

        $conflict2->refresh();
        $this->assertSame('resolved_client', $conflict2->status);
        $u2->refresh();
        $this->assertSame('Client Dua', $u2->name);
        $this->assertGreaterThan(2, $u2->sync_version);

        // Banner dashboard saat ada konflik terbuka
        $u3 = $this->makeUser('Asal Tiga', $this->userRole);
        $u3->update(['name' => 'Server Tiga']);
        $this->resetApiState();
        $this->syncCall('PATCH', '/api/sync/users/'.$u3->id, $token, [
            'base_version' => 1,
            'base' => ['name' => 'Asal Tiga'],
            'changes' => ['name' => 'Client Tiga'],
        ], ['Idempotency-Key' => 'res-3'])->assertStatus(409);

        $dashboard = $this->webAsAdmin()->get('/dashboard');
        $dashboard->assertOk();
        $this->assertGreaterThanOrEqual(1, $dashboard->viewData('openConflicts'));
        $dashboard->assertSee('konflik sinkronisasi terbuka');
    }

    // (g) Delete: tombstone, idempotency, konflik delete, restore via resolusi
    public function test_delete_tombstone_idempotency_and_conflicts(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Delete');
        $this->createPersonalAccessClient();
        $token = $this->issueTokenString($client, $secret);

        $victim = $this->makeUser('Korban Hapus', $this->userRole);
        $personal = $victim->createToken('milik-korban');
        $personalTokenId = $personal->token->id;

        $deleted = $this->syncCall('DELETE', '/api/sync/users/'.$victim->id, $token, [
            'base_version' => 1,
            'reason' => 'tidak aktif',
        ], ['Idempotency-Key' => 'del-1']);
        $deleted->assertOk()
            ->assertJsonPath('data.sso_id', $victim->id)
            ->assertJsonPath('data.sync_version', 2)
            ->assertJsonStructure(['data' => ['deleted_at']]);
        $this->assertNotNull($deleted->json('data.deleted_at'));

        $victim->refresh();
        $this->assertTrue($victim->trashed());
        $this->assertSame(2, $victim->sync_version);
        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $personalTokenId)->value('revoked'));

        $delLog = AuditLog::where('event', 'user.deleted')->where('subject_id', (string) $victim->id)->firstOrFail();
        $this->assertSame('client', $delLog->actor_type);
        $this->assertSame('sync', $delLog->source);

        // Replay key sama -> header replay
        $this->syncCall('DELETE', '/api/sync/users/'.$victim->id, $token, [
            'base_version' => 1,
            'reason' => 'tidak aktif',
        ], ['Idempotency-Key' => 'del-1'])
            ->assertOk()->assertHeader('X-Idempotent-Replay', 'true');

        // Delete kedua dengan key baru -> 200 idempotent, tanpa audit delete tambahan
        $this->syncCall('DELETE', '/api/sync/users/'.$victim->id, $token, [
            'base_version' => 2,
        ], ['Idempotency-Key' => 'del-2'])->assertOk();
        $this->assertSame(1, AuditLog::where('event', 'user.deleted')->where('subject_id', (string) $victim->id)->count());

        // 404 user tidak ada
        $this->syncCall('DELETE', '/api/sync/users/999999', $token, [
            'base_version' => 1,
        ], ['Idempotency-Key' => 'del-404'])->assertStatus(404)->assertJsonPath('code', 'not_found');

        // base_version melebihi server -> 422
        $active = $this->makeUser('Masih Aktif', $this->userRole);
        $this->syncCall('DELETE', '/api/sync/users/'.$active->id, $token, [
            'base_version' => 999,
        ], ['Idempotency-Key' => 'del-inv'])->assertStatus(422)->assertJsonPath('code', 'invalid_base_version');

        // Konflik delete-vs-update: server mengubah data setelah base client
        $e = $this->makeUser('User E', $this->userRole);
        $e->update(['name' => 'User E Server']); // v2
        $delConflict = $this->syncCall('DELETE', '/api/sync/users/'.$e->id, $token, [
            'base_version' => 1,
            'reason' => 'minta hapus',
        ], ['Idempotency-Key' => 'del-conf-1']);
        $delConflict->assertStatus(409)
            ->assertJsonPath('code', 'conflict')
            ->assertJsonPath('conflicting_fields', []);
        $this->assertSame('minta hapus', SyncConflict::findOrFail($delConflict->json('conflict_id'))->client_values['reason'] ?? null);
        $this->assertNotNull(SyncConflict::findOrFail($delConflict->json('conflict_id'))->client_values['deleted_at'] ?? null);
        $this->assertSame('User E Server', $delConflict->json('server_values.name'));
        $this->assertFalse($e->fresh()->trashed());

        $conflictE = SyncConflict::findOrFail($delConflict->json('conflict_id'));
        $this->webAsAdmin()->post(route('sso.sync.conflicts.resolve', $conflictE), [
            'resolution' => 'use_client',
        ])->assertSessionHas('success');
        $this->assertTrue($e->fresh()->trashed());
        $this->assertSame('resolved_client', $conflictE->fresh()->status);

        // Konflik delete diselesaikan use_server -> user tetap aktif, versi naik
        $f = $this->makeUser('User F', $this->userRole);
        $f->update(['name' => 'User F Server']); // v2
        $delConflictF = $this->syncCall('DELETE', '/api/sync/users/'.$f->id, $token, [
            'base_version' => 1,
        ], ['Idempotency-Key' => 'del-conf-2']);
        $delConflictF->assertStatus(409);
        $conflictF = SyncConflict::findOrFail($delConflictF->json('conflict_id'));
        $this->webAsAdmin()->post(route('sso.sync.conflicts.resolve', $conflictF), [
            'resolution' => 'use_server',
        ])->assertSessionHas('success');
        $f->refresh();
        $this->assertFalse($f->trashed());
        $this->assertSame(3, $f->sync_version);

        // Update pada user terhapus -> konflik; use_client memulihkan + menerapkan
        $g = $this->makeUser('User G', $this->userRole);
        $g->delete(); // v2 trashed
        $updConflict = $this->syncCall('PATCH', '/api/sync/users/'.$g->id, $token, [
            'base_version' => 1,
            'base' => ['name' => 'User G'],
            'changes' => ['name' => 'User G Pulih'],
        ], ['Idempotency-Key' => 'upd-trash-1']);
        $updConflict->assertStatus(409)->assertJsonPath('code', 'conflict');
        $conflictG = SyncConflict::findOrFail($updConflict->json('conflict_id'));
        $this->webAsAdmin()->post(route('sso.sync.conflicts.resolve', $conflictG), [
            'resolution' => 'use_client',
        ])->assertSessionHas('success');
        $g->refresh();
        $this->assertFalse($g->trashed());
        $this->assertSame('User G Pulih', $g->name);
    }

    // (h) Rate limit per client
    public function test_sync_rate_limit_returns_429(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Rate Limit');
        $token = $this->issueTokenString($client, $secret);

        config()->set('sso.sync.rate_limit_per_minute', 2);

        $this->syncCall('GET', '/api/sync/users', $token)->assertOk();
        $this->syncCall('GET', '/api/sync/users', $token)->assertOk();

        $limited = $this->syncCall('GET', '/api/sync/users', $token);
        $limited->assertStatus(429)
            ->assertJsonPath('code', 'rate_limited')
            ->assertHeader('Retry-After');
    }

    // (i) Kompatibilitas /api/login + /api/user
    public function test_api_login_success_and_user_profile_compatibility(): void
    {
        [$client] = $this->createSyncClient('Client Login Compat');
        $this->createPersonalAccessClient();
        $unit = $this->makeOrgUnit();

        $user = $this->makeUser('Pengguna Api', $this->userRole, [
            'nik' => '3201010101010099',
            'organization_unit_id' => $unit->id,
        ]);

        $this->resetApiState();
        $this->flushHeaders();
        $login = $this->json('POST', '/api/login', [
            'login' => $user->username,
            'password' => 'password123',
        ]);
        $login->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', 'Pengguna Api')
            ->assertJsonPath('data.user.username', $user->username)
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.token_type', 'Bearer');
        $accessToken = (string) $login->json('data.access_token');
        $this->assertNotEmpty($accessToken);

        $log = AuditLog::where('event', 'auth.api.login.succeeded')->where('subject_id', (string) $user->id)->firstOrFail();
        $this->assertSame('user', $log->actor_type);
        $this->assertSame((string) $user->id, $log->actor_id);
        $this->assertSame('api', $log->source);
        $this->assertNotEmpty($log->metadata['token_id'] ?? null);
        $this->assertStringNotContainsString($accessToken, json_encode($log->toArray()));

        // /api/user: field lama utuh + field aditif
        $profile = $this->syncCall('GET', '/api/user', $accessToken);
        $profile->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Pengguna Api')
            ->assertJsonPath('data.nik', '3201010101010099')
            ->assertJsonPath('data.username', $user->username)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.role.id', $this->userRole->id)
            ->assertJsonPath('data.role.name', 'user')
            ->assertJsonPath('data.role.display_name', $this->userRole->display_name)
            ->assertJsonPath('data.organization_unit.id', $unit->id)
            ->assertJsonPath('data.organization_unit.name', 'Keuangan')
            ->assertJsonPath('data.organization_unit.type', 'Departemen')
            ->assertJsonPath('data.sync_version', 1)
            ->assertJsonStructure(['data' => ['updated_at']]);

        // Tanpa token -> 401
        $this->resetApiState();
        $this->flushHeaders();
        $this->json('GET', '/api/user', [], ['Accept' => 'application/json'])->assertStatus(401);
    }

    // (i) Reconcile: setiap panggilan (termasuk scheduler) tercatat di audit log
    public function test_reconcile_audits_every_call_with_summary(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Reconcile');
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Nama Reconcile', $this->userRole, ['email' => 'reconcile@example.test']);
        $user->refresh();

        $emptyPullCursor = rtrim(strtr(base64_encode(json_encode([
            'u' => now()->addHour()->utc()->format('Y-m-d H:i:s'),
            'id' => 999999,
            'more' => 0,
        ])), '+/', '-_'), '=');

        $pushPayload = [
            'cursor' => $emptyPullCursor,
            'push' => [[
                'sso_id' => $user->id,
                'base_version' => 1,
                'data' => [
                    'name' => 'Nama Dari Client',
                    'nik' => $user->nik,
                    'username' => $user->username,
                    'email' => $user->email,
                    'organization_unit' => null,
                ],
            ]],
        ];

        $first = $this->syncCall('POST', '/api/sync/reconcile', $token, $pushPayload);
        $first->assertOk()
            ->assertJsonPath('results.0.status', 'succeeded')
            ->assertJsonPath('results.0.code', 'updated')
            ->assertJsonPath('data', []);
        $this->assertSame('Nama Dari Client', $user->fresh()->name);

        $logs = AuditLog::where('event', 'sync.reconciled')->get();
        $this->assertCount(1, $logs);
        $log = $logs->first();
        $this->assertSame('sync', $log->category);
        $this->assertSame('sync', $log->source);
        $this->assertSame('client', $log->actor_type);
        $this->assertSame((string) $client->id, $log->actor_id);
        $this->assertSame((string) $client->id, $log->client_id);
        $this->assertSame(1, $log->metadata['push_count'] ?? null);
        $this->assertSame(0, $log->metadata['pull_count'] ?? null);
        $this->assertSame(['updated' => 1], $log->metadata['results'] ?? null);
        $this->assertStringContainsString('Client Reconcile', $log->description);

        // Push sama persis (unchanged) + pull kosong tetap tercatat sebagai heartbeat.
        $user->refresh();
        $pushPayload['push'][0]['base_version'] = (int) $user->sync_version;
        $second = $this->syncCall('POST', '/api/sync/reconcile', $token, $pushPayload);
        $second->assertOk()
            ->assertJsonPath('results.0.status', 'succeeded')
            ->assertJsonPath('results.0.code', 'unchanged');
        $this->assertSame(2, AuditLog::where('event', 'sync.reconciled')->count());
        $heartbeat = AuditLog::where('event', 'sync.reconciled')->latest('id')->firstOrFail();
        $this->assertSame(['unchanged' => 1], $heartbeat->metadata['results'] ?? null);
        $this->assertSame(0, $heartbeat->metadata['pull_count'] ?? null);

        // Pull mengembalikan data -> ringkasan mencatat jumlah user yang ditarik.
        $this->syncCall('POST', '/api/sync/reconcile', $token, ['push' => []])
            ->assertOk();
        $this->assertSame(3, AuditLog::where('event', 'sync.reconciled')->count());
        $pullLog = AuditLog::where('event', 'sync.reconciled')->latest('id')->firstOrFail();
        $this->assertGreaterThan(0, $pullLog->metadata['pull_count'] ?? 0);
        $this->assertSame(0, $pullLog->metadata['push_count'] ?? null);
    }
}
