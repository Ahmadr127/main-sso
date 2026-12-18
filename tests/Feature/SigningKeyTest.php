<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SigningKey;
use App\Models\User;
use App\Services\SigningKeys\KeyStore;
use App\Services\SigningKeys\SigningKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SigningKeyTest extends TestCase
{
    use RefreshDatabase;

    private function generateViaService(?User $actor = null): SigningKey
    {
        return app(SigningKeyService::class)->generate(2048, $actor);
    }

    private function writeExternalKeyPairToDisk(): void
    {
        $store = app(KeyStore::class);
        [$private, $public] = $store->generateKeyPair(2048);

        file_put_contents($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key', $private);
        file_put_contents($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key', $public);
    }

    /**
     * Seed token OAuth2 (access token user + client_credentials, refresh token, auth code).
     */
    private function seedOauthTokens(): int
    {
        $userId = $this->makeUser('Pemilik Token', null)->id;
        $clientId = (string) Str::uuid();
        $now = now();

        DB::table('oauth_access_tokens')->insert([
            [
                'id' => 'tok-user-1',
                'user_id' => $userId,
                'client_id' => $clientId,
                'name' => 'Token User',
                'scopes' => '[]',
                'revoked' => false,
                'created_at' => $now,
                'updated_at' => $now,
                'expires_at' => $now->copy()->addDay(),
            ],
            [
                'id' => 'tok-client-1',
                'user_id' => null,
                'client_id' => $clientId,
                'name' => 'Token Client',
                'scopes' => '[]',
                'revoked' => false,
                'created_at' => $now,
                'updated_at' => $now,
                'expires_at' => $now->copy()->addDay(),
            ],
        ]);

        DB::table('oauth_refresh_tokens')->insert([
            'id' => 'ref-1',
            'access_token_id' => 'tok-user-1',
            'revoked' => false,
            'expires_at' => $now->copy()->addMonth(),
        ]);

        DB::table('oauth_auth_codes')->insert([
            'id' => 'code-1',
            'user_id' => $userId,
            'client_id' => $clientId,
            'scopes' => '[]',
            'revoked' => false,
            'expires_at' => $now->copy()->addMinutes(10),
        ]);

        return $userId;
    }

    private function tokenRevoked(string $table, string $id): bool
    {
        return (bool) DB::table($table)->where('id', $id)->value('revoked');
    }

    public function test_signing_key_pages_and_actions_require_manage_keys_permission(): void
    {
        $admin = $this->adminWithAllPermissions();
        $key = $this->generateViaService($admin);

        $plainRole = $this->createRoleWithPermissions('plain', ['view_dashboard']);
        $user = $this->makeUser('Tanpa Izin Key', $plainRole);

        $this->get('/sso/keys')->assertRedirect('/login');

        $this->actingAs($user)->get('/sso/keys')->assertStatus(403);
        $this->actingAs($user)->post('/sso/keys/generate', ['current_password' => 'password123'])->assertStatus(403);
        $this->actingAs($user)->post('/sso/keys/rotate', ['current_password' => 'password123', 'confirm' => 1])->assertStatus(403);
        $this->actingAs($user)->post('/sso/keys/'.$key->id.'/revoke', ['current_password' => 'password123', 'reason' => 'x'])->assertStatus(403);
        $this->actingAs($user)->get('/sso/keys/'.$key->id.'/public')->assertStatus(403);

        $this->actingAs($admin)->get('/sso/keys')->assertOk();
    }

    public function test_generate_from_dashboard_without_password_creates_key_files_metadata_and_audit(): void
    {
        $admin = $this->adminWithAllPermissions();

        // Sebelum generate: dashboard menampilkan banner peringatan.
        $dashboardBefore = $this->actingAs($admin)->get('/dashboard');
        $dashboardBefore->assertOk();
        $this->assertFalse($dashboardBefore->viewData('hasSigningKey'));
        $dashboardBefore->assertSee('Signing key OAuth2 belum tersedia');

        $privatePath = $this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key';
        $publicPath = $this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key';

        // Generate langsung dari dashboard tanpa password saat ini / tanpa CLI.
        $ok = $this->actingAs($admin)->post('/sso/keys/generate', []);
        $ok->assertRedirect(route('sso.keys.index'));
        $ok->assertSessionHas('success');

        $this->assertFileExists($privatePath);
        $this->assertFileExists($publicPath);
        $this->assertGreaterThan(0, filesize($privatePath));

        $key = SigningKey::sole();
        $this->assertSame(SigningKey::STATUS_ACTIVE, $key->status);
        $this->assertSame('oauth_rsa', $key->type);
        $this->assertSame('RS256', $key->algorithm);
        $this->assertSame(2048, $key->key_length);
        $this->assertSame('dashboard', $key->source);
        $this->assertSame($admin->id, $key->created_by);
        $this->assertNotNull($key->activated_at);
        $this->assertNotEmpty($key->kid);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $key->public_key);
        $this->assertStringNotContainsString('PRIVATE KEY', $key->public_key);
        $this->assertSame(file_get_contents($publicPath), $key->public_key);

        $store = app(KeyStore::class);
        $this->assertTrue($store->verifyPair(file_get_contents($privatePath), file_get_contents($publicPath)));
        $this->assertSame($store->fingerprint($key->public_key), $key->public_key_fingerprint);

        // Private key tidak tersimpan di database.
        $this->assertArrayNotHasKey('private_key', $key->getAttributes());
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode(AuditLog::all()->toArray()));

        // Audit log aksi generate.
        $log = AuditLog::where('event', 'signing_key.generated')->sole();
        $this->assertSame('signing_key', $log->category);
        $this->assertSame('signing_key', $log->subject_type);
        $this->assertSame((string) $key->id, $log->subject_id);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame((string) $admin->id, $log->actor_id);
        $this->assertSame('web', $log->source);
        $this->assertSame($key->kid, $log->new_values['kid'] ?? null);
        $this->assertSame($key->public_key_fingerprint, $log->metadata['fingerprint'] ?? $log->new_values['fingerprint'] ?? null);

        // Setelah generate: dashboard tidak lagi menampilkan banner.
        $dashboardAfter = $this->actingAs($admin)->get('/dashboard');
        $dashboardAfter->assertOk();
        $this->assertTrue($dashboardAfter->viewData('hasSigningKey'));
        $dashboardAfter->assertDontSee('Signing key OAuth2 belum tersedia');
        $dashboardAfter->assertSee($key->kid);

        // Generate ulang saat key aktif ada ditolak.
        $again = $this->actingAs($admin)->from('/sso/keys')->post('/sso/keys/generate', []);
        $again->assertRedirect('/sso/keys');
        $again->assertSessionHasErrors('key');
        $this->assertSame(1, SigningKey::count());
    }

    public function test_index_and_cli_command_adopt_existing_key_files(): void
    {
        $admin = $this->adminWithAllPermissions();
        $this->writeExternalKeyPairToDisk();

        // Adopsi saat membuka halaman signing keys.
        $index = $this->actingAs($admin)->get('/sso/keys');
        $index->assertOk();
        $index->assertSee('Signing Key Aktif');

        $adopted = SigningKey::sole();
        $this->assertSame(SigningKey::STATUS_ACTIVE, $adopted->status);
        $this->assertSame('cli', $adopted->source);
        $this->assertSame($admin->id, $adopted->created_by);
        $this->assertSame(2048, $adopted->key_length);
        $this->assertSame(
            app(KeyStore::class)->fingerprint(file_get_contents($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key')),
            $adopted->public_key_fingerprint
        );

        $log = AuditLog::where('event', 'signing_key.adoption')->sole();
        $this->assertSame('signing_key', $log->category);
        $this->assertSame((string) $adopted->id, $log->subject_id);
        $this->assertSame('cli', $log->source);

        // Membuka ulang halaman tidak membuat metadata ganda.
        $this->actingAs($admin)->get('/sso/keys')->assertOk();
        $this->assertSame(1, SigningKey::count());
        $this->assertSame(1, AuditLog::where('event', 'signing_key.adoption')->count());

        // CLI: adopsi key tanpa metadata (mis. hasil passport:keys).
        SigningKey::query()->delete();
        $this->writeExternalKeyPairToDisk();

        $this->artisan('sso:keys:sync')->assertExitCode(0);

        $cliKey = SigningKey::sole();
        $this->assertSame('cli', $cliKey->source);
        $this->assertNull($cliKey->created_by);
        $this->assertSame(SigningKey::STATUS_ACTIVE, $cliKey->status);

        $cliLog = AuditLog::where('event', 'signing_key.adoption')->latest('id')->firstOrFail();
        $this->assertSame('system', $cliLog->actor_type);
        $this->assertSame('passport:keys', $cliLog->actor_label);
        $this->assertSame('cli', $cliLog->source);

        // CLI tanpa file key: selesai dengan peringatan, tidak membuat metadata.
        unlink($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key');
        unlink($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key');
        SigningKey::query()->delete();

        $this->artisan('sso:keys:sync')->assertExitCode(0);
        $this->assertSame(0, SigningKey::count());
    }

    public function test_rotate_validates_confirmation_then_retires_old_key_and_revokes_access_tokens_only(): void
    {
        $admin = $this->adminWithAllPermissions();
        $old = $this->generateViaService($admin);
        $this->seedOauthTokens();

        $publicPath = $this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key';
        $oldPublicPem = file_get_contents($publicPath);

        // Tanpa centang konfirmasi.
        $noConfirm = $this->actingAs($admin)->from('/sso/keys')->post('/sso/keys/rotate', []);
        $noConfirm->assertRedirect('/sso/keys');
        $noConfirm->assertSessionHasErrors('confirm');
        $this->assertSame($old->id, SigningKey::where('status', 'active')->sole()->id);
        $this->assertSame($oldPublicPem, file_get_contents($publicPath));
        $this->assertFalse($this->tokenRevoked('oauth_access_tokens', 'tok-user-1'));

        // Rotasi sukses tanpa password saat ini.
        $ok = $this->actingAs($admin)->post('/sso/keys/rotate', [
            'confirm' => '1',
            'reason' => 'rotasi berkala',
        ]);
        $ok->assertRedirect(route('sso.keys.index'));
        $ok->assertSessionHas('success');

        $old->refresh();
        $this->assertSame(SigningKey::STATUS_RETIRED, $old->status);
        $this->assertNotNull($old->retired_at);

        $new = SigningKey::where('status', 'active')->sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertNotSame($old->kid, $new->kid);
        $this->assertNotSame($old->public_key_fingerprint, $new->public_key_fingerprint);
        $this->assertSame('dashboard', $new->source);
        $this->assertSame($admin->id, $new->created_by);

        // File di disk sudah berisi key baru yang valid.
        $newPublicPem = file_get_contents($publicPath);
        $newPrivatePem = file_get_contents($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key');
        $this->assertNotSame($oldPublicPem, $newPublicPem);
        $this->assertSame($newPublicPem, $new->public_key);
        $this->assertTrue(app(KeyStore::class)->verifyPair($newPrivatePem, $newPublicPem));

        // Access token (user & client_credentials) dan auth code dicabut; refresh token dipertahankan.
        $this->assertTrue($this->tokenRevoked('oauth_access_tokens', 'tok-user-1'));
        $this->assertTrue($this->tokenRevoked('oauth_access_tokens', 'tok-client-1'));
        $this->assertTrue($this->tokenRevoked('oauth_auth_codes', 'code-1'));
        $this->assertFalse($this->tokenRevoked('oauth_refresh_tokens', 'ref-1'));

        $log = AuditLog::where('event', 'signing_key.rotated')->sole();
        $this->assertSame('signing_key', $log->category);
        $this->assertSame((string) $new->id, $log->subject_id);
        $this->assertSame($old->kid, $log->old_values['kid'] ?? null);
        $this->assertSame($new->kid, $log->new_values['kid'] ?? null);
        $this->assertSame($old->kid, $log->metadata['old_kid'] ?? null);
        $this->assertSame($new->kid, $log->metadata['new_kid'] ?? null);
        $this->assertSame(2, $log->metadata['access_tokens_revoked'] ?? null);
        $this->assertSame(1, $log->metadata['auth_codes_revoked'] ?? null);
        $this->assertSame('rotasi berkala', $log->metadata['reason'] ?? null);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame((string) $admin->id, $log->actor_id);
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($log->toArray()));
    }

    public function test_revoke_retired_key_marks_revoked_without_touching_active_key_files(): void
    {
        $admin = $this->adminWithAllPermissions();
        $service = app(SigningKeyService::class);

        $retired = $service->generate(2048, $admin);
        $active = $service->rotate($admin, 'rotasi');

        // Alasan wajib diisi.
        $noReason = $this->actingAs($admin)->from('/sso/keys')->post('/sso/keys/'.$retired->id.'/revoke', []);
        $noReason->assertRedirect('/sso/keys');
        $noReason->assertSessionHasErrors('reason');
        $this->assertSame(SigningKey::STATUS_RETIRED, $retired->fresh()->status);

        // Cabut key retired (tanpa confirm_text, tanpa password).
        $ok = $this->actingAs($admin)->post('/sso/keys/'.$retired->id.'/revoke', [
            'reason' => 'tidak dipakai lagi',
        ]);
        $ok->assertRedirect(route('sso.keys.index'));
        $ok->assertSessionHas('success');

        $retired->refresh();
        $this->assertSame(SigningKey::STATUS_REVOKED, $retired->status);
        $this->assertNotNull($retired->revoked_at);
        $this->assertSame($admin->id, $retired->revoked_by);
        $this->assertSame('tidak dipakai lagi', $retired->revoke_reason);

        // Key aktif & file key tidak terpengaruh.
        $this->assertSame(SigningKey::STATUS_ACTIVE, $active->fresh()->status);
        $this->assertFileExists($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key');
        $this->assertFileExists($this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key');

        $log = AuditLog::where('event', 'signing_key.revoked')->sole();
        $this->assertSame((string) $retired->id, $log->subject_id);
        $this->assertSame(SigningKey::STATUS_RETIRED, $log->old_values['status'] ?? null);
        $this->assertSame(SigningKey::STATUS_REVOKED, $log->new_values['status'] ?? null);
        $this->assertFalse($log->metadata['emergency'] ?? null);
        $this->assertSame('tidak dipakai lagi', $log->metadata['reason'] ?? null);

        // Mencabut ulang key yang sudah revoked ditolak.
        $again = $this->actingAs($admin)->from('/sso/keys')->post('/sso/keys/'.$retired->id.'/revoke', [
            'reason' => 'lagi',
        ]);
        $again->assertRedirect('/sso/keys');
        $again->assertSessionHasErrors('key');
    }

    public function test_emergency_revoke_active_key_requires_confirmation_deletes_files_and_revokes_all_tokens(): void
    {
        $admin = $this->adminWithAllPermissions();
        $key = $this->generateViaService($admin);
        $this->seedOauthTokens();

        $privatePath = $this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-private.key';
        $publicPath = $this->testKeyPath.DIRECTORY_SEPARATOR.'oauth-public.key';

        // Tanpa confirm_text & alasan.
        $missing = $this->actingAs($admin)->from('/sso/keys')->post('/sso/keys/'.$key->id.'/revoke', []);
        $missing->assertRedirect('/sso/keys');
        $missing->assertSessionHasErrors(['confirm_text', 'reason']);

        // confirm_text salah.
        $wrongConfirm = $this->actingAs($admin)->from('/sso/keys')->post('/sso/keys/'.$key->id.'/revoke', [
            'reason' => 'dugaan kebocoran',
            'confirm_text' => 'cabut',
        ]);
        $wrongConfirm->assertRedirect('/sso/keys');
        $wrongConfirm->assertSessionHasErrors('confirm_text');

        $this->assertSame(SigningKey::STATUS_ACTIVE, $key->fresh()->status);
        $this->assertFileExists($privatePath);
        $this->assertFileExists($publicPath);
        $this->assertFalse($this->tokenRevoked('oauth_access_tokens', 'tok-user-1'));

        // Emergency revoke sukses (tetap wajib alasan + ketik CABUT, tanpa password).
        $ok = $this->actingAs($admin)->post('/sso/keys/'.$key->id.'/revoke', [
            'reason' => 'dugaan kebocoran',
            'confirm_text' => 'CABUT',
        ]);
        $ok->assertRedirect(route('sso.keys.index'));
        $ok->assertSessionHas('success');

        $key->refresh();
        $this->assertSame(SigningKey::STATUS_REVOKED, $key->status);
        $this->assertNotNull($key->revoked_at);
        $this->assertSame($admin->id, $key->revoked_by);
        $this->assertSame('dugaan kebocoran', $key->revoke_reason);

        $this->assertFileDoesNotExist($privatePath);
        $this->assertFileDoesNotExist($publicPath);
        $this->assertFalse(app(KeyStore::class)->exists());

        // Seluruh token dicabut.
        $this->assertTrue($this->tokenRevoked('oauth_access_tokens', 'tok-user-1'));
        $this->assertTrue($this->tokenRevoked('oauth_access_tokens', 'tok-client-1'));
        $this->assertTrue($this->tokenRevoked('oauth_refresh_tokens', 'ref-1'));
        $this->assertTrue($this->tokenRevoked('oauth_auth_codes', 'code-1'));

        $log = AuditLog::where('event', 'signing_key.revoked')->sole();
        $this->assertSame((string) $key->id, $log->subject_id);
        $this->assertSame(SigningKey::STATUS_ACTIVE, $log->old_values['status'] ?? null);
        $this->assertSame(SigningKey::STATUS_REVOKED, $log->new_values['status'] ?? null);
        $this->assertTrue($log->metadata['emergency'] ?? false);
        $this->assertSame(2, $log->metadata['access_tokens_revoked'] ?? null);
        $this->assertSame(1, $log->metadata['refresh_tokens_revoked'] ?? null);
        $this->assertSame(1, $log->metadata['auth_codes_revoked'] ?? null);
        $this->assertSame('dugaan kebocoran', $log->metadata['reason'] ?? null);

        // Halaman key menampilkan kondisi belum ada key aktif; dashboard kembali menampilkan banner.
        $index = $this->actingAs($admin)->get('/sso/keys');
        $index->assertOk();
        $index->assertSee('Belum ada signing key aktif');

        $dashboard = $this->actingAs($admin)->get('/dashboard');
        $dashboard->assertOk();
        $this->assertFalse($dashboard->viewData('hasSigningKey'));
        $dashboard->assertSee('Signing key OAuth2 belum tersedia');
    }

    public function test_public_key_endpoint_serves_pem_and_download(): void
    {
        $admin = $this->adminWithAllPermissions();
        $key = $this->generateViaService($admin);

        $view = $this->actingAs($admin)->get('/sso/keys/'.$key->id.'/public');
        $view->assertOk();
        $view->assertSee($key->public_key, false);
        $this->assertStringContainsString('application/x-pem-file', (string) $view->headers->get('Content-Type'));
        $this->assertStringContainsString('nosniff', (string) $view->headers->get('X-Content-Type-Options'));
        $this->assertNull($view->headers->get('Content-Disposition'));

        $download = $this->actingAs($admin)->get('/sso/keys/'.$key->id.'/public?download=1');
        $download->assertOk();
        $this->assertSame($key->public_key, $download->getContent());
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('oauth-public-'.$key->kid.'.pem', (string) $download->headers->get('Content-Disposition'));

        $this->actingAs($admin)->get('/sso/keys/999999/public')->assertNotFound();
    }

    public function test_oauth_endpoints_return_503_when_key_files_are_missing_and_recover_after_generate(): void
    {
        // Tanpa file key: seluruh endpoint OAuth2 mengembalikan 503 yang jelas.
        $token = $this->post('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => 'client-tidak-ada',
            'client_secret' => 'rahasia',
        ]);
        $token->assertStatus(503);
        $token->assertJsonPath('code', 'signing_key_unavailable');

        $refresh = $this->post('/oauth/token/refresh', ['refresh_token' => 'apa-saja']);
        $refresh->assertStatus(503);
        $refresh->assertJsonPath('code', 'signing_key_unavailable');

        $authorize = $this->get('/oauth/authorize?client_id=abc&redirect_uri=http://localhost/cb&response_type=code&scope=');
        $authorize->assertStatus(503);
        $this->assertStringContainsString('signing key belum dibuat', $authorize->getContent());

        $authorizeJson = $this->getJson('/oauth/authorize?client_id=abc&redirect_uri=http://localhost/cb&response_type=code&scope=');
        $authorizeJson->assertStatus(503);
        $authorizeJson->assertJsonPath('code', 'signing_key_unavailable');

        // Setelah key dibuat dari dashboard, endpoint tidak lagi 503.
        $admin = $this->adminWithAllPermissions();
        $this->generateViaService($admin);
        $this->assertTrue(app(KeyStore::class)->exists());

        $tokenAfter = $this->post('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => 'client-tidak-ada',
            'client_secret' => 'rahasia',
        ]);
        $this->assertNotSame(503, $tokenAfter->getStatusCode(), 'POST /oauth/token tidak boleh 503 setelah key tersedia.');

        $refreshAfter = $this->post('/oauth/token/refresh', ['refresh_token' => 'apa-saja']);
        $this->assertNotSame(503, $refreshAfter->getStatusCode());

        $authorizeAfter = $this->get('/oauth/authorize?client_id=abc&redirect_uri=http://localhost/cb&response_type=code&scope=');
        $this->assertNotSame(503, $authorizeAfter->getStatusCode());
    }
}
