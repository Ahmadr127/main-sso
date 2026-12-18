<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntegrationGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_integration_guide_page_renders_sync_section(): void
    {
        $admin = $this->adminWithAllPermissions();

        $response = $this->actingAs($admin)->get('/sso/integration-guide');

        $response->assertOk()
            ->assertSee('Panduan Integrasi SSO')
            ->assertSee('Sinkronisasi User ke SSO')
            ->assertSee('SyncsSsoUser')
            ->assertSee('SSO_SYNC_ENABLED')
            ->assertSee('/api/sync/users')
            ->assertSee('Klien Sinkronisasi')
            ->assertSee('Transactional Outbox')
            ->assertSee('sso_sync_outbox')
            ->assertSee('sso:sync')
            ->assertSee('withoutSsoSync')
            ->assertSee('schedule:work')
            ->assertSee('schedule:run')
            ->assertSee('queue worker');
    }

    public function test_integration_guide_requires_manage_sso_clients_permission(): void
    {
        $user = $this->makeUser('Tanpa Izin', $this->createRoleWithPermissions('staff', ['view_dashboard']));

        $this->actingAs($user)->get('/sso/integration-guide')->assertForbidden();
    }
}
