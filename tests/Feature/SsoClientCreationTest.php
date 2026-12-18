<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Client;
use Tests\TestCase;

class SsoClientCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_client_from_base_url_appends_callback_path(): void
    {
        $admin = $this->adminWithAllPermissions();

        // Form hanya mengisi base URL; redirect URI dibentuk otomatis.
        $this->actingAs($admin)->post('/sso/clients', [
            'name' => 'PUM',
            'base_url' => 'https://pum.example.com/',
        ])->assertRedirect(route('sso.clients.index'))->assertSessionHas('success');

        $client = Client::where('name', 'PUM')->firstOrFail();
        $this->assertSame(['https://pum.example.com/auth/sso-callback'], $client->redirect_uris);

        // Base URL dengan port + path berlebih: hanya scheme/host/port yang dipakai.
        $this->actingAs($admin)->post('/sso/clients', [
            'name' => 'ATK Lokal',
            'base_url' => 'http://127.0.0.1:8001',
        ])->assertRedirect(route('sso.clients.index'));

        $local = Client::where('name', 'ATK Lokal')->firstOrFail();
        $this->assertSame(['http://127.0.0.1:8001/auth/sso-callback'], $local->redirect_uris);
    }

    public function test_create_client_still_accepts_explicit_redirect_and_validates_base_url(): void
    {
        $admin = $this->adminWithAllPermissions();

        $this->actingAs($admin)->post('/sso/clients', [
            'name' => 'Legacy',
            'redirect' => 'https://legacy.example.com/auth/sso/callback',
        ])->assertRedirect(route('sso.clients.index'));

        $legacy = Client::where('name', 'Legacy')->firstOrFail();
        $this->assertSame(['https://legacy.example.com/auth/sso/callback'], $legacy->redirect_uris);

        $this->actingAs($admin)->from('/sso/clients/create')->post('/sso/clients', [
            'name' => 'Tanpa URL',
        ])->assertSessionHasErrors('base_url');
    }
}
