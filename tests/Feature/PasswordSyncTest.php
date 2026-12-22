<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SsoClientSetting;
use App\Models\User;
use App\Services\SigningKeys\KeyStore;
use App\Services\SigningKeys\SigningKeyService;
use App\Services\Sync\SsoClientSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Once;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/**
 * Endpoint ubah password terpusat (Cara 1): POST /api/sync/password.
 */
class PasswordSyncTest extends TestCase
{
    use RefreshDatabase;

    private static ?array $keyPair = null;

    private User $admin;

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
     * @return array{0: Client, 1: string}
     */
    private function createSyncClient(string $name = 'Sync Client', array $flags = []): array
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            $name,
            ['https://client.example/callback']
        );
        $secret = $client->plainSecret;

        app(SsoClientSettingService::class)->update($client, array_merge([
            'sync_enabled' => true,
            'can_create_users' => true,
            'can_update_users' => true,
            'can_delete_users' => true,
        ], $flags), $this->admin);

        return [$client->fresh(), (string) $secret];
    }

    private function issueTokenString(Client $client, string $secret): string
    {
        $this->resetApiState();
        $this->flushHeaders();

        $response = $this->call('POST', '/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $client->id,
            'client_secret' => $secret,
            'scope' => '',
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertOk();
        $token = (string) $response->json('access_token');
        $this->assertNotEmpty($token);

        return $token;
    }

    private function syncCall(string $method, string $uri, string $token, array $data = [])
    {
        $this->resetApiState();
        $this->flushHeaders();

        return $this->json($method, $uri, $data, [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$token,
        ]);
    }

    // ---------------------------------------------------------------------
    // Test
    // ---------------------------------------------------------------------

    public function test_password_change_succeeds_bumps_sync_version_and_returns_new_hash(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Password');
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Budi Santoso', null, [
            'password' => Hash::make('password-lama'),
        ]);
        $user->refresh();
        $oldVersion = (int) $user->sync_version;

        $response = $this->syncCall('POST', '/api/sync/password', $token, [
            'sso_id' => $user->id,
            'current_password' => 'password-lama',
            'password' => 'password-baru-sekali',
            'password_confirmation' => 'password-baru-sekali',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.sso_id', $user->id)
            ->assertJsonPath('data.sync_version', $oldVersion + 1);

        $returnedHash = (string) $response->json('data.password');
        $this->assertNotSame('', $returnedHash);
        $this->assertNotSame('password-baru-sekali', $returnedHash);
        $this->assertTrue(Hash::check('password-baru-sekali', $returnedHash));

        $user->refresh();
        $this->assertTrue(Hash::check('password-baru-sekali', (string) $user->password));
        $this->assertSame($returnedHash, (string) $user->password);
        $this->assertSame($oldVersion + 1, (int) $user->sync_version);

        // Audit: sukses perubahan password + tidak pernah membocorkan password.
        $log = AuditLog::where('event', 'user.password_changed')
            ->where('subject_id', (string) $user->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('sync', $log->source);
        $this->assertSame((string) $client->id, $log->actor_id);
        $payload = json_encode($log->toArray());
        $this->assertStringNotContainsString('password-baru-sekali', $payload);
        $this->assertStringNotContainsString('password-lama', $payload);
        $this->assertStringNotContainsString($returnedHash, $payload);
    }

    public function test_password_change_rejects_wrong_current_password(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Password Salah');
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Ani', null, ['password' => Hash::make('password-asli')]);
        $user->refresh();
        $originalHash = (string) $user->password;
        $oldVersion = (int) $user->sync_version;

        $this->syncCall('POST', '/api/sync/password', $token, [
            'sso_id' => $user->id,
            'current_password' => 'password-salah',
            'password' => 'password-baru-sekali',
            'password_confirmation' => 'password-baru-sekali',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'invalid_current_password')
            ->assertJsonStructure(['errors' => ['current_password']]);

        $user->refresh();
        $this->assertSame($originalHash, (string) $user->password);
        $this->assertSame($oldVersion, (int) $user->sync_version);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user.password_change_failed',
            'subject_id' => (string) $user->id,
        ]);
    }

    public function test_password_change_requires_can_update_users_flag(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Tanpa Izin', [
            'can_update_users' => false,
        ]);
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Citra', null, ['password' => Hash::make('password-asli')]);
        $originalHash = (string) $user->password;

        $this->syncCall('POST', '/api/sync/password', $token, [
            'sso_id' => $user->id,
            'current_password' => 'password-asli',
            'password' => 'password-baru-sekali',
            'password_confirmation' => 'password-baru-sekali',
        ])->assertStatus(403)->assertJsonPath('code', 'sync_forbidden');

        $user->refresh();
        $this->assertSame($originalHash, (string) $user->password);
    }

    public function test_password_change_returns_404_for_unknown_user(): void
    {
        [$client, $secret] = $this->createSyncClient('Client User Hilang');
        $token = $this->issueTokenString($client, $secret);

        $this->syncCall('POST', '/api/sync/password', $token, [
            'sso_id' => 999999,
            'current_password' => 'apa-saja',
            'password' => 'password-baru-sekali',
            'password_confirmation' => 'password-baru-sekali',
        ])->assertStatus(404)->assertJsonPath('code', 'user_not_found');
    }

    public function test_password_change_validates_payload(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Validasi');
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Dedi', null, ['password' => Hash::make('password-asli')]);

        // Password baru < 8 karakter + konfirmasi tidak sama.
        $this->syncCall('POST', '/api/sync/password', $token, [
            'sso_id' => $user->id,
            'current_password' => 'password-asli',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['password']]);
    }

    public function test_password_change_requires_sync_token(): void
    {
        $user = $this->makeUser('Eka', null, ['password' => Hash::make('password-asli')]);

        $this->resetApiState();
        $this->flushHeaders();

        $this->json('POST', '/api/sync/password', [
            'sso_id' => $user->id,
            'current_password' => 'password-asli',
            'password' => 'password-baru-sekali',
            'password_confirmation' => 'password-baru-sekali',
        ], ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_password_change_returns_403_when_sync_disabled(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Nonaktif');
        $token = $this->issueTokenString($client, $secret);

        // Matikan sinkronisasi setelah token diterbitkan.
        SsoClientSetting::where('client_id', $client->id)->update(['sync_enabled' => false]);

        $user = $this->makeUser('Fajar', null, ['password' => Hash::make('password-asli')]);

        $this->syncCall('POST', '/api/sync/password', $token, [
            'sso_id' => $user->id,
            'current_password' => 'password-asli',
            'password' => 'password-baru-sekali',
            'password_confirmation' => 'password-baru-sekali',
        ])->assertStatus(403)->assertJsonPath('code', 'sync_disabled');
    }

    // ---------------------------------------------------------------------
    // Reset password oleh admin client (tanpa password lama)
    // ---------------------------------------------------------------------

    public function test_password_reset_succeeds_with_flag_and_bumps_sync_version(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Reset Password', [
            'can_reset_passwords' => true,
        ]);
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Gita', null, ['password' => Hash::make('password-asli')]);
        $user->refresh();
        $oldVersion = (int) $user->sync_version;

        $response = $this->syncCall('POST', '/api/sync/password/reset', $token, [
            'sso_id' => $user->id,
            'password' => 'password-baru-admin',
            'password_confirmation' => 'password-baru-admin',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.sso_id', $user->id)
            ->assertJsonPath('data.sync_version', $oldVersion + 1);

        $returnedHash = (string) $response->json('data.password');
        $this->assertTrue(Hash::check('password-baru-admin', $returnedHash));

        $user->refresh();
        $this->assertTrue(Hash::check('password-baru-admin', (string) $user->password));
        $this->assertSame($returnedHash, (string) $user->password);
        $this->assertSame($oldVersion + 1, (int) $user->sync_version);

        $log = AuditLog::where('event', 'user.password_reset')
            ->where('subject_id', (string) $user->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('sync', $log->source);
        $this->assertSame((string) $client->id, $log->actor_id);
        $payload = json_encode($log->toArray());
        $this->assertStringNotContainsString('password-baru-admin', $payload);
        $this->assertStringNotContainsString($returnedHash, $payload);
    }

    public function test_password_reset_requires_can_reset_passwords_flag(): void
    {
        // can_update_users aktif, tapi can_reset_passwords tidak.
        [$client, $secret] = $this->createSyncClient('Client Tanpa Flag Reset', [
            'can_update_users' => true,
            'can_reset_passwords' => false,
        ]);
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Hadi', null, ['password' => Hash::make('password-asli')]);
        $user->refresh();
        $originalHash = (string) $user->password;
        $oldVersion = (int) $user->sync_version;

        $this->syncCall('POST', '/api/sync/password/reset', $token, [
            'sso_id' => $user->id,
            'password' => 'password-baru-admin',
            'password_confirmation' => 'password-baru-admin',
        ])->assertStatus(403)->assertJsonPath('code', 'sync_forbidden');

        $user->refresh();
        $this->assertSame($originalHash, (string) $user->password);
        $this->assertSame($oldVersion, (int) $user->sync_version);
    }

    public function test_password_reset_validates_payload_and_unknown_user(): void
    {
        [$client, $secret] = $this->createSyncClient('Client Reset Validasi', [
            'can_reset_passwords' => true,
        ]);
        $token = $this->issueTokenString($client, $secret);

        $user = $this->makeUser('Indra', null, ['password' => Hash::make('password-asli')]);

        $this->syncCall('POST', '/api/sync/password/reset', $token, [
            'sso_id' => $user->id,
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['password']]);

        $this->syncCall('POST', '/api/sync/password/reset', $token, [
            'sso_id' => 999999,
            'password' => 'password-baru-admin',
            'password_confirmation' => 'password-baru-admin',
        ])->assertStatus(404)->assertJsonPath('code', 'user_not_found');
    }

    public function test_password_reset_requires_sync_token(): void
    {
        $user = $this->makeUser('Joko', null, ['password' => Hash::make('password-asli')]);

        $this->resetApiState();
        $this->flushHeaders();

        $this->json('POST', '/api/sync/password/reset', [
            'sso_id' => $user->id,
            'password' => 'password-baru-admin',
            'password_confirmation' => 'password-baru-admin',
        ], ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'unauthenticated');
    }
}
